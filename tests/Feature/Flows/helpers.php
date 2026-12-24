<?php

use App\Models\Agreement;
use App\Models\Client;
use App\Models\StateCommissionRate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

function staff(string $role): User
{
    return User::factory()->create(['email' => uniqid($role).'@xante.com', 'role' => $role]);
}

function fakeHubspot(): void
{
    Http::fake(['api.hubapi.com/*' => Http::response(['id' => '1', 'results' => []])]);
}

/**
 * La migración que amplía los estados de quote_validations solo aplica en MySQL;
 * en SQLite queda el CHECK original, así que se omite durante la prueba.
 */
function allowMysqlOnlyStatuses(): void
{
    if (DB::getDriverName() === 'sqlite') {
        DB::statement('PRAGMA ignore_check_constraints = ON');
    }
}

function agreementFor(User $user, array $attributes = []): Agreement
{
    StateCommissionRate::firstOrCreate(
        ['state_name' => 'Hidalgo'],
        ['state_code' => 'HGO', 'commission_percentage' => 8, 'is_active' => true],
    );

    $client = Client::factory()->create([
        'name' => 'Cliente Prueba',
        'email' => 'cliente@example.com',
        'phone' => '5512345678',
        'hubspot_id' => (string) random_int(1000, 999999),
        'hubspot_deal_id' => (string) random_int(1000, 999999),
    ]);

    return Agreement::create(array_merge([
        'client_id' => $client->id,
        'created_by' => $user->id,
        'status' => 'wizard1_in_progress',
        'current_step' => 5,
        'wizard_data' => [
            'client_id' => $client->id,
            'xante_id' => $client->xante_id,
            'holder_name' => 'Cliente Prueba',
            'holder_email' => 'cliente@example.com',
            'holder_phone' => '5512345678',
            'domicilio_convenio' => 'Calle Uno 1',
            'comunidad' => 'Real',
            'estado_propiedad' => 'Hidalgo',
            'valor_convenio' => 1000000,
            'precio_promocion' => 1080000,
            'porcentaje_comision_sin_iva' => 6.5,
            'state_commission_percentage' => 8,
            'monto_credito' => 200000,
            'isr' => 0,
            'cancelacion_hipoteca' => 20000,
            'monto_comision_sin_iva' => 65000,
            'comision_total_pagar' => 75400,
            'ganancia_final' => 704600,
        ],
    ], $attributes));
}
