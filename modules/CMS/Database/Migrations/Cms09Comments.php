<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/**
 * Комментарии: универсальная таблица для любой сущности (полиморфная связь), деревом через parent_id.
 * comment_locks: запрет комментариев для конкретной сущности.
 */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->string('commentable_type', 120);
            $table->unsignedBigInteger('commentable_id');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();   // зарегистрированный автор
            $table->string('author_name', 120)->nullable();
            $table->string('author_email', 190)->nullable();
            $table->text('body');
            $table->string('status', 20)->default('pending');    // pending | approved | rejected | spam | trash
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();
            $table->index(['commentable_type', 'commentable_id', 'status']);
            $table->index('status');
            $table->index('parent_id');
            $table->index(['ip', 'created_at']);
        });

        Schema::create('comment_locks', function (Blueprint $table) {
            $table->string('commentable_type', 120);
            $table->unsignedBigInteger('commentable_id');
            $table->primary(['commentable_type', 'commentable_id']);
        });
    }
};
