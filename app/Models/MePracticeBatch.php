<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MePracticeBatch extends Model
{
    protected $fillable = ['name', 'inventory_sha256', 'published_at', 'unpublished_at'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'unpublished_at' => 'datetime'];
    }
}
