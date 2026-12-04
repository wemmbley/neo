<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/**
 * Пермалинки: адрес сущности хранится в БД и не умирает. Смена адреса создаёт новую строку, а старая остаётся
 * (is_current = 0) и отвечает 308 на актуальный. Уникальность path обеспечивает сама БД.
 */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('permalinks', function (Blueprint $table) {
            $table->id();
            $table->string('path', 191);                    // без ведущего «/», в нижнем регистре: post/moi-pervyi-post
            $table->string('permalinkable_type', 120);      // класс сущности (полиморфная связь)
            $table->unsignedBigInteger('permalinkable_id');
            $table->boolean('is_current')->default(true);
            $table->timestamp('created_at')->nullable();
            $table->unique('path');
            $table->index(['permalinkable_type', 'permalinkable_id']);
        });
    }
};
