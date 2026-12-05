<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/**
 * Страницы. template: имя Blade-файла темы (About → Pages/About.blade.php), уникально и не меняется.
 * data: значения дополнительных полей ресурса (JSON). Мастер-язык здесь, переводы в page_translations (итерация «Локализация»).
 */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug', 180);
            $table->string('template', 120);
            $table->text('excerpt')->nullable();
            $table->string('status', 20)->default('draft');   // draft | published | scheduled | archived
            $table->dateTime('published_at')->nullable();
            $table->longText('data')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique('template');
            $table->index(['status', 'published_at']);
        });
    }
};
