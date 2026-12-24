<?php

use App\Filament\Pages\CreateAgreementWizard;
use App\Filament\Pages\ManageDocuments;
use App\Livewire\AgreementRecalculationModal;
use App\Mail\DocumentsReadyMail;
use App\Models\Agreement;
use App\Models\QuoteAuthorization;
use App\Notifications\ValidationApprovedNotification;
use App\Services\PdfGenerationService;
use App\Services\ValidationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    fakeHubspot();
    allowMysqlOnlyStatuses();
    Mail::fake();
    Notification::fake();
});

test('wizard opens an existing agreement and saves each step', function () {
    $user = staff('ejecutivo');
    $agreement = agreementFor($user);

    $page = Livewire::actingAs($user)
        ->test(CreateAgreementWizard::class, ['agreement' => $agreement->id])
        ->assertOk()
        ->assertSet('data.holder_name', 'Cliente Prueba')
        ->set('data.holder_occupation', 'Ocupación Editada');

    foreach ([1, 2, 3, 4] as $step) {
        $page->call('saveStepData', $step)->assertHasNoErrors();
    }

    expect($agreement->refresh()->wizard_data['holder_occupation'])->toBe('Ocupación Editada')
        ->and($agreement->wizard_data['holder_name'])->toBe('Cliente Prueba');
});

test('wizard recalculates when the agreement value changes', function () {
    $user = staff('ejecutivo');
    $agreement = agreementFor($user);

    $page = Livewire::actingAs($user)
        ->test(CreateAgreementWizard::class, ['agreement' => $agreement->id])
        ->set('data.valor_convenio', '2000000');

    $number = fn (string $key) => (float) str_replace(',', '', $page->get("data.{$key}"));

    expect($number('precio_promocion'))->toBe(2160000.0)
        ->and($number('comision_total_pagar'))->toBe(150800.0);
});

test('validation can be requested and approved by the coordinator from the wizard', function () {
    $executive = staff('ejecutivo');
    $agreement = agreementFor($executive);
    app(ValidationService::class)->requestValidation($agreement, $executive);

    Livewire::actingAs(staff('coordinador_fi'))
        ->test(CreateAgreementWizard::class, ['agreement' => $agreement->id])
        ->call('approveAgreementAction')
        ->assertHasNoErrors();

    $agreement->refresh();

    expect($agreement->validation_status)->toBe('approved')
        ->and($agreement->canGenerateDocuments())->toBeTrue()
        ->and($agreement->recalculations()->count())->toBe(1);
});

test('ejecutivo cannot approve from the wizard', function () {
    $executive = staff('ejecutivo');
    $agreement = agreementFor($executive);
    app(ValidationService::class)->requestValidation($agreement, $executive);

    Livewire::actingAs($executive)
        ->test(CreateAgreementWizard::class, ['agreement' => $agreement->id])
        ->call('approveAgreementAction');

    expect($agreement->refresh()->validation_status)->toBe('pending');
});

test('finishing the wizard syncs with hubspot and generates the five documents', function () {
    $user = staff('gerencia');
    $agreement = agreementFor($user, ['validation_status' => 'approved', 'can_generate_documents' => true]);

    Livewire::actingAs($user)
        ->test(CreateAgreementWizard::class, ['agreement' => $agreement->id])
        ->set('data.confirm_data_correct', true)
        ->call('generateDocumentsAndProceed')
        ->assertHasNoErrors();

    $documents = $agreement->refresh()->generatedDocuments;

    expect($documents)->toHaveCount(5);
    $documents->each(function ($document) {
        Storage::disk('s3')->assertExists($document->file_path);
        expect(substr(Storage::disk('s3')->get($document->file_path), 0, 4))->toBe('%PDF');
    });
    Http::assertSent(fn ($request) => $request->method() === 'PATCH');
});

test('documents page opens, sends the documents and accepts a client upload', function () {
    $user = staff('ejecutivo');
    $agreement = agreementFor($user, ['status' => 'documents_generated', 'current_wizard' => 2]);
    app(PdfGenerationService::class)->generateAllDocuments($agreement);

    $this->actingAs($user)->get("/admin/manage-documents/{$agreement->id}")->assertOk();

    Livewire::actingAs($user)
        ->test(ManageDocuments::class, ['agreement' => $agreement])
        ->call('sendDocumentsToClient')
        ->assertHasNoErrors();

    Mail::assertSent(DocumentsReadyMail::class, fn ($mail) => $mail->hasTo('cliente@example.com'));
    expect($agreement->refresh()->documents_sent_at)->not->toBeNull();

    Livewire::actingAs($user)
        ->test(ManageDocuments::class, ['agreement' => $agreement])
        ->assertSet('currentStep', 2)
        ->set('holder_ine', [UploadedFile::fake()->create('ine.pdf', 50, 'application/pdf')])
        ->assertHasNoErrors();

    expect($agreement->clientDocuments()->count())->toBe(1);
});

test('gerencia recalculates directly', function () {
    $user = staff('gerencia');
    $agreement = agreementFor($user);

    Livewire::actingAs($user)
        ->test(AgreementRecalculationModal::class, ['agreementId' => $agreement->id])
        ->set('valor_convenio', '1,500,000')
        ->set('motivo', 'Ajuste solicitado por el cliente')
        ->call('save')
        ->assertHasNoErrors();

    expect((float) $agreement->refresh()->agreement_value)->toBe(1500000.0)
        ->and((float) $agreement->proposal_value)->toBe(1620000.0);
});

test('a commission change by an ejecutivo needs approval before it applies', function () {
    $user = staff('ejecutivo');
    $agreement = agreementFor($user);

    Livewire::actingAs($user)
        ->test(AgreementRecalculationModal::class, ['agreementId' => $agreement->id])
        ->set('porcentaje_comision_sin_iva', 5)
        ->set('motivo', 'Descuento de comisión solicitado')
        ->call('save')
        ->assertHasNoErrors();

    $authorization = QuoteAuthorization::sole();
    expect($authorization->status)->toBe('pending')
        ->and((float) $agreement->refresh()->wizard_data['porcentaje_comision_sin_iva'])->toBe(6.5);

    $authorization->approve(staff('gerencia')->id);

    expect((float) Agreement::find($agreement->id)->wizard_data['porcentaje_comision_sin_iva'])->toBe(5.0);
});

test('review screens open with real records', function () {
    $executive = staff('ejecutivo');
    $agreement = agreementFor($executive);
    $validation = app(ValidationService::class)->requestValidation($agreement, $executive);
    $authorization = $validation->requestAuthorization($executive->id, 900000, 5, 'Motivo de prueba');
    $validation->update(['status' => 'pending']);

    $this->actingAs(staff('coordinador_fi'));
    $this->get("/admin/quote-validations/{$validation->id}")->assertOk();
    $this->get("/admin/quote-validations/{$validation->id}/edit")->assertOk();
    $this->get("/admin/quote-authorizations/{$authorization->id}")->assertOk();
    $this->get("/admin/agreements/{$agreement->id}/edit")->assertOk();
});

test('the approval notice reaches the ejecutivo with its link', function () {
    $executive = staff('ejecutivo');
    $agreement = agreementFor($executive);
    $validation = app(ValidationService::class)->requestValidation($agreement, $executive);
    $validation->approve(staff('coordinador_fi')->id);

    $message = (new ValidationApprovedNotification($validation->id))->toDatabase($executive);

    expect($message['title'])->toBe('Validación Aprobada')
        ->and($message['actions'])->toHaveCount(1);
});
