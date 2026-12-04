<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/** Приватные ссылки предпросмотра: в БД только хэш токена, сам токен виден один раз при создании ссылки. */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('preview_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('previewable_type', 120);
            $table->unsignedBigInteger('previewable_id');
            $table->string('token_hash', 64);
            $table->dateTime('expires_at');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique('token_hash');
            $table->index(['previewable_type', 'previewable_id']);
        });
    }
};
