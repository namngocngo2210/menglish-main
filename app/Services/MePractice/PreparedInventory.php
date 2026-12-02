<?php

declare(strict_types=1);

namespace App\Services\MePractice;

use finfo;
use RuntimeException;
use ZipArchive;

class PreparedInventory
{
    private const MANIFEST_SHA = '036c039c8ef3b897f35cc901cc3e0629c098cebb6f7801a06029f861d612425a';

    private const RELATIONSHIPS_SHA = '0043bda1d668d40adc35f39560ac960be56ca158e6b78ba6eb7e160d0ed89db2';

    private const LIMIT = 35 * 1024 * 1024;

    private const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    private const PPTX = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';

    public function verify(string $directory, string $manifest, string $relationships, string $inventorySha256): array
    {
        $manifest = $this->pinnedJson($manifest, self::MANIFEST_SHA, 'Approved discovery hash mismatch');
        $pairs = $this->pinnedJson($relationships, self::RELATIONSHIPS_SHA, 'Approved discovery hash mismatch');
        $files = $manifest['files'] ?? [];
        $sources = [];
        foreach ($files as $source) {
            $id = $source['drive_id'] ?? '';
            if (! is_string($id) || ! preg_match('/\A[A-Za-z0-9_-]+\z/', $id) || isset($sources[$id])) {
                throw new RuntimeException('Invalid approved inventory');
            }
            $sources[$id] = $source;
        }
        if (($manifest['summary']['root_drive_id'] ?? null) !== '1hilgrJvGtDfSBT4MU12NsI5c0VH0O54X' || count($sources) !== 534 || count($pairs) !== 75) {
            throw new RuntimeException('Invalid approved inventory');
        }
        $seen = $studentIds = [];
        foreach ($pairs as $pair) {
            $grade = $pair['grade'] ?? null;
            $exam = $pair['exam_number'] ?? null;
            if (! is_int($grade) || $grade < 1 || $grade > 5 || ! is_int($exam) || $exam < 1 || $exam > 15 || isset($seen[$grade.'-'.$exam])) {
                throw new RuntimeException('Invalid approved pairs');
            }
            $seen[$grade.'-'.$exam] = true;
            foreach ($pair['files'] as $id) {
                if (! isset($sources[$id])) {
                    throw new RuntimeException('Unknown approved relationship member');
                }
            }
            foreach (['exam.pdf' => ['exam', 'application/pdf'], 'audio.mp3' => ['audio', 'audio/mpeg']] as $kind => [$category, $mime]) {
                $id = $pair['files'][$kind] ?? '';
                $source = $sources[$id] ?? [];
                $prefix = sprintf('ME - CUỐI KÌ I LỚP %d/Đề %02d/', $grade, $exam);
                if (isset($studentIds[$id]) || [$source['grade'] ?? null, $source['exam_number'] ?? null, $source['category'] ?? null, $source['mime_type'] ?? null, $source['archived'] ?? null] !== [$grade, $exam, $category, $mime, false] || ! str_starts_with($source['relative_path'] ?? '', $prefix)) {
                    throw new RuntimeException('Approved source role/path mismatch');
                }
                $studentIds[$id] = true;
            }
            $teacher = $sources[$pair['teacher_audio_drive_id'] ?? ''] ?? [];
            if ([$teacher['grade'] ?? null, $teacher['exam_number'] ?? null, $teacher['category'] ?? null, $teacher['mime_type'] ?? null] !== [$grade, $exam, 'audio', 'audio/mpeg'] || ! str_starts_with($teacher['relative_path'] ?? '', 'GỬI GV - KEY + FILE NGHE/')) {
                throw new RuntimeException('Approved teacher role/path mismatch');
            }
        }

        return $this->verifyPrepared($directory, $sources, $pairs, $inventorySha256);
    }

