<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Persistence\Database\Schema\Blueprint;

/**
 * Меню сайта и их пункты. Вложенность любой глубины: parent_id + position (порядок среди соседей).
 * type: internal (страница или запись), external (внешний URL), taxonomy (категория или метка), resource (произвольная
 * сущность), custom (произвольная ссылка). Для internal, taxonomy и resource адрес берётся по ref («page:12», «term:3»).
 */
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('menus', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug', 80);
            $table->timestamps();
            $table->unique('slug');
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('menu_id');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->integer('position')->default(0);
            $table->string('type', 20)->default('custom');
            $table->string('title');
            $table->string('url', 500)->nullable();
            $table->string('ref', 120)->nullable();
            $table->string('target', 10)->default('_self');   // _self | _blank
            $table->string('css_classes')->nullable();
            $table->string('icon', 120)->nullable();
            $table->string('visibility', 20)->default('all'); // all | guests | auth | hidden
            $table->timestamps();
            $table->index(['menu_id', 'parent_id', 'position']);
        });
    }
};
