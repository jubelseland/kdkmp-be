@php
    $fieldLabel = 'display:block;font-size:.75rem;font-weight:500;opacity:.7;margin-bottom:6px;';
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

    <div class="space-y-6">
        @php
            $incomeStatement = $this->getIncomeStatementData();
        @endphp
        @include('filament.resources.income-statement-reports.components.income-statement-view', [
            'incomeStatement' => $incomeStatement,
        ])
    </div>
</x-filament-panels::page>
