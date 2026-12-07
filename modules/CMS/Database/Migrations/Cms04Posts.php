<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/** Записи. Мастер-язык лежит здесь, переводы в post_translations (итерация «Локализация»). Обложка: Media, коллекция cover. */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug', 180);
            $table->text('excerpt')->nullable();
            $table->longText('description')->nullable();    // Wysiwyg: JSON-документ Compilers
            $table->string('status', 20)->default('draft'); // draft | published | scheduled | archived
            $table->dateTime('published_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'published_at']);
        });
    }
};
