<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/**
 * Личные настройки плагинов Admin: порядок и видимость вкладок и виджетов каждого администратора.
 * Одна строка на пару (пользователь, плагин); сама раскладка лежит JSON-ом (формат: Workspace\LayoutManager).
 * Используется, когда у плагина storage = database. При storage = cookie таблица не нужна.
 */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('admin_user_layouts', function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 64);
            $table->string('plugin', 64);
            $table->text('layout');
            $table->integer('updated_at');
            $table->unique(['user_id', 'plugin']);
        });
    }
};
