<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/** Демо-таблица для ShowcaseResource: по колонке на каждый тип поля админки. Можно удалить вместе с ресурсом и моделью. */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('showcases', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->text('summary')->nullable();
            $table->longText('body')->nullable();          // Wysiwyg: JSON-документ
            $table->decimal('price', 10, 2)->nullable();
            $table->integer('quantity')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->timestamp('verified_at')->nullable();  // Boolean::timestamp()
            $table->date('release_date')->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->string('brand_color', 20)->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('author_id')->nullable();
            $table->json('categories')->nullable();        // Select::multiple()
            $table->json('tags')->nullable();              // Select::tags()
            $table->json('features')->nullable();          // Repeater
            $table->json('photos')->nullable();            // Repeater с картинками (галерея строк)
            $table->string('secret')->nullable();          // Password (хэш)
            $table->string('legacy_image')->nullable();    // Image без Media: путь в колонке
            $table->string('legacy_file')->nullable();     // File без Media: путь в колонке
            $table->timestamps();
            $table->softDeletes();
        });
    }
};
