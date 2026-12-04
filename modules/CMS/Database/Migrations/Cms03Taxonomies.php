<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/**
 * Таксономии: taxonomies (category, tag), terms (термины) и termables (полиморфная привязка терминов к любым ресурсам).
 * Название и описание мастер-языка лежат в terms, переводы на другие языки в term_translations (итерация «Локализация»).
 */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('taxonomies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);                     // category | tag
            $table->boolean('is_hierarchical')->default(false);
            $table->timestamps();
            $table->unique('code');
        });

        Schema::create('terms', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('taxonomy_id');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name');
            $table->string('slug', 180);
            $table->text('description')->nullable();
            $table->integer('sort')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['taxonomy_id', 'slug']);
            $table->index('parent_id');
        });

        Schema::create('termables', function (Blueprint $table) {
            $table->unsignedBigInteger('term_id');
            $table->string('termable_type', 120);
            $table->unsignedBigInteger('termable_id');
            $table->integer('sort')->default(0);
            $table->primary(['term_id', 'termable_type', 'termable_id']);
            $table->index(['termable_type', 'termable_id']);
        });
    }
};
