<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/**
 * Контентные переводы любой сущности (записи, страницы, термины, ваши модели): одна строка на сущность и язык,
 * переведённые поля лежат в data (JSON). Всё остальное (адрес, статус, даты, обложка, связи) остаётся в мастер-сущности.
 * SEO-поля переводов хранятся в seo_meta (там уже есть колонка locale).
 */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('cms_translations', function (Blueprint $table) {
            $table->id();
            $table->string('translatable_type', 120);
            $table->unsignedBigInteger('translatable_id');
            $table->string('locale', 12);
            $table->longText('data')->nullable();           // {"title": "...", "excerpt": "...", "description": {...}}
            $table->timestamps();
            $table->unique(['translatable_type', 'translatable_id', 'locale']);
        });
    }
};
