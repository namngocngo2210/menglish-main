<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\MePracticeBatch;
use App\Models\MePracticeResource;
use App\Models\MePracticeSource;
use App\Models\Student;
use App\Models\User;
use App\Support\Navigation\SidebarMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Ssr\Gateway;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\SsrTestGateway;
use Tests\TestCase;

class MePracticePortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Backend contract tests do not require the concurrently maintained Vue page or Node SSR.
        $this->mock(Gateway::class)->shouldReceive('dispatch')->andReturn(null);
    }

    private function learner(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->givePermissionTo('portal.student');
        $branch = Branch::create(['name' => 'Practice', 'code' => 'ME', 'is_active' => true]);
        Student::create(['user_id' => $user->id, 'name' => 'Learner', 'phone' => '0900000001', 'code' => 'ME-1', 'branch_id' => $branch->id, 'status' => 'studying']);

        return $user;
    }

    private function resource(): MePracticeResource
    {
        Storage::fake('me_practice');
        $batch = MePracticeBatch::create(['name' => 'test', 'inventory_sha256' => str_repeat('a', 64), 'published_at' => now()]);
        $ids = [];
        foreach (['pdf' => ['exam_pdf', 'application/pdf', '%PDF-1.4 test'], 'audio' => ['student_audio', 'audio/mpeg', 'ID3'.str_repeat('x', 100)]] as $kind => [$role, $mime, $bytes]) {
            $path = 'originals/'.str_repeat($kind === 'pdf' ? 'a' : 'b', 64).'.blob';
            Storage::disk('me_practice')->put($path, $bytes);
            $ids[$kind] = MePracticeSource::create(['batch_id' => $batch->id, 'drive_id' => $kind, 'role' => $role, 'visibility' => 'private', 'metadata' => [], 'status' => 'valid', 'sha256' => hash('sha256', $bytes), 'bytes' => strlen($bytes), 'mime' => $mime, 'path' => $path])->id;
        }

        return MePracticeResource::create(['batch_id' => $batch->id, 'grade' => 1, 'exam_number' => 1, 'title' => 'ME 1', 'pdf_source_id' => $ids['pdf'], 'audio_source_id' => $ids['audio'], 'published' => true]);
    }

    public function test_anonymous_and_unlinked_and_parent_only_are_denied(): void
    {
        $r = $this->resource();
        foreach (['/portal/me-practice', "/portal/me-practice/{$r->id}/pdf", "/portal/me-practice/{$r->id}/audio"] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $user = User::factory()->create(['is_active' => true]);
        $user->givePermissionTo('portal.student');
        $this->actingAs($user)->get('/portal/me-practice')->assertForbidden();
        $this->learner();
        $parent = User::factory()->create(['is_active' => true]);
        $parent->givePermissionTo('portal.student');
        Student::where('code', 'ME-1')->update(['email' => $parent->email]);
        $this->actingAs($parent)->get("/portal/me-practice/{$r->id}/pdf")->assertForbidden();
    }

    public function test_linked_student_also_needs_permission(): void
    {
        $user = $this->learner();
        $user->revokePermissionTo('portal.student');
        $this->actingAs($user)->get('/portal/me-practice')->assertForbidden();
    }

    public function test_list_contract_and_grade_bounds_and_empty_state(): void
    {
        $r = $this->resource();
        $this->actingAs($this->learner())->get('/portal/me-practice')
            ->assertOk()->assertInertia(fn (Assert $p) => $p->component('Portal/MePractice', false)
            ->where('grade', 1)->has('resources', 1)->has('resources.0', 5)
            ->where('resources.0.id', $r->id)->where('resources.0.exam_number', 1)
            ->where('resources.0.pdf_url', route('portal.student.me-practice.pdf', $r)));
        $this->get('/portal/me-practice?grade=5')->assertInertia(fn (Assert $p) => $p->where('grade', 5)->has('resources', 0));
        $this->getJson('/portal/me-practice?grade=6')->assertUnprocessable();
        $this->getJson('/portal/me-practice?grade[]=1')->assertUnprocessable();
    }

    public function test_rendered_self_practice_navigation_and_controls(): void
    {
        $this->app->instance(Gateway::class, new SsrTestGateway);
        $first = $this->resource();
        $resources = collect([$first]);
        for ($exam = 2; $exam <= 15; $exam++) {
            $resource = $first->replicate();
            $resource->fill(['exam_number' => $exam, 'title' => "ME {$exam}"])->save();
            $resources->push($resource);
        }
        $user = $this->learner();
        $user->update(['name' => 'Synthetic ME Learner', 'email' => 'me-practice@example.test']);
        $this->actingAs($user);
        $sidebarItems = collect(app(SidebarMenu::class)->groupsFor($user))->flatMap(fn (array $group) => $group['items']);
        $sidebarEntry = $sidebarItems->firstWhere('route', 'portal.student.me-practice');
        $this->assertNotNull($sidebarEntry);
        $this->assertSame('Ôn tập ME lớp 1–5', $sidebarEntry['label']);
        $this->assertSame(route('portal.student.me-practice'), $sidebarEntry['url']);

        $filled = $this->get('/portal/me-practice')->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8');
        $empty = $this->get('/portal/me-practice?grade=5')->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8');

        foreach (['filled' => $filled, 'empty' => $empty] as $state => $response) {
            $html = $response->getContent();
            $document = new \DOMDocument;
            $this->assertTrue($document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING));
            $xpath = new \DOMXPath($document);
            // Inspect visible SSR markup, never the serialized Inertia page props.
            $text = preg_replace('/\s+/u', ' ', $xpath->query('//body')->item(0)->textContent);
            $this->assertStringContainsString('tài liệu tự luyện', $text);
            $this->assertStringContainsString('không chấm điểm trực tuyến, không lưu kết quả và không kèm đáp án', $text);
            for ($grade = 1; $grade <= 5; $grade++) {
                $url = route('portal.student.me-practice', ['grade' => $grade], false);
                $links = $xpath->query('//nav[@aria-label="Chọn khối lớp ôn tập ME"]/a[@href="'.$url.'"]');
                $this->assertSame(1, $links->length);
                $this->assertSame("Lớp {$grade}", trim($links->item(0)->textContent));
                $this->assertSame(($state === 'filled' ? 1 : 5) === $grade ? 'page' : '', $links->item(0)->getAttribute('aria-current'));
            }
            foreach (['drive.google.com', 'docs.google.com', 'drive_id', 'pdf_source_id', 'audio_source_id', 'sha256', 'answer_key', 'teacher_audio', 'originals/', 'storage/app/', base_path(), storage_path(), $first->pdfSource->path, $first->audioSource->path] as $privateValue) {
                $this->assertStringNotContainsString($privateValue, $html);
            }

            if ($state === 'filled') {
                $this->assertStringContainsString('15 đề hiện có', $text);
                $this->assertSame(15, $xpath->query('//section[@aria-label="Danh sách đề ôn tập ME"]/article')->length);
                $this->assertSame(15, $xpath->query('//audio')->length);
                foreach ($resources as $resource) {
                    $number = str_pad((string) $resource->exam_number, 2, '0', STR_PAD_LEFT);
                    $audioUrl = route('portal.student.me-practice.audio', $resource);
                    $pdfUrl = route('portal.student.me-practice.pdf', $resource);
                    $this->assertSame(1, $xpath->query('//article[.//h3[contains(., "Đề '.$number.' · Lớp 1")]]//audio[@src="'.$audioUrl.'" and @controls and @preload="none" and not(@autoplay)]')->length);
                    $this->assertSame(1, $xpath->query('//a[@href="'.$pdfUrl.'" and @target="_blank" and contains(., "Mở đề PDF")]')->length);
                    $this->assertSame(1, $xpath->query('//a[@href="'.$pdfUrl.'?download=1" and contains(., "Tải PDF")]')->length);
                }
            } else {
                $this->assertStringContainsString('0 đề hiện có', $text);
                $this->assertStringNotContainsString('15 đề hiện có', $text);
                $this->assertStringContainsString('Chưa có đề ôn tập ME cho lớp 5', $text);
                $this->assertStringContainsString('Hiện chưa có cặp đề PDF và file nghe nào được đăng cho khối lớp này.', $text);
                $this->assertSame(0, $xpath->query('//audio | //section[@aria-label="Danh sách đề ôn tập ME"]/article')->length);
            }
        }

        $evidenceDir = getenv('ME_PRACTICE_EVIDENCE_DIR');
        if ($evidenceDir !== false && $evidenceDir !== '') {
            $directory = realpath($evidenceDir);
            $this->assertNotFalse($directory, 'Evidence directory must already exist.');
            $this->assertTrue(is_dir($directory) && str_starts_with($directory, realpath(base_path()).DIRECTORY_SEPARATOR), 'Evidence directory must be strictly inside this worktree.');
            foreach (['filled' => $filled, 'empty' => $empty] as $state => $response) {
                $path = $directory.DIRECTORY_SEPARATOR.$state.'.html';
                $this->assertFalse(is_link($path), 'Evidence files must not be symbolic links.');
                $this->assertTrue(! file_exists($path) || (is_file($path) && stat($path)['nlink'] === 1), 'Evidence files must not be directories or hard links.');
                $this->assertSame(strlen($response->getContent()), file_put_contents($path, $response->getContent()));
            }
        }
    }

    public function test_private_pdf_download_audio_and_range(): void
    {
        $r = $this->resource();
        $this->actingAs($this->learner())->get("/portal/me-practice/{$r->id}/pdf")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get("/portal/me-practice/{$r->id}/pdf?download=1")->assertDownload('me-grade-1-exam-1.pdf');
        $this->get("/portal/me-practice/{$r->id}/audio", ['Range' => 'bytes=0-9'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-9/103');
    }

    public function test_unpublished_unknown_cross_kind_and_teacher_sources_are_denied(): void
    {
        $r = $this->resource();
        $this->actingAs($this->learner());
        $this->get('/portal/me-practice/999999/pdf')->assertNotFound();
        $r->update(['pdf_source_id' => $r->audio_source_id]);
        $this->get("/portal/me-practice/{$r->id}/pdf")->assertNotFound();
        $r->audioSource->update(['role' => 'teacher_audio']);
        $this->get("/portal/me-practice/{$r->id}/audio")->assertNotFound();
        $r->update(['published' => false]);
        $this->get("/portal/me-practice/{$r->id}/audio")->assertNotFound();
        $r->batch->update(['published_at' => null, 'unpublished_at' => now()]);
        $this->get('/portal/me-practice')->assertInertia(fn (Assert $p) => $p->has('resources', 0));
    }

    public function test_publication_membership_and_original_integrity_are_independent_guards(): void
    {
        $r = $this->resource();
        $this->actingAs($this->learner());
        $r->batch->update(['published_at' => null]);
        $this->get("/portal/me-practice/{$r->id}/pdf")->assertNotFound();
        $r->batch->update(['published_at' => now()]);
        $r->update(['published' => false]);
        $this->get("/portal/me-practice/{$r->id}/pdf")->assertNotFound();
        $r->update(['published' => true]);
        $other = MePracticeBatch::create(['name' => 'other', 'inventory_sha256' => str_repeat('b', 64), 'published_at' => now()]);
        $r->pdfSource->update(['batch_id' => $other->id]);
        $this->get("/portal/me-practice/{$r->id}/pdf")->assertNotFound();
        $r->pdfSource->update(['batch_id' => $r->batch_id]);
        Storage::disk('me_practice')->put($r->pdfSource->path, '%PDF-changed');
        $this->get("/portal/me-practice/{$r->id}/pdf")->assertNotFound();
        Storage::disk('me_practice')->delete($r->audioSource->path);
        $this->get("/portal/me-practice/{$r->id}/audio")->assertNotFound();
    }

    public function test_list_contains_at_most_fifteen_distinct_exams(): void
    {
        $r = $this->resource();
        for ($exam = 2; $exam <= 16; $exam++) {
            MePracticeResource::create(['batch_id' => $r->batch_id, 'grade' => 1, 'exam_number' => $exam, 'title' => "ME {$exam}", 'pdf_source_id' => $r->pdf_source_id, 'audio_source_id' => $r->audio_source_id, 'published' => true]);
        }
        $this->actingAs($this->learner())->get('/portal/me-practice')
            ->assertInertia(fn (Assert $p) => $p->has('resources', 15)->where('resources.14.exam_number', 15));
    }

    public function test_no_syllabus_or_pronunciation_or_generic_source_download_is_created(): void
    {
        $r = $this->resource();
        $this->actingAs($this->learner())->get("/portal/me-practice/sources/{$r->pdf_source_id}")->assertNotFound();
        $this->assertDatabaseCount('syllabus_documents', 0);
        $this->get("/portal/pronunciation/sample/{$r->pdf_source_id}")->assertNotFound();
    }
}
