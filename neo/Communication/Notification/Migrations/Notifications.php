<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/**
 * История уведомлений пользователей (канал `database`). Отдельная таблица от очереди и от брокера:
 * это долгоживущие бизнес-данные, которые показываются в интерфейсе («колокольчик»).
 */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('type', 190);
            $table->string('notifiable_type', 190);
            $table->string('notifiable_id', 64);
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at');
            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
        });
    }
};
