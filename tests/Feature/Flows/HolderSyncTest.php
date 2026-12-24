<?php

use App\Filament\Pages\CreateAgreementWizard;
use App\Models\Agreement;
use App\Models\Client;
use App\Models\User;
use App\Services\HubspotSyncService;
use App\Services\PdfGenerationService;
use App\Services\ValidationService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    allowMysqlOnlyStatuses();
    Mail::fake();
    Notification::fake();
    $this->user = staff('ejecutivo');
});

/** Convenio abierto con los datos de una persona cuya ficha cambió después. */
function agreementWithNewHolder(User $user, array $attributes = []): Agreement
{
    $agreement = agreementFor($user, $attributes);
    $agreement->update(['wizard_data' => array_merge($agreement->wizard_data, ['holder_rfc' => 'RFC-CAPTURADO'])]);
    $agreement->client->update([
        'name' => 'Titular Nuevo', 'email' => 'nuevo@example.com', 'phone' => '+52-55-1234-5678', 'rfc' => null,
    ]);

    return $agreement->refresh();
}

function openWizard(User $user, Agreement $agreement)
{
    return Livewire::actingAs($user)->test(CreateAgreementWizard::class, ['agreement' => $agreement->id])->assertOk();
}

test('a holder changed in hubspot reaches the open agreement and its documents', function () {
    $agreement = agreementFor($this->user);
    $client = $agreement->client;
    Client::whereKey($client->id)->toBase()->update(['updated_at' => now()->subDay()]);

    Http::fake([
        '*/deals/search' => Http::response(['results' => [['id' => $client->hubspot_deal_id, 'properties' => [
            'estatus_de_convenio' => 'Aceptado', 'num_associated_contacts' => '1',
        ]]]]),
        '*/associations/*' => Http::response(['results' => [['id' => $client->hubspot_id, 'toObjectId' => $client->hubspot_id]]]),
        '*/contacts/*' => Http::response(['id' => $client->hubspot_id, 'properties' => [
            'xante_id' => preg_replace('/\D/', '', $client->xante_id), 'firstname' => 'Titular', 'lastname' => 'Nuevo',
            'lastmodifieddate' => now()->toIso8601String(),
        ]]),
        '*' => Http::response(['results' => []]),
    ]);
    app(HubspotSyncService::class)->syncClients(maxPages: 1);

    openWizard($this->user, $agreement)
        ->assertSet('data.holder_name', 'Titular Nuevo')
        ->assertSee('El titular cambió de')
        ->call('saveStepData', 3);

    $agreement->refresh();
    expect($agreement->wizard_data['holder_name'])->toBe('Titular Nuevo')
        ->and(app(PdfGenerationService::class)->prepareTemplateData($agreement)['holder_name'])->toBe('Titular Nuevo');
});

test('opening an agreement does not write to the database', function () {
    $agreement = agreementWithNewHolder($this->user);
    $before = [$agreement->getAttributes(), $agreement->client->getAttributes()];

    openWizard($this->user, $agreement);

    expect([$agreement->fresh()->getAttributes(), $agreement->client->fresh()->getAttributes()])->toEqual($before);
});

test('only conflicting data is listed and applying it keeps what was captured', function () {
    $agreement = agreementWithNewHolder($this->user);

    $page = openWizard($this->user, $agreement);
    expect(array_keys($page->get('clientDifferences')))->toBe(['holder_email']);

    $page->assertSee('nuevo@example.com')
        ->set('data.holder_occupation', 'Sin guardar todavía')
        ->call('applyClientData')
        ->assertSet('data.holder_email', 'nuevo@example.com')
        ->assertSet('data.holder_rfc', 'RFC-CAPTURADO')
        ->assertSet('data.holder_occupation', 'Sin guardar todavía')
        ->assertDontSee('Revisa los datos del titular');

    $saved = $agreement->refresh()->wizard_data;
    expect($saved['holder_email'])->toBe('nuevo@example.com')
        ->and($saved['holder_name'])->toBe('Titular Nuevo')
        ->and($saved['holder_rfc'])->toBe('RFC-CAPTURADO')
        ->and($saved['valor_convenio'])->toEqual(1000000);
});

test('keeping the agreement data hides the notice and changes nothing', function () {
    $agreement = agreementWithNewHolder($this->user);

    openWizard($this->user, $agreement)
        ->call('dismissHolderNotice')
        ->assertDontSee('Revisa los datos del titular')
        ->assertSet('data.holder_email', 'cliente@example.com');

    expect($agreement->refresh()->wizard_data['holder_email'])->toBe('cliente@example.com');
});

test('there is no notice when the data matches or while it is being edited', function () {
    openWizard($this->user, agreementFor($this->user))
        ->assertDontSee('Revisa los datos del titular')
        ->set('data.holder_email', 'corregido@example.com')
        ->assertDontSee('Revisa los datos del titular');
});

test('a civil status unknown to the form is never offered', function () {
    $agreement = agreementFor($this->user);
    $agreement->update(['wizard_data' => array_merge($agreement->wizard_data, ['holder_civil_status' => 'soltero'])]);
    $agreement->client->update(['civil_status' => 'Casado por lo civil']);

    openWizard($this->user, $agreement)->assertSet('clientDifferences', []);
});

test('approving keeps the current holder name', function () {
    fakeHubspot();
    $agreement = agreementFor($this->user);
    app(ValidationService::class)->requestValidation($agreement, $this->user);
    $agreement->client->update(['name' => 'Titular Nuevo']);

    openWizard(staff('coordinador_fi'), $agreement)
        ->call('approveAgreementAction')
        ->assertSet('data.holder_name', 'Titular Nuevo');
});

test('documents use a holder name changed while the page was open', function () {
    fakeHubspot();
    $agreement = agreementFor($this->user, ['validation_status' => 'approved', 'can_generate_documents' => true]);
    $this->mock(PdfGenerationService::class)->shouldReceive('generateAllDocuments')->once()->andReturn([]);

    $page = openWizard($this->user, $agreement);
    $agreement->client->update(['name' => 'Titular Nuevo']);
    $page->call('generateDocumentsAndProceed');

    expect($agreement->refresh()->wizard_data['holder_name'])->toBe('Titular Nuevo');
});

test('agreements with documents keep the holder they were generated with', function (string $status) {
    $agreement = agreementWithNewHolder($this->user, ['status' => $status, 'current_wizard' => 2]);

    openWizard($this->user, $agreement)
        ->assertSet('data.holder_name', 'Cliente Prueba')
        ->assertSet('clientDifferences', [])
        ->assertDontSee('Revisa los datos del titular')
        ->call('applyClientData');

    expect($agreement->refresh()->wizard_data['holder_name'])->toBe('Cliente Prueba')
        ->and($agreement->wizard_data['holder_email'])->toBe('cliente@example.com');
})->with(['documents_generating', 'documents_generated', 'documents_sent', 'completed']);
