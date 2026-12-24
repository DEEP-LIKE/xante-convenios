<?php

namespace App\Services;

use App\Models\Agreement;
use App\Models\Client;
use Illuminate\Support\Carbon;

/**
 * Mantiene los datos del titular de un convenio al día con la ficha del cliente.
 *
 * El convenio guarda su propia copia en wizard_data y la sincronización con HubSpot
 * solo actualiza la ficha. El nombre está bloqueado en el formulario, así que siempre
 * se toma de la ficha; el resto puede haberse corregido en el convenio, por lo que
 * solo se señalan las diferencias y decide el usuario.
 *
 * Con documentos ya generados no se cambia nada.
 */
class AgreementHolderSync
{
    private const DOCUMENT_STATUSES = [
        'documents_generating', 'documents_generated', 'documents_sent', 'awaiting_client_docs',
        'documents_complete', 'convenio_firmado', 'completed', 'completado',
    ];

    private const CIVIL_STATUSES = ['soltero', 'casado', 'divorciado', 'viudo', 'union_libre'];

    /** Campo del convenio => [campo de la ficha, etiqueta] */
    private const FIELDS = [
        'holder_email' => ['email', 'Correo electrónico'],
        'holder_phone' => ['phone', 'Núm. Celular'],
        'holder_office_phone' => ['office_phone', 'Tel. oficina'],
        'holder_additional_contact_phone' => ['additional_contact_phone', 'Tel. Contacto Adic.'],
        'holder_birthdate' => ['birthdate', 'Fecha de Nacimiento'],
        'holder_curp' => ['curp', 'CURP'],
        'holder_rfc' => ['rfc', 'RFC'],
        'holder_civil_status' => ['civil_status', 'Estado civil'],
        'holder_occupation' => ['occupation', 'Ocupación'],
        'current_address' => ['current_address', 'Calle y Domicilio'],
        'neighborhood' => ['neighborhood', 'Colonia'],
        'postal_code' => ['postal_code', 'C.P.'],
        'municipality' => ['municipality', 'Municipio - Alcaldía'],
        'state' => ['state', 'Estado'],
    ];

    public function isLocked(?Agreement $agreement): bool
    {
        return $agreement !== null && (
            in_array($agreement->status, self::DOCUMENT_STATUSES, true)
            || $agreement->documents_generated_at !== null
            || $agreement->generatedDocuments()->exists()
        );
    }

    /**
     * Devuelve los datos con el nombre actual de la ficha del cliente.
     */
    public function withCurrentName(?Agreement $agreement, array $data): array
    {
        $name = $this->isLocked($agreement) ? null : $this->client($agreement, $data)?->name;

        if (filled($name)) {
            $data['holder_name'] = $name;
        }

        return $data;
    }

    /**
     * Nombre anterior del titular, si el de la ficha es otro.
     */
    public function previousName(?Agreement $agreement, array $data): ?string
    {
        $previous = $data['holder_name'] ?? null;
        $current = $this->isLocked($agreement) ? null : $this->client($agreement, $data)?->name;

        return filled($previous) && filled($current) && $this->text($previous) !== $this->text($current)
            ? $previous
            : null;
    }

    /**
     * Campos con un valor en el convenio y otro distinto en la ficha.
     *
     * @return array<string, array{label: string, agreement: string, client: string}>
     */
    public function differences(?Agreement $agreement, array $data): array
    {
        $client = $this->isLocked($agreement) ? null : $this->client($agreement, $data);
        $differences = [];

        foreach ($client ? self::FIELDS : [] as $field => [$column, $label]) {
            $current = $data[$field] ?? null;
            $new = $this->clientValue($client, $field);

            if (blank($current) || blank($new) || $this->comparable($field, $current) === $this->comparable($field, $new)) {
                continue;
            }

            $differences[$field] = [
                'label' => $label,
                'agreement' => $this->display($field, $current),
                'client' => $this->display($field, $new),
            ];
        }

        return $differences;
    }

    /**
     * Valores actuales de la ficha para los campos indicados, sin incluir los vacíos.
     */
    public function clientValues(?Agreement $agreement, array $data, array $fields): array
    {
        $client = $this->isLocked($agreement) ? null : $this->client($agreement, $data);

        if (! $client) {
            return [];
        }

        return collect($fields)
            ->filter(fn ($field) => isset(self::FIELDS[$field]))
            ->mapWithKeys(fn ($field) => [$field => $this->clientValue($client, $field)])
            ->filter(fn ($value) => filled($value))
            ->all();
    }

    private function client(?Agreement $agreement, array $data): ?Client
    {
        $clientId = $data['client_id'] ?? $agreement?->client_id;

        return $clientId ? Client::find($clientId) : null;
    }

    private function clientValue(Client $client, string $field): ?string
    {
        $value = $client->{self::FIELDS[$field][0]};

        if ($field === 'holder_civil_status') {
            // HubSpot puede enviar textos que no existen en la lista del formulario
            $value = $this->text((string) $value);

            return in_array($value, self::CIVIL_STATUSES, true) ? $value : null;
        }

        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
    }

    private function comparable(string $field, mixed $value): string
    {
        return match (true) {
            str_ends_with($field, '_phone') => substr(preg_replace('/\D/', '', (string) $value), -10),
            $field === 'holder_birthdate' => $this->date($value)?->format('Y-m-d') ?? (string) $value,
            default => $this->text((string) $value),
        };
    }

    private function display(string $field, mixed $value): string
    {
        return $field === 'holder_birthdate'
            ? $this->date($value)?->format('d/m/Y') ?? (string) $value
            : (string) $value;
    }

    private function date(mixed $value): ?Carbon
    {
        try {
            return Carbon::parse($value);
        } catch (\Exception) {
            return null;
        }
    }

    private function text(string $value): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($value)));
    }
}
