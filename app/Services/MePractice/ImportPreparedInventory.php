<?php

declare(strict_types=1);

namespace App\Services\MePractice;

use App\Models\MePracticeBatch;
use App\Models\MePracticeResource;
use App\Models\MePracticeSource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ImportPreparedInventory
{
    public function run(array $inventory, string $batchName, bool $apply, ?string $reportPath): array
    {
        $this->checkConflicts($inventory);
        $existingBatch = $batchName === '' ? null : MePracticeBatch::where('name', $batchName)->first();
        if ($existingBatch && $existingBatch->inventory_sha256 !== $inventory['inventory_sha256']) {
            throw new RuntimeException('Batch inventory hash conflict; use a new batch name.');
        }
        if (! $apply) {
            return ['dry_run' => true, 'sources' => count($inventory['sources']), 'ready_pairs' => count(array_filter($inventory['pairs'], fn (array $p): bool => $p['ready'])), 'inventory_sha256' => $inventory['inventory_sha256']];
        }

        return $this->locked(function () use ($inventory, $batchName, $reportPath): array {
            $disk = Storage::disk('me_practice');
            $createdPaths = [];
            $reportWritten = false;
            $previousReport = is_file($reportPath) ? file_get_contents($reportPath) : null;
            try {
                return DB::transaction(function () use ($inventory, $batchName, $reportPath, $disk, &$createdPaths, &$reportWritten): array {
                    $existingSources = $this->checkConflicts($inventory);
                    $batch = MePracticeBatch::firstOrCreate(['name' => $batchName], ['inventory_sha256' => $inventory['inventory_sha256']]);
                    if ($batch->inventory_sha256 !== $inventory['inventory_sha256']) {
                        throw new RuntimeException('Batch inventory hash conflict; use a new batch name.');
                    }
                    $sources = [];
                    $created = [];
                    foreach ($inventory['sources'] as $row) {
                        $source = $existingSources->get($row['drive_id']);
                        if (! $source) {
                            $path = null;
                            if ($row['local_path'] !== null) {
                                $path = 'originals/'.Str::uuid().'.blob';
                                $createdPaths[] = $path;
                                $stream = fopen($row['local_path'], 'rb');
                                if ($stream === false) {
                                    throw new RuntimeException('Cannot read prepared original.');
                                }
                                try {
                                    if (! $disk->put($path, $stream, ['visibility' => 'private'])) {
                                        throw new RuntimeException('Private storage write failed.');
                                    }
                                } finally {
                                    fclose($stream);
                                }
                                $stored = $disk->path($path);
                                clearstatcache(true, $stored);
                                if (hash_file('sha256', $stored) !== $row['sha256'] || filesize($stored) !== $row['bytes']) {
                                    throw new RuntimeException('Private storage verification failed.');
                                }
                            }
                            $source = MePracticeSource::create([
                                'batch_id' => $batch->id, 'drive_id' => $row['drive_id'],
                                'role' => $row['role'], 'visibility' => 'private', 'metadata' => $row['metadata'],
                                'status' => $row['status'], 'sha256' => $row['sha256'], 'bytes' => $row['bytes'],
                                'mime' => $row['mime'], 'path' => $path,
                            ]);
                            $created[] = $source->id;
                        }
                        $sources[$row['drive_id']] = $source;
                    }
                    $existingResources = MePracticeResource::where('batch_id', $batch->id)->get()
                        ->keyBy(fn (MePracticeResource $r): string => $r->grade.'-'.$r->exam_number);
                    $resources = [];
                    $pending = $inventory['pending'];
                    foreach ($inventory['pairs'] as $pair) {
                        if (! $pair['ready']) {
                            continue;
                        }
                        $pdf = $sources[$pair['pdf']];
                        $audio = $sources[$pair['audio']];
                        if ($pdf->batch_id !== $batch->id || $audio->batch_id !== $batch->id) {
                            $pending[] = ['grade' => $pair['grade'], 'exam_number' => $pair['exam_number'], 'reason' => 'Sources belong to a preexisting batch; left unchanged.'];

                            continue;
                        }
                        $resource = $existingResources->get($pair['grade'].'-'.$pair['exam_number']) ?? MePracticeResource::create([
                            'batch_id' => $batch->id, 'grade' => $pair['grade'], 'exam_number' => $pair['exam_number'],
                            'title' => "ME - Lớp {$pair['grade']} - Đề {$pair['exam_number']}",
                            'pdf_source_id' => $pdf->id, 'audio_source_id' => $audio->id, 'published' => true,
                        ]);
                        $resources[] = $resource->id;
                    }
                    // Explicit unpublication is permanent for this batch; reimport cannot undo it.
                    if ($batch->unpublished_at === null && $batch->published_at === null && $resources !== []) {
                        $batch->update(['published_at' => now()]);
                    }
                    $report = [
                        'batch_id' => $batch->id, 'batch' => $batch->name, 'inventory_sha256' => $inventory['inventory_sha256'],
                        'published' => $batch->published_at !== null && $batch->unpublished_at === null,
                        'created_source_ids' => $created, 'resource_ids' => $resources,
                        'sources' => array_map(fn (MePracticeSource $s): array => ['id' => $s->id, 'drive_id' => $s->drive_id, 'sha256' => $s->sha256, 'status' => $s->status, 'role' => $s->role, 'batch_id' => $s->batch_id], array_values($sources)),
                        'pairs' => $inventory['pairs'], 'pending' => $pending,
                    ];
                    $this->writeReport($reportPath, $report);
                    $reportWritten = true;

                    return ['batch_id' => $batch->id, 'created_sources' => count($created), 'resources' => count($resources), 'published' => $report['published']];
                });
            } catch (Throwable $error) {
                // Only blobs generated by this transaction are eligible for cleanup.
                foreach ($createdPaths as $path) {
                    $disk->delete($path);
                }
                if ($reportWritten) {
                    if ($previousReport === null) {
                        unlink($reportPath);
                    } else {
                        file_put_contents($reportPath, $previousReport, LOCK_EX);
                    }
                }
                throw $error;
            }
        });
    }

    public function unpublish(string $batchName, bool $apply, ?string $reportPath): array
    {
        $action = function () use ($batchName, $apply, $reportPath): array {
            return DB::transaction(function () use ($batchName, $apply, $reportPath): array {
                $batch = MePracticeBatch::where('name', $batchName)->firstOrFail();
                $report = ['batch_id' => $batch->id, 'batch' => $batch->name, 'unpublish' => true, 'dry_run' => ! $apply, 'inventory_sha256' => $batch->inventory_sha256];
                if ($apply) {
                    $batch->update(['published_at' => null, 'unpublished_at' => $batch->unpublished_at ?? now()]);
                    $this->writeReport($reportPath, $report);
                }

                return $report;
            });
        };

        return $apply ? $this->locked($action) : $action();
    }

    private function checkConflicts(array $inventory): Collection
    {
        $existing = MePracticeSource::whereIn('drive_id', array_column($inventory['sources'], 'drive_id'))->get()->keyBy('drive_id');
        foreach ($inventory['sources'] as $row) {
            $source = $existing->get($row['drive_id']);
            if (! $source) {
                continue;
            }
            foreach (['sha256', 'bytes', 'mime', 'role', 'status'] as $key) {
                if ($source->{$key} !== $row[$key]) {
                    throw new RuntimeException('Source Drive ID conflict: '.$row['drive_id']);
                }
            }
            if ($source->path !== null) {
                if (! preg_match('/\Aoriginals\/[a-f0-9-]+\.blob\z/', $source->path)) {
                    throw new RuntimeException('Invalid stored original path.');
                }
                $disk = Storage::disk('me_practice');
                $path = $disk->path($source->path);
                $root = realpath($disk->path(''));
                $actual = realpath($path);
                if (! $root || ! $actual || ! str_starts_with($actual, $root.DIRECTORY_SEPARATOR) || is_link(dirname($path)) || ! is_file($path) || is_link($path) || hash_file('sha256', $path) !== $source->sha256 || filesize($path) !== $source->bytes) {
                    throw new RuntimeException('Existing private original is missing or changed: '.$row['drive_id']);
                }
            }
        }

        return $existing;
    }

    private function locked(callable $action): array
    {
        // All writes share the local store; DB uniqueness is the second concurrency guard.
        $lock = Cache::store('file')->lock('me-practice-import', 3600);
        if (! $lock->get()) {
            throw new RuntimeException('Another ME import/unpublish holds the global lock.');
        }
        try {
            return $action();
        } finally {
            $lock->release();
        }
    }

    public function reportPath(string $path): string
    {
        $root = rtrim(Storage::disk('me_practice')->path(''), DIRECTORY_SEPARATOR);
        if (! str_starts_with($path, $root.'/reports/') || dirname($path) !== $root.'/reports' || ! preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_.-]*\.json\z/', basename($path))) {
            throw new RuntimeException('Report must be an explicit JSON path inside the private me_practice disk reports directory.');
        }
        for ($part = $path; $part !== dirname($part); $part = dirname($part)) {
            if (is_link($part)) {
                throw new RuntimeException('Symlink report paths are forbidden.');
            }
        }

        return $path;
    }

    private function writeReport(string $path, array $report): void
    {
        $this->reportPath($path);
        $parent = dirname($path);
        if (! is_dir($parent) && ! mkdir($parent, 0700, true) && ! is_dir($parent)) {
            throw new RuntimeException('Cannot create private report directory.');
        }
        $temporary = $parent.'/'.Str::uuid().'.tmp';
        try {
            $stream = fopen($temporary, 'xb');
            if ($stream === false) {
                throw new RuntimeException('Cannot create private report.');
            }
            try {
                chmod($temporary, 0600);
                $json = json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
                if (fwrite($stream, $json) !== strlen($json) || ! fflush($stream)) {
                    throw new RuntimeException('Cannot write private report.');
                }
            } finally {
                fclose($stream);
            }
            if (! rename($temporary, $path)) {
                throw new RuntimeException('Cannot publish private import report.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
