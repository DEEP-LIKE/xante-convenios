<?php

use App\Models\Client;
use App\Services\HubspotSyncService;
use Illuminate\Support\Facades\Http;

test('accepted deals create clients once and update them afterwards', function () {
    Http::fake([
        '*/crm/v3/objects/deals/search' => Http::response(['results' => [[
            'id' => '77',
            'properties' => [
                'estatus_de_convenio' => 'Aceptado', 'num_associated_contacts' => '1',
                'dealname' => 'Trato', 'nombre_completo' => 'Ana Prueba', 'createdate' => '2026-12-01T00:00:00Z',
            ],
        ]]]),
        '*/associations/*' => Http::response(['results' => [['id' => '88', 'toObjectId' => 88]]]),
        '*/contacts/88*' => Http::response(['id' => '88', 'properties' => [
            'xante_id' => '555', 'firstname' => 'Ana', 'lastname' => 'Prueba', 'email' => 'ana@example.com',
        ]]),
        '*' => Http::response(['results' => []]),
    ]);

    $first = app(HubspotSyncService::class)->syncClients(maxPages: 1);
    $second = app(HubspotSyncService::class)->syncClients(maxPages: 1);

    expect($first['new_clients'])->toBe(1)
        ->and($second['updated_clients'])->toBe(1)
        ->and(Client::where('xante_id', '555')->count())->toBe(1);
});
