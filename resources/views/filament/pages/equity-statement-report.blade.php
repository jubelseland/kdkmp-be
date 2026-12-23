@php
    $fieldLabel = 'display:block;font-size:.75rem;font-weight:500;opacity:.7;margin-bottom:6px;';
    $equityData = $this->getEquityStatementData();
    $matrix = $equityData['matrix'] ?? ['rows' => [], 'has_data' => false];
    $line = 'rgba(128,128,128,.25)';
    $cell = "padding:8px 10px;border-bottom:1px solid {$line};";
    $number = $cell.'text-align:right;white-space:nowrap;';
    $head = $cell.'text-align:right;font-size:.7rem;text-transform:uppercase;letter-spacing:.03em;opacity:.75;vertical-align:bottom;';
    $band = 'background:rgba(128,128,128,.08);font-weight:600;';
@endphp

<x-filament-panels::page>
    <x-filament::section>
        <div style="display:flex;flex-wrap:wrap;align-items:flex-end;gap:16px 24px;">
            <div style="flex:0 1 200px;min-width:170px;">
                <label for="start-date" style="{{ $fieldLabel }}">Tanggal mulai</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="start-date" type="date" wire:model.live="startDate" />
                </x-filament::input.wrapper>
            </div>
            <div style="flex:0 1 200px;min-width:170px;">
                <label for="end-date" style="{{ $fieldLabel }}">Tanggal akhir</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="end-date" type="date" wire:model.live="endDate" />
                </x-filament::input.wrapper>
            </div>
            <div style="margin-left:auto;">
                <span style="{{ $fieldLabel }}text-align:right;">Pilih cepat</span>
                <div style="display:flex;flex-wrap:wrap;gap:6px;justify-content:flex-end;">
                    @foreach ($this->getQuickPeriods() as $key => $label)
                        <x-filament::button color="gray" size="sm" outlined wire:click="setPeriod('{{ $key }}')">{{ $label }}</x-filament::button>
                    @endforeach
                </div>
            </div>
        </div>
    </x-filament::section>

    @if (! $matrix['has_data'])
        <x-filament::section>
            <div style="text-align:center;padding:32px 16px;">
                <h3 style="font-size:1.125rem;font-weight:600;margin-bottom:6px;">Belum ada saldo atau perubahan ekuitas pada periode ini</h3>
                <p style="opacity:.7;">Pilih periode lain, atau pastikan jurnal ekuitas sudah diposting. Jurnal berstatus draf tidak ikut dihitung.</p>
            </div>
        </x-filament::section>
    @else
        <x-filament::section>
            <div style="overflow-x:auto;font-size:.8125rem;">
                <table style="width:100%;border-collapse:collapse;min-width:900px;">
                    <thead>
                        <tr>
                            <th style="{{ $head }}text-align:left;position:sticky;left:0;background:var(--fi-bg, #fff);">Keterangan</th>
                            @foreach (\App\Filament\Pages\EquityStatementReport::COLUMNS as $label)
                                <th style="{{ $head }}">{{ $label }}</th>
                            @endforeach
                            <th style="{{ $head }}">Total Ekuitas</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($matrix['rows'] as $row)
                            @if ($row['type'] === 'section')
                                <tr>
                                    <td colspan="{{ count(\App\Filament\Pages\EquityStatementReport::COLUMNS) + 2 }}" style="{{ $cell }}font-weight:600;padding-top:14px;">{{ $row['label'] }}</td>
                                </tr>
                            @else
                                @php $isBand = in_array($row['type'], ['beginning', 'ending'], true); @endphp
                                <tr style="{{ $isBand ? $band : '' }}">
                                    <td style="{{ $cell }}{{ $isBand ? '' : 'padding-left:24px;' }}">{{ $row['label'] }}</td>
                                    @foreach (array_keys(\App\Filament\Pages\EquityStatementReport::COLUMNS) as $column)
                                        <td style="{{ $number }}">{{ $this->formatAmount($row['cells'][$column]) }}</td>
                                    @endforeach
                                    <td style="{{ $number }}font-weight:600;">{{ $this->formatAmount($row['total']) }}</td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p style="margin-top:10px;font-size:.75rem;opacity:.7;">Angka dalam kurung adalah pengurangan. Saldo akhir sama dengan total ekuitas di Laporan Posisi Keuangan pada tanggal akhir periode.</p>
        </x-filament::section>
    @endif
</x-filament-panels::page>
