<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MePracticeResource;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class StudentPracticeResourceController extends Controller
{
    private function authorizeStudent(Request $request): void
    {
        $user = $request->user();
        // The shared linkedTo helper includes parent email matches; this flow requires direct student identity.
        abort_unless($user && $user->can('portal.student') && Student::where('user_id', $user->id)->exists(), 403);
    }

    public function index(Request $request): Response
    {
        $this->authorizeStudent($request);
        $data = $request->validate(['grade' => ['sometimes', 'required', 'integer', 'between:1,5']]);
        $grade = (int) ($data['grade'] ?? 1);
        $ids = MePracticeResource::published()->where('grade', $grade)
            ->selectRaw('MIN(me_practice_resources.id)')->groupBy('exam_number');
        $resources = MePracticeResource::whereIn('id', $ids)
            ->orderBy('exam_number')->limit(15)->get(['id', 'exam_number', 'title'])
            ->map(fn (MePracticeResource $r): array => [
                'id' => $r->id, 'exam_number' => $r->exam_number, 'title' => $r->title,
                'pdf_url' => route('portal.student.me-practice.pdf', $r->id),
                'audio_url' => route('portal.student.me-practice.audio', $r->id),
            ]);

        $response = Inertia::render('Portal/MePractice', ['grade' => $grade, 'resources' => $resources])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    public function pdf(Request $request, string $resource): BinaryFileResponse
    {
        return $this->asset($request, $resource, 'pdf');
    }

    public function audio(Request $request, string $resource): BinaryFileResponse
    {
        return $this->asset($request, $resource, 'audio');
    }

    private function asset(Request $request, string $id, string $kind): BinaryFileResponse
    {
        $this->authorizeStudent($request);
        $resource = MePracticeResource::published()->with(['pdfSource', 'audioSource'])->findOrFail($id);
        $source = $kind === 'pdf' ? $resource->pdfSource : $resource->audioSource;
        abort_unless(preg_match('/\Aoriginals\/[a-f0-9-]+\.blob\z/', $source->path), 404);
        $disk = Storage::disk('me_practice');
        $root = realpath($disk->path(''));
        $path = $disk->path($source->path);
        $actual = realpath($path);
        abort_unless($root && $actual && str_starts_with($actual, $root.DIRECTORY_SEPARATOR) && ! is_link($path) && ! is_link(dirname($path)) && is_file($actual), 404);
        abort_unless(filesize($actual) === $source->bytes && hash_file('sha256', $actual) === $source->sha256, 404);
        $extension = $kind === 'pdf' ? 'pdf' : 'mp3';
        $response = response()->file($actual, [
            'Content-Type' => $source->mime,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->setContentDisposition(
            $kind === 'pdf' && $request->query('download') === '1' ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE,
            "me-grade-{$resource->grade}-exam-{$resource->exam_number}.{$extension}",
        );

        // BinaryFileResponse handles native byte-range playback after authorization.
        return $response;
    }
}
