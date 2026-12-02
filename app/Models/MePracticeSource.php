<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MePracticeSource extends Model
{
    protected $fillable = ['batch_id', 'drive_id', 'role', 'visibility', 'metadata', 'status', 'sha256', 'bytes', 'mime', 'path'];

    protected function casts(): array
    {
        return ['batch_id' => 'integer', 'metadata' => 'array', 'bytes' => 'integer'];
    }
}