    private function verifyPrepared(string $directory, array $sources, array $pairs, string $inventorySha256): array
    {
        $root = str_starts_with($directory, '/') ? $directory : getcwd().'/'.$directory;
        $root = rtrim($root, '/');
        if (in_array('public', explode('/', $root), true)) {
            throw new RuntimeException('Public prepared directory is forbidden');
        }
        $inventory = $this->pinnedJson($this->contained($root, 'inventory.json'), $inventorySha256, 'Prepared inventory SHA256 mismatch');
        $rows = $inventory['sources'] ?? [];
        if (($inventory['version'] ?? null) !== 1 || ($inventory['manifest_sha256'] ?? null) !== self::MANIFEST_SHA || ($inventory['relationships_sha256'] ?? null) !== self::RELATIONSHIPS_SHA || ! is_array($rows) || ! array_is_list($rows) || count($rows) !== 534) {
            throw new RuntimeException('Prepared inventory membership mismatch');
        }
        $roles = [];
        foreach ($pairs as $pair) {
            foreach ($pair['files'] as $kind => $id) {
                $roles[$id] = match ($kind) {
                    'exam.pdf' => 'exam_pdf',
                    'audio.mp3' => 'student_audio',
                    default => $sources[$id]['category'],
                };
            }
            $roles[$pair['teacher_audio_drive_id']] = 'teacher_audio';
        }
        $records = [];
        foreach ($rows as $row) {
            $id = $row['drive_id'] ?? null;
            if (! is_string($id) || ! isset($sources[$id]) || isset($records[$id]) || ! in_array($row['status'] ?? null, ['valid', 'failed', 'missing', 'pending'], true)) {
                throw new RuntimeException('Prepared inventory membership/status mismatch');
            }
            $source = $sources[$id];
            $result = [
                'drive_id' => $id, 'role' => $roles[$id] ?? $source['category'], 'visibility' => 'private',
                'metadata' => [...$source, 'preparation_error' => $row['error'] ?? null],
                'status' => $row['status'], 'sha256' => null, 'bytes' => null,
                'mime' => $source['mime_type'], 'local_path' => null,
            ];
            if (($row['path'] ?? null) !== null) {
                if ($row['path'] !== 'originals/'.hash('sha256', $id).'.blob') {
                    throw new RuntimeException('Unexpected generated original path');
                }
                $path = $this->contained($root, $row['path']);
                clearstatcache(true, $path);
                if (! is_file($path) || ! is_int($row['bytes'] ?? null) || ! is_string($row['sha256'] ?? null) || ! preg_match('/\A[a-f0-9]{64}\z/', $row['sha256']) || filesize($path) !== $row['bytes'] || hash_file('sha256', $path) !== $row['sha256']) {
                    throw new RuntimeException('Prepared original hash/size mismatch: '.$id);
                }
                $result['sha256'] = $row['sha256'];
                $result['bytes'] = $row['bytes'];
                $result['local_path'] = $path;
                try {
                    $this->validateFile($path, $source, $row['bytes']);
                    // The operator-pinned receipt attests full host PDF parsing/MP3 decoding.
                    // Only unchanged bytes with valid preparation status can publish.
                } catch (RuntimeException $error) {
                    if ($row['status'] === 'valid') {
                        throw new RuntimeException('Revalidation failed: '.$id, 0, $error);
                    }
                    $result['status'] = 'failed';
                    $result['metadata']['validation_error'] = $error->getMessage();
                }
            } elseif ($row['status'] === 'valid') {
                throw new RuntimeException('Validated source has no original');
            }
            $records[$id] = $result;
        }
        if (count($records) !== count($sources)) {
            throw new RuntimeException('Prepared inventory membership mismatch');
        }
        $outcomes = [];
        foreach ($pairs as $pair) {
            $pdf = $pair['files']['exam.pdf'];
            $audio = $pair['files']['audio.mp3'];
            $pending = array_values(array_filter([$pdf, $audio], fn (string $id): bool => $records[$id]['status'] !== 'valid'));
            $outcomes[] = ['grade' => $pair['grade'], 'exam_number' => $pair['exam_number'], 'pdf' => $pdf, 'audio' => $audio, 'ready' => $pending === [], 'pending_drive_ids' => $pending];
        }

        return ['inventory_sha256' => $inventorySha256, 'sources' => array_values($records), 'pairs' => $outcomes, 'pending' => array_keys(array_filter($records, fn (array $row): bool => $row['status'] !== 'valid'))];
    }

    private function pinnedJson(string $path, string $sha256, string $message): array
    {
        if (! preg_match('/\A[a-f0-9]{64}\z/', $sha256) || ! is_file($path) || filesize($path) > 16 * 1024 * 1024) {
            throw new RuntimeException($message);
        }
        $raw = file_get_contents($path);
        if ($raw === false || ! hash_equals($sha256, hash('sha256', $raw))) {
            throw new RuntimeException($message);
        }
        $value = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($value)) {
            throw new RuntimeException('Invalid inventory JSON');
        }

