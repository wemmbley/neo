<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/**
 * Медиабиблиотека. Файл в Neo всегда принадлежит модели-владельцу, поэтому файлы библиотеки владеет media_items
 * (одна строка на файл: папка, заголовок, alt). media_folders: папки; system = 'uploads' у системной папки загрузок
 * пользователей (её нельзя переименовать и удалить).
 */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('media_folders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name', 150);
            $table->string('system', 20)->nullable();
            $table->integer('sort')->default(0);
            $table->timestamps();
            $table->index('parent_id');
        });

        Schema::create('media_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('folder_id')->nullable();
            $table->string('title')->nullable();
            $table->string('alt')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index('folder_id');
        });
    }
};
