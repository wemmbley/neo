<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/**
 * Таблицы мониторинга очередей (владелец: QueueServiceProvider, пишет QueueRecorder).
 *
 *   queue_monitor_jobs     история выполнения: одна строка на попытку (успех, повтор, провал)
 *   queue_monitor_workers  живые воркеры: сердцебиение раз в несколько секунд
 *
 * Времена хранятся как unix-timestamp (integer), как и в таблице jobs.
 */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('queue_monitor_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->nullable();
            $table->string('connection', 120);
            $table->string('queue', 120);
            $table->string('name', 255);
            $table->string('status', 20);
            $table->integer('attempts')->default(1);
            $table->integer('wait_ms')->nullable();
            $table->integer('duration_ms')->nullable();
            $table->string('worker', 120)->nullable();
            $table->text('error')->nullable();
            $table->integer('started_at');
            $table->integer('finished_at');
            $table->index('started_at');
            $table->index(['status', 'started_at']);
            $table->index(['queue', 'started_at']);
        });

        Schema::create('queue_monitor_workers', function (Blueprint $table) {
            $table->string('id', 120)->primary();
            $table->integer('pid');
            $table->string('host', 120);
            $table->string('connection', 120);
            $table->string('queues', 255);
            $table->string('status', 20);
            $table->string('current', 255)->nullable();
            $table->integer('started_at');
            $table->integer('last_seen');
            $table->integer('processed')->default(0);
            $table->integer('failed')->default(0);
            $table->bigInteger('memory')->default(0);
            $table->index('last_seen');
        });
    }
};
