<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class RetiredPublicationRoutesTest extends TestCase
{
    public function test_retired_crud_routes_are_no_longer_available(): void
    {
        $id = '10000000-0000-4000-8000-000000000001';

        foreach (['articulos', 'reportes'] as $resource) {
            $collection = '/api/'.$resource;
            $detail = $collection.'/'.$id;

            $this->getJson($collection)->assertNotFound();
            $this->postJson($collection)->assertNotFound();
            $this->getJson($detail)->assertNotFound();
            $this->putJson($detail)->assertNotFound();
            $this->deleteJson($detail)->assertNotFound();
        }
    }
}
