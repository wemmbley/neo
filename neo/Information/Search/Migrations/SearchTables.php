<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Search\Index\SearchSchema;

return new class extends Migration
{
    public function table(): void
    {
        SearchSchema::define(Schema::create(...));
    }
};