        return $value;
    }

    private function contained(string $root, string $name): string
    {
        if ($root === '' || ! str_starts_with($root, '/') || preg_match('~(?:^|/)(?:\.|\.\.)(?:/|$)~', $root) || str_contains($root, "\0") || str_contains($root, '\\') || ! preg_match('~\A[^/]+(?:/[^/]+)*\z~', $name) || preg_match('~(?:^|/)(?:\.|\.\.)(?:/|$)~', $name) || str_contains($name, '\\') || str_contains($name, "\0")) {
            throw new RuntimeException('Unsafe local path');
        }
        $path = $root.'/'.$name;
        for ($part = $path; $part !== dirname($part); $part = dirname($part)) {
            clearstatcache(true, $part);
            if (is_link($part)) {
                throw new RuntimeException('Symlink prepared paths are forbidden');
            }
        }
        $resolvedRoot = realpath($root);
        $resolved = realpath($path);
        if ($resolvedRoot === false || $resolved === false || ! str_starts_with($resolved, $resolvedRoot.'/')) {
            throw new RuntimeException('Local path missing or escaped inventory directory');
        }

        return $resolved;
    }

    private function validateFile(string $path, array $source, int $bytes): void
    {
        if ($bytes !== $source['size_bytes'] || $bytes <= 0 || $bytes > self::LIMIT) {
            throw new RuntimeException('Declared size mismatch');
        }
        $magic = file_get_contents($path, false, null, 0, 16);
        $detected = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $mime = $source['mime_type'];
        if ($magic === false || ! in_array($mime, ['application/pdf', 'audio/mpeg', self::DOCX, self::PPTX], true)) {
            throw new RuntimeException('Unsupported approved MIME');
        }
        if ($mime === 'application/pdf') {
            if (! str_starts_with($magic, '%PDF-') || $detected !== $mime) {
                throw new RuntimeException('PDF signature/detected MIME mismatch');
            }
        } elseif ($mime === 'audio/mpeg') {
            $frame = strlen($magic) >= 2 && ord($magic[0]) === 255 && (ord($magic[1]) & 224) === 224;
            if ((! str_starts_with($magic, 'ID3') && ! $frame) || $detected !== $mime) {
                throw new RuntimeException('MP3 signature/detected MIME mismatch');
            }
        } else {
            if (! str_starts_with($magic, "PK\x03\x04") || ! in_array($detected, [$mime, 'application/zip'], true)) {
                throw new RuntimeException('Office signature/detected MIME mismatch');
            }
            $this->validateOffice($path, $mime);
        }
    }

    private function validateOffice(string $path, string $mime): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('Invalid Office archive');
        }
        try {
            if ($zip->numFiles > 5000) {
                throw new RuntimeException('Unsafe Office archive limits');
            }
            $names = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                if ($entry === false) {
                    throw new RuntimeException('Invalid Office archive entry');
                }
                $name = $entry['name'];
                $total += $entry['size'];
                $opsys = $attributes = 0;
                if (! $zip->getExternalAttributesIndex($i, $opsys, $attributes) || isset($names[$name]) || str_starts_with($name, '/') || str_contains($name, '\\') || str_contains($name, "\0") || preg_match('~(?:^|/)\.\.(?:/|$)|\A[A-Za-z]:~', $name) || str_contains(strtolower($name), 'vbaproject') || (($attributes >> 16) & 0170000) === 0120000 || ($entry['encryption_method'] ?? 0) !== 0 || $entry['size'] > 50 * 1024 * 1024 || $total > 200 * 1024 * 1024 || $entry['size'] / max(1, $entry['comp_size']) > 500) {
                    throw new RuntimeException('Unsafe Office archive entry');
                }
                $names[$name] = true;
            }
            $required = ['[Content_Types].xml', '_rels/.rels', $mime === self::DOCX ? 'word/document.xml' : 'ppt/presentation.xml'];
            foreach ($required as $name) {
                if (! isset($names[$name])) {
                    throw new RuntimeException('Invalid Office structure');
                }
            }
            // Read every entry with bounded memory, without extraction or execution.
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                if (str_ends_with($entry['name'], '/')) {
                    continue;
                }
                $stream = $zip->getStream($entry['name']);
                if ($stream === false) {
                    throw new RuntimeException('Unreadable Office entry');
                }
                try {
                    $hash = hash_init('crc32b');
                    $count = 0;
                    while (! feof($stream)) {
                        $chunk = fread($stream, 65536);
                        if ($chunk === false || ($chunk === '' && ! feof($stream))) {
                            throw new RuntimeException('Unreadable Office entry');
                        }
                        $count += strlen($chunk);
                        if ($count > $entry['size']) {
                            throw new RuntimeException('Office entry size mismatch');
                        }
                        hash_update($hash, $chunk);
                    }
                    if ($count !== $entry['size'] || hash_final($hash) !== sprintf('%08x', $entry['crc'])) {
                        throw new RuntimeException('Office entry CRC/size mismatch');
                    }
                } finally {
                    fclose($stream);
                }
            }
        } finally {
            $zip->close();
        }
    }
}
