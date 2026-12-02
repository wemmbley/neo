<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/**
 * Таблицы очереди (владелец: QueueServiceProvider).
 *
 *   jobs         постоянная очередь задач (драйвер `database`)
 *   failed_jobs  задачи, исчерпавшие попытки (для любого драйвера)
 *
 * Все времена в jobs хранятся как unix-timestamp (integer): так нет проблем с часовыми поясами,
 * и условия вида available_at <= now одинаково работают на SQLite и MySQL.
 */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue', 120);
            $table->longText('payload');
            $table->integer('attempts')->default(0);
            $table->integer('reserved_at')->nullable();
            $table->integer('available_at');
            $table->integer('created_at');
            $table->index(['queue', 'reserved_at', 'available_at']);
        });

        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->unique();
            $table->string('connection', 120);
            $table->string('queue', 120);
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at');
        });
    }
};
