<?php

declare(strict_types=1);

namespace Neo\Information\Media\Support;

use Neo\Information\Persistence\Database\Schema\Blueprint;

/** Колонки таблицы `media`. Используется миграцией модуля. */
final class MediaTable
{
    public static function define(Blueprint $table): void
    {
        $table->id();
        $table->morphs('model');
        $table->string('uuid', 36)->unique();
        $table->string('collection_name', 128)->default('default');
        $table->string('name');
        $table->string('file_name');
        $table->string('mime_type', 127)->nullable();
        $table->string('disk', 64);
        $table->string('conversions_disk', 64)->nullable();
        $table->unsignedBigInteger('size')->default(0);
        $table->string('hash', 64)->nullable();
        $table->integer('width')->nullable();
        $table->integer('height')->nullable();
        $table->json('custom_properties')->nullable();
        $table->json('generated_conversions')->nullable();
        $table->integer('order_column')->nullable();
        $table->timestamps();

        $table->index(['model_type', 'model_id', 'collection_name']);
        $table->index('hash');
    }
}
