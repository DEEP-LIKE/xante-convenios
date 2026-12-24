<x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="warning" style="margin-bottom: 1.5rem;">
    <x-slot name="heading">Revisa los datos del titular</x-slot>

    @if ($previousHolderName)
        <p>
            El titular cambió de <strong>{{ $previousHolderName }}</strong> a <strong>{{ $data['holder_name'] ?? '' }}</strong>.
            Revisa también CURP, RFC, fecha de nacimiento, estado civil y cónyuge: pueden ser de la persona anterior.
        </p>
    @endif

    @if ($clientDifferences)
        <p style="margin-top: 0.75rem;">Estos datos no coinciden entre el convenio y la ficha del cliente:</p>

        <div style="overflow-x: auto; margin: 0.75rem 0;">
            <table style="width: 100%; text-align: left;">
                <thead>
                    <tr>
                        <th style="padding: 0.375rem 0.75rem 0.375rem 0;">Dato</th>
                        <th style="padding: 0.375rem 0.75rem 0.375rem 0;">En este convenio</th>
                        <th style="padding: 0.375rem 0;">En la ficha del cliente</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($clientDifferences as $field => $difference)
                        <tr wire:key="diferencia-{{ $field }}">
                            <td style="padding: 0.375rem 0.75rem 0.375rem 0;">{{ $difference['label'] }}</td>
                            <td style="padding: 0.375rem 0.75rem 0.375rem 0;">{{ $difference['agreement'] }}</td>
                            <td style="padding: 0.375rem 0;"><strong>{{ $difference['client'] }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <p>Si conservas los del convenio, al avanzar también se guardarán en la ficha y en HubSpot.</p>
    @endif

    <div style="display: flex; flex-wrap: wrap; gap: 0.75rem; margin-top: 1rem;">
        @if ($clientDifferences)
            <x-filament::button wire:click="applyClientData" icon="heroicon-o-arrow-path">
                Usar los datos de la ficha
            </x-filament::button>
        @endif

        <x-filament::button wire:click="dismissHolderNotice" color="gray">
            {{ $clientDifferences ? 'Conservar los del convenio' : 'Entendido' }}
        </x-filament::button>
    </div>
</x-filament::section>
