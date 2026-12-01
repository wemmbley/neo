<?php

declare(strict_types=1);

use Neo\Information\Media\Support\MediaTable;
use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/**
 * Таблица media (владелец: MediaServiceProvider). Описание колонок лежит в MediaTable,
 * чтобы его можно было переиспользовать (например, в тестах).
 */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('media', function (Blueprint $table) {
            MediaTable::define($table);
        });
    }
};
