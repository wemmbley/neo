<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/** HTML-атрибут id у пункта меню (вкладка «Дополнительно» → «ID»). */
return new class extends Migration
{
    public function table(): void
    {
        Schema::extend('menu_items', function (Blueprint $table): void {
            $table->string('css_id', 120)->nullable();
        });
    }
};
