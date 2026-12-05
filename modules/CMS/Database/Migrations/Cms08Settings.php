<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/** Настройки CMS: одна строка на группу (site, comments), значения в data (JSON). */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('cms_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->longText('data')->nullable();
            $table->timestamps();
            $table->unique('name');
        });
    }
};
