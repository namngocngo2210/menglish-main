<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\MePractice\PreparedInventory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;
use ZipArchive;

class MePreparedInventoryTest extends TestCase
{
    private string $root;

    private array $sources;

    private array $pairs;

    private array $inventory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 2).'/storage/framework/testing/me-verifier-'.bin2hex(random_bytes(8));
        mkdir($this->root.'/originals', 0700, true);
        $this->sources = $this->pairs = $rows = [];
        for ($i = 0; $i < 534; $i++) {
            $id = 'source_'.$i;
            $this->sources[$id] = ['drive_id' => $id, 'category' => 'key', 'mime_type' => 'application/pdf', 'size_bytes' => 8];
            $rows[] = ['drive_id' => $id, 'path' => null, 'status' => 'missing'];
        }
        for ($grade = 1; $grade <= 5; $grade++) {
            for ($exam = 1; $exam <= 15; $exam++) {
                $index = (($grade - 1) * 15 + $exam - 1) * 2;
                $this->pairs[] = ['grade' => $grade, 'exam_number' => $exam, 'files' => ['exam.pdf' => 'source_'.$index, 'audio.mp3' => 'source_'.($index + 1)], 'teacher_audio_drive_id' => 'source_'.(150 + intdiv($index, 2))];
            }
        }
        $this->inventory = ['version' => 1, 'manifest_sha256' => '036c039c8ef3b897f35cc901cc3e0629c098cebb6f7801a06029f861d612425a', 'relationships_sha256' => '0043bda1d668d40adc35f39560ac960be56ca158e6b78ba6eb7e160d0ed89db2', 'sources' => $rows];
    }

    protected function tearDown(): void
    {
        $this->remove($this->root);
        parent::tearDown();
    }

    private function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);
        } elseif (is_dir($path)) {
            foreach (array_diff(scandir($path), ['.', '..']) as $name) {
                $this->remove($path.'/'.$name);
            }
            rmdir($path);
        }
    }

    private function receipt(): string
    {
        $json = json_encode($this->inventory, JSON_THROW_ON_ERROR);
        file_put_contents($this->root.'/inventory.json', $json);

        return hash('sha256', $json);
    }

    private function verify(?string $pin = null, ?string $root = null): array
    {
        $actualPin = $this->receipt();

        // Exercise the real receipt/file pipeline with synthetic approved metadata.
        // The public entry point separately enforces immutable discovery pins.
        return (new ReflectionMethod(PreparedInventory::class, 'verifyPrepared'))->invoke(new PreparedInventory, $root ?? $this->root, $this->sources, $this->pairs, $pin ?? $actualPin);
    }

    private function original(int $index, string $bytes, string $mime, string $status = 'valid'): string
    {
        $name = 'originals/'.hash('sha256', 'source_'.$index).'.blob';
        file_put_contents($this->root.'/'.$name, $bytes);
        $this->sources['source_'.$index]['mime_type'] = $mime;
        $this->sources['source_'.$index]['size_bytes'] = strlen($bytes);
        $this->inventory['sources'][$index] = ['drive_id' => 'source_'.$index, 'path' => $name, 'status' => $status, 'sha256' => hash('sha256', $bytes), 'bytes' => strlen($bytes)];

        return $this->root.'/'.$name;
    }

    public function test_public_entry_rejects_unpinned_discovery(): void
    {
        file_put_contents($this->root.'/manifest.json', '{}');
        file_put_contents($this->root.'/relationships.json', '[]');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Approved discovery hash mismatch');
        (new PreparedInventory)->verify($this->root, $this->root.'/manifest.json', $this->root.'/relationships.json', $this->receipt());
    }

    public function test_missing_originals_retain_all_members_and_publish_nothing(): void
    {
        $result = $this->verify();
        $this->assertCount(534, $result['sources']);
        $this->assertCount(534, $result['pending']);
        $this->assertCount(75, $result['pairs']);
        $this->assertSame([], array_filter($result['pairs'], fn (array $pair): bool => $pair['ready']));
        $this->assertSame('teacher_audio', $result['sources'][150]['role']);
        $this->assertSame('private', $result['sources'][150]['visibility']);
    }

    #[DataProvider('badPins')]
    public function test_receipt_requires_explicit_matching_sha256(string $pin): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Prepared inventory SHA256 mismatch');
        $this->verify($pin);
    }

    public static function badPins(): array
    {
        return [[''], [str_repeat('0', 64)], [str_repeat('A', 64)]];
    }

    #[DataProvider('badMembership')]
    public function test_receipt_rejects_changed_membership_or_contract(string $change): void
    {
        match ($change) {
            'duplicate' => $this->inventory['sources'][1]['drive_id'] = 'source_0',
            'unknown' => $this->inventory['sources'][0]['drive_id'] = 'unknown',
            'missing' => array_pop($this->inventory['sources']),
            'version' => $this->inventory['version'] = 2,
            'manifest' => $this->inventory['manifest_sha256'] = str_repeat('0', 64),
            'relationships' => $this->inventory['relationships_sha256'] = str_repeat('0', 64),
            'status' => $this->inventory['sources'][0]['status'] = 'approved',
        };
        $this->expectException(RuntimeException::class);
        $this->verify();
    }

    public static function badMembership(): array
    {
        return array_map(fn (string $value): array => [$value], ['duplicate', 'unknown', 'missing', 'version', 'manifest', 'relationships', 'status']);
    }

    #[DataProvider('badPaths')]
    public function test_generated_filename_must_match_the_member(string $path): void
    {
        $this->original(0, '%PDF-ok!', 'application/pdf');
        $this->inventory['sources'][0]['path'] = $path;
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unexpected generated original path');
        $this->verify();
    }

    public static function badPaths(): array
    {
        return [['../outside'], ['/etc/passwd'], ['originals/../outside'], ['originals\\outside'], ['originals/'.hash('sha256', 'source_1').'.blob']];
    }

    #[DataProvider('symlinkLocations')]
    public function test_symlinks_are_forbidden_even_when_the_target_is_inside(string $location): void
    {
        $path = $this->original(0, '%PDF-ok!', 'application/pdf');
        $this->receipt();
        if ($location === 'root' || $location === 'ancestor') {
            symlink($this->root, $this->root.'/alias');
            $root = $this->root.'/alias';
            if ($location === 'ancestor') {
                mkdir($this->root.'/nested');
                copy($this->root.'/inventory.json', $this->root.'/nested/inventory.json');
                $root .= '/nested';
            }
        } else {
            $target = match ($location) {
                'inventory' => $this->root.'/inventory.json',
                'directory' => $this->root.'/originals',
                default => $path,
            };
            rename($target, $target.'.real');
            symlink($target.'.real', $target);
            $root = $this->root;
        }
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Symlink prepared paths are forbidden');
        // Do not rewrite inventory.json through the link created by this test.
        (new ReflectionMethod(PreparedInventory::class, 'verifyPrepared'))->invoke(new PreparedInventory, $root, $this->sources, $this->pairs, hash('sha256', json_encode($this->inventory, JSON_THROW_ON_ERROR)));
    }

    public static function symlinkLocations(): array
    {
        return [['root'], ['ancestor'], ['inventory'], ['directory'], ['file']];
    }

    #[DataProvider('integrityFailures')]
    public function test_original_integrity_is_independent_of_the_receipt(string $change): void
    {
        $path = $this->original(0, '%PDF-ok!', 'application/pdf');
        match ($change) {
            'hash' => file_put_contents($path, '%PDF-bad'),
            'receipt_size' => $this->inventory['sources'][0]['bytes']++,
            'declared_size' => $this->sources['source_0']['size_bytes']++,
            'missing' => unlink($path),
        };
        $this->expectException(RuntimeException::class);
        $this->verify();
    }

    public static function integrityFailures(): array
    {
        return [['hash'], ['receipt_size'], ['declared_size'], ['missing']];
    }

    public function test_valid_status_without_bytes_is_rejected(): void
    {
        $this->inventory['sources'][0]['status'] = 'valid';
        $this->expectException(RuntimeException::class);
        $this->verify();
    }

    public function test_public_directory_is_rejected(): void
    {
        mkdir($this->root.'/public');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Public prepared directory is forbidden');
        $this->verify(root: $this->root.'/public');
    }

    #[DataProvider('invalidSizes')]
    public function test_declared_size_must_be_positive_and_bounded(int $size): void
    {
        $path = $this->original(0, '', 'application/pdf');
        $stream = fopen($path, 'r+b');
        ftruncate($stream, $size);
        fclose($stream);
        $this->sources['source_0']['size_bytes'] = $size;
        $this->inventory['sources'][0]['bytes'] = $size;
        $this->inventory['sources'][0]['sha256'] = hash_file('sha256', $path);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Revalidation failed');
        $this->verify();
    }

    public static function invalidSizes(): array
    {
        return [[0], [35 * 1024 * 1024 + 1]];
    }

    #[DataProvider('falseContent')]
    public function test_valid_receipt_cannot_override_magic_or_detected_mime(string $bytes, string $mime): void
    {
        $this->original(0, $bytes, $mime);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Revalidation failed');
        $this->verify();
    }

    public static function falseContent(): array
    {
        return [
            ['<html>confirmation</html>', 'application/pdf'],
            ['%PDF-1.4\n%%EOF', 'audio/mpeg'],
            ['ID3'.str_repeat('x', 100), 'audio/mpeg'],
        ];
    }

    public function test_pinned_pdf_and_mp3_can_publish_but_pending_and_failed_never_upgrade(): void
    {
        // A complete MPEG-1 Layer III frame repeated; no decoder is invoked at import.
        $mp3 = str_repeat("\xff\xfb\x90\x00".str_repeat("\0", 413), 8);
        $this->original(0, "%PDF-1.4\n%%EOF", 'application/pdf');
        $this->original(1, $mp3, 'audio/mpeg');
        $this->inventory['pairs'] = [['ready' => true, 'pdf' => 'source_150', 'audio' => 'source_151']];
        $this->inventory['sources'][0]['role'] = 'teacher_audio';
        $result = $this->verify();
        $this->assertTrue($result['pairs'][0]['ready']);
        $this->assertSame('source_0', $result['pairs'][0]['pdf']);
        $this->assertSame('source_1', $result['pairs'][0]['audio']);
        $this->assertSame('exam_pdf', $result['sources'][0]['role']);
        $this->assertSame('student_audio', $result['sources'][1]['role']);
        $this->assertCount(1, array_filter($result['pairs'], fn (array $pair): bool => $pair['ready']));
        foreach (['pending', 'failed'] as $status) {
            $this->inventory['sources'][1]['status'] = $status;
            $result = $this->verify();
            $this->assertFalse($result['pairs'][0]['ready']);
            $this->assertSame($status, $result['sources'][1]['status']);
            $this->assertFileExists($result['sources'][1]['local_path']);
        }
    }

    public function test_failed_invalid_download_is_retained_privately(): void
    {
        $this->original(0, '<html>failed</html>', 'application/pdf', 'failed');
        $result = $this->verify();
        $this->assertSame('failed', $result['sources'][0]['status']);
        $this->assertSame('private', $result['sources'][0]['visibility']);
        $this->assertNotNull($result['sources'][0]['sha256']);
        $this->assertFileExists($result['sources'][0]['local_path']);
        $this->assertFalse($result['pairs'][0]['ready']);
    }

    #[DataProvider('officeEntries')]
    public function test_office_structure_is_checked_without_extracting(string $mime, array $entries, bool $valid): void
    {
        $archive = $this->root.'/office.zip';
        $zip = new ZipArchive;
        $zip->open($archive, ZipArchive::CREATE);
        foreach ($entries as $name) {
            $zip->addFromString($name, '<document/>');
        }
        $zip->close();
        $this->original(300, file_get_contents($archive), $mime);
        if (! $valid) {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Revalidation failed');
        }
        $result = $this->verify();
        $this->assertSame('valid', $result['sources'][300]['status']);
        $this->assertFileDoesNotExist($this->root.'/word');
    }

    #[DataProvider('unsafeOfficeEntries')]
    public function test_office_entry_metadata_and_expansion_are_bounded(string $unsafe): void
    {
        $archive = $this->root.'/unsafe.zip';
        $zip = new ZipArchive;
        $zip->open($archive, ZipArchive::CREATE);
        foreach (['[Content_Types].xml', '_rels/.rels', 'word/document.xml'] as $name) {
            $zip->addFromString($name, '<document/>');
        }
        $zip->addFromString('word/unsafe', $unsafe === 'ratio' ? str_repeat('x', 1024 * 1024) : 'target');
        if ($unsafe === 'symlink') {
            $zip->setExternalAttributesName('word/unsafe', ZipArchive::OPSYS_UNIX, 0120777 << 16);
        } elseif ($unsafe === 'encrypted') {
            $zip->setEncryptionName('word/unsafe', ZipArchive::EM_AES_256, 'test-password');
        }
        $zip->close();
        $this->original(300, file_get_contents($archive), 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Revalidation failed');
        $this->verify();
    }

    public static function unsafeOfficeEntries(): array
    {
        return [['ratio'], ['symlink'], ['encrypted']];
    }

    public static function officeEntries(): array
    {
        $docx = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        $pptx = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';
        $word = ['[Content_Types].xml', '_rels/.rels', 'word/document.xml'];

        return [
            [$docx, $word, true],
            [$pptx, ['[Content_Types].xml', '_rels/.rels', 'ppt/presentation.xml'], true],
            [$pptx, $word, false],
            [$docx, ['word/document.xml'], false],
            [$docx, [...$word, '../escape'], false],
            [$docx, [...$word, '/absolute'], false],
            [$docx, [...$word, 'word/vbaProject.bin'], false],
        ];
    }
}
