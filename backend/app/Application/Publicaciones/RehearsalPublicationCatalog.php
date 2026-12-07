<?php

declare(strict_types=1);

namespace App\Application\Publicaciones;

use Illuminate\Database\Query\Builder;

/** Compares all sources during a guarded migration or recovery rehearsal. */
class RehearsalPublicationCatalog extends PublicPublicationCatalog
{
    public function query(array $filters = []): Builder
    {
        $rehearsal = app(LegacyPublicationRehearsal::class);
        $rehearsal->assertDisposable();
        if (! $rehearsal->sourceTablesRetained()) {
            throw new LegacyRehearsalBlocked('Restore both legacy source tables before comparing the complete catalog.');
        }
        return parent::query($filters);
    }

    protected function includesLegacySources(): bool
    {
        return true;
    }
}
