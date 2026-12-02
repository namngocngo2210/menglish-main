<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MePracticeResource extends Model
{
    protected $fillable = ['batch_id', 'grade', 'exam_number', 'title', 'pdf_source_id', 'audio_source_id', 'published'];

    protected function casts(): array
    {
        return ['batch_id' => 'integer', 'pdf_source_id' => 'integer', 'audio_source_id' => 'integer', 'grade' => 'integer', 'exam_number' => 'integer', 'published' => 'boolean'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MePracticeBatch::class, 'batch_id');
    }

    public function pdfSource(): BelongsTo
    {
        return $this->belongsTo(MePracticeSource::class, 'pdf_source_id');
    }

    public function audioSource(): BelongsTo
    {
        return $this->belongsTo(MePracticeSource::class, 'audio_source_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('published', true)
            ->whereBetween('grade', [1, 5])->whereBetween('exam_number', [1, 15])
            ->whereHas('batch', fn (Builder $q) => $q->whereNotNull('published_at')->whereNull('unpublished_at'))
            ->whereHas('pdfSource', fn (Builder $q) => $q->where('role', 'exam_pdf')->where('mime', 'application/pdf')->where('status', 'valid')->where('visibility', 'private')->whereNotNull('path')->whereColumn('me_practice_sources.batch_id', 'me_practice_resources.batch_id'))
            ->whereHas('audioSource', fn (Builder $q) => $q->where('role', 'student_audio')->where('mime', 'audio/mpeg')->where('status', 'valid')->where('visibility', 'private')->whereNotNull('path')->whereColumn('me_practice_sources.batch_id', 'me_practice_resources.batch_id'));
    }
}
