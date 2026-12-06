<?php

declare(strict_types=1);

namespace App\Application\Publicaciones;

use Illuminate\Database\Query\Builder;

/** Compares all sources during a guarded migration or recovery rehearsal. */
class RehearsalPublicationCatalog extends PublicPublicationCatalog
{
    public function query(array $filters = []): Builder
    {
        app(LegacyPublicationRehearsal::class)->assertDisposable();
        return parent::query($filters);
    }

    protected function includesLegacySources(): bool
    {
        return true;
    }
}
