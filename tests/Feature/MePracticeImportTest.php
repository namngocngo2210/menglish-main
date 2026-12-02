<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MePracticeBatch;
use App\Models\MePracticeSource;
use App\Services\MePractice\PreparedInventory;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

class MePracticeImportTest extends TestCase
{
    use RefreshDatabase;

    private function prepared(): array
    {
        Storage::fake('me_practice');
        $path = Storage::disk('me_practice')->path('input.pdf');
        file_put_contents($path, '%PDF-1.4 test');
        $rows = [];
        foreach (['pdf' => 'exam_pdf', 'audio' => 'student_audio', 'key' => 'key'] as $id => $role) {
            $rows[] = ['drive_id' => $id, 'role' => $role, 'visibility' => 'private', 'metadata' => [], 'status' => 'valid', 'sha256' => hash_file('sha256', $path), 'bytes' => filesize($path), 'mime' => $id === 'audio' ? 'audio/mpeg' : 'application/pdf', 'local_path' => $path];
        }
        $data = ['inventory_sha256' => str_repeat('a', 64), 'sources' => $rows, 'pairs' => [['grade' => 1, 'exam_number' => 1, 'pdf' => 'pdf', 'audio' => 'audio', 'ready' => true]], 'pending' => []];
        $this->mock(PreparedInventory::class)->shouldReceive('verify')->andReturnUsing(fn () => $data);

        return $data;
    }

    private function runImport(array $options = []): PendingCommand
    {
        return $this->artisan('me-exams:import', array_merge(['directory' => '/unused', '--manifest' => '/unused', '--relationships' => '/unused', '--inventory-sha256' => str_repeat('a', 64)], $options));
    }

    public function test_default_dry_run_writes_nothing(): void
    {
        $this->prepared();
        $this->runImport()->assertSuccessful();
        $this->assertDatabaseCount('me_practice_batches', 0);
        $this->assertSame([], Storage::disk('me_practice')->allFiles('originals'));
    }

    public function test_apply_requires_batch_report_and_refuses_production(): void
    {
        $this->runImport(['--apply' => true])->assertFailed();
        $this->runImport(['--apply' => true, '--batch' => 'test'])->assertFailed();
        $this->app->detectEnvironment(fn () => 'production');
        $this->runImport(['--apply' => true, '--batch' => 'test'])->assertFailed();
        $this->assertDatabaseCount('me_practice_batches', 0);
    }

    private function applyOptions(): array
    {
        return ['--apply' => true, '--batch' => 'test', '--report' => Storage::disk('me_practice')->path('reports/result.json')];
    }

    public function test_idempotence_and_non_destructive_unpublish_never_republishes(): void
    {
        $this->prepared();
        $this->runImport($this->applyOptions())->assertSuccessful();
        $this->runImport($this->applyOptions())->assertSuccessful();
        $this->assertDatabaseCount('me_practice_sources', 3);
        $this->assertDatabaseCount('me_practice_resources', 1);
        $this->runImport(['--unpublish' => true, '--batch' => 'test'])->assertSuccessful();
        $this->assertNotNull(MePracticeBatch::first()->published_at);
        $this->runImport(array_merge($this->applyOptions(), ['--unpublish' => true]))->assertSuccessful();
        $this->runImport($this->applyOptions())->assertSuccessful();
        $this->assertNull(MePracticeBatch::first()->published_at);
        $this->assertDatabaseCount('me_practice_sources', 3);
    }

    public function test_changed_source_conflict_rolls_back(): void
    {
        $this->prepared();
        $this->runImport($this->applyOptions())->assertSuccessful();
        MePracticeSource::where('drive_id', 'pdf')->update(['sha256' => str_repeat('b', 64)]);
        $this->runImport()->assertFailed();
        $this->runImport($this->applyOptions())->assertFailed();
        $this->assertDatabaseCount('me_practice_batches', 1);
        $this->assertDatabaseCount('me_practice_resources', 1);
    }

    public function test_global_lock_prevents_writes(): void
    {
        $this->prepared();
        $lock = Cache::store('file')->lock('me-practice-import', 3600);
        $this->assertTrue($lock->get());
        try {
            $this->runImport($this->applyOptions())->assertFailed();
            $this->assertDatabaseCount('me_practice_batches', 0);
        } finally {
            $lock->release();
        }
    }

    public function test_storage_failure_rolls_back_database_and_new_blobs(): void
    {
        $this->prepared();
        Storage::shouldReceive('disk')->with('me_practice')->andReturn($disk = \Mockery::mock(FilesystemAdapter::class));
        $disk->shouldReceive('path')->with('')->andReturn(storage_path('app/me-practice'));
        $disk->shouldReceive('exists')->andReturn(false);
        $disk->shouldReceive('put')->andReturn(false);
        $disk->shouldReceive('delete')->andReturn(true);
        $this->runImport(['--apply' => true, '--batch' => 'test', '--report' => storage_path('app/me-practice/reports/failure.json')])->assertFailed();
        $this->assertDatabaseCount('me_practice_batches', 0);
        $this->assertDatabaseCount('me_practice_sources', 0);
    }

    public function test_failure_after_first_blob_removes_only_new_blobs(): void
    {
        $this->prepared();
        $root = Storage::disk('me_practice')->path('');
        $writes = 0;
        Storage::shouldReceive('disk')->with('me_practice')->andReturn($disk = \Mockery::mock(FilesystemAdapter::class));
        $disk->shouldReceive('path')->andReturnUsing(fn (string $path): string => rtrim($root, '/').'/'.$path);
        $disk->shouldReceive('put')->andReturnUsing(function (string $path, $stream) use ($root, &$writes): bool {
            if (++$writes === 2) {
                return false;
            }
            if (! is_dir($root.'/originals')) {
                mkdir($root.'/originals', 0700, true);
            }
            file_put_contents($root.'/'.$path, stream_get_contents($stream));

            return true;
        });
        $disk->shouldReceive('delete')->andReturnUsing(function (string $path) use ($root): bool {
            return ! is_file($root.'/'.$path) || unlink($root.'/'.$path);
        });
        $this->runImport(['--apply' => true, '--batch' => 'test', '--report' => rtrim($root, '/').'/reports/failure.json'])->assertFailed();
        $this->assertSame(2, $writes);
        $this->assertSame([], glob($root.'/originals/*.blob'));
        $this->assertFileExists($root.'/input.pdf');
        $this->assertDatabaseCount('me_practice_batches', 0);
    }

    public function test_reusing_sources_does_not_mutate_or_publish_a_preexisting_batch(): void
    {
        $this->prepared();
        $this->runImport($this->applyOptions())->assertSuccessful();
        $this->runImport(array_merge($this->applyOptions(), ['--batch' => 'other']))->assertSuccessful();
        $this->assertDatabaseCount('me_practice_sources', 3);
        $this->assertDatabaseCount('me_practice_resources', 1);
        $this->assertNull(MePracticeBatch::where('name', 'other')->first()->published_at);
    }

    public function test_report_path_cannot_escape_private_storage(): void
    {
        $this->prepared();
        $this->runImport(array_merge($this->applyOptions(), ['--report' => public_path('import.json')]))->assertFailed();
        $this->assertDatabaseCount('me_practice_batches', 0);
    }

    public function test_invalid_inventory_is_rejected_before_writes(): void
    {
        $this->mock(PreparedInventory::class)->shouldReceive('verify')->andThrow(new \RuntimeException('Invalid inventory'));
        Storage::fake('me_practice');
        $this->runImport($this->applyOptions())->assertFailed();
        $this->assertDatabaseCount('me_practice_batches', 0);
    }
}
