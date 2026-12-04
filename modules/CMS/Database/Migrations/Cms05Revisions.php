<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/** Ревизии любой сущности: кто, когда и что изменил. changes = {"поле": {"old": ..., "new": ...}}. */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('revisions', function (Blueprint $table) {
            $table->id();
            $table->string('revisionable_type', 120);
            $table->unsignedBigInteger('revisionable_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action', 20);                   // created | updated
            $table->json('changes')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['revisionable_type', 'revisionable_id']);
        });
    }
};
