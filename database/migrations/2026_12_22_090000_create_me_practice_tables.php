<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('me_practice_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->char('inventory_sha256', 64);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('unpublished_at')->nullable();
            $table->timestamps();
        });
        Schema::create('me_practice_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')->constrained('me_practice_batches')->restrictOnDelete();
            $table->string('drive_id', 100)->unique();
            $table->string('role', 30);
            $table->string('visibility', 20)->default('private');
            $table->json('metadata');
            $table->string('status', 20);
            $table->char('sha256', 64)->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->string('mime', 120);
            $table->string('path')->nullable()->unique();
            $table->timestamps();
        });
        Schema::create('me_practice_resources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')->constrained('me_practice_batches')->restrictOnDelete();
            $table->unsignedTinyInteger('grade');
            $table->unsignedTinyInteger('exam_number');
            $table->string('title');
            $table->foreignId('pdf_source_id')->constrained('me_practice_sources')->restrictOnDelete();
            $table->foreignId('audio_source_id')->constrained('me_practice_sources')->restrictOnDelete();
            $table->boolean('published')->default(false);
            $table->timestamps();
            $table->unique(['batch_id', 'grade', 'exam_number']);
            $table->index(['grade', 'published', 'exam_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('me_practice_resources');
        Schema::dropIfExists('me_practice_sources');
        Schema::dropIfExists('me_practice_batches');
    }
};
