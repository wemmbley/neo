<?php

declare(strict_types=1);

use Neo\Information\Persistence\Database\Facades\Schema;
use Neo\Information\Persistence\Database\Migrations\Migration;
use Neo\Information\Search\Index\SearchSchema;

return new class extends Migration
{
    public function __construct()
    {
        # Таблицы индекса создаются на том же соединении, которое использует поиск (config/search.php).
        $this->connection = config('search.connection');
    }

    public function table(): void
    {
        SearchSchema::define(Schema::create(...));
    }
};
