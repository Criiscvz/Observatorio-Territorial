<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Migrations\Migration;

final class LegacyPublicationTables
{
    public static function retirement(): Migration
    {
        return require database_path('migrations/2026_12_15_000001_retire_legacy_publication_tables.php');
    }
}
