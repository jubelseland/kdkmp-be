@php
    $data = $this->getBalanceSheetData();
    $comparisonDate = $this->getComparisonDate();
    $otherData = $comparisonDate ? $this->getBalanceSheetData($comparisonDate) : null;
    $sections = $this->buildSections($data, $otherData);
    $columns = $otherData ? 4 : 2;
    $asOfLabel = \Carbon\Carbon::parse($data['date'])->format('d/m/Y');
    $compareLabel = $comparisonDate ? \Carbon\Carbon::parse($comparisonDate)->format('d/m/Y') : null;
    $cells = function (float $current, ?float $other, string $extra = "") use (&$number) {
        $html = '<td style="'.e($number.$extra).'">'.e($this->formatAmount($current)).'</td>';

        if ($other !== null) {
            $html .= '<td style="'.e($number.$extra).'">'.e($this->formatAmount($other)).'</td>';
            $html .= '<td style="'.e($number.$extra).'">'.e($this->formatDelta($current - $other)).'</td>';
        }

        return new \Illuminate\Support\HtmlString($html);
    };
    $line = 'rgba(128,128,128,.25)';
    $cell = "padding:8px 10px;border-bottom:1px solid {$line};";
    $number = $cell.'text-align:right;white-space:nowrap;';
    $band = 'background:rgba(128,128,128,.08);font-weight:600;';
    $difference = (float) $data['assets']['total_assets'] - (float) $data['total_liabilities_and_equity'];
    $hasAnyRow = collect($sections)->flatMap(fn ($s) => $s['groups'])->contains(fn ($g) => count($g['rows']) > 0);
@endphp

<x-filament-panels::page>
    @php
        $fieldLabel = 'display:block;font-size:.75rem;font-weight:500;opacity:.7;margin-bottom:6px;';
        $checkLabel = 'display:flex;gap:8px;align-items:center;font-size:.875rem;min-height:36px;';
    @endphp

    <x-filament::section>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:20px 32px;align-items:start;">
            <div>
                <label for="report-date" style="{{ $fieldLabel }}">Per tanggal</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="report-date" type="date" wire:model.live="reportDate" />
                </x-filament::input.wrapper>
                <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;">
                    @foreach ($this->getQuickDates() as $label => $date)
                        <x-filament::button color="gray" size="xs" outlined wire:click="setReportDate('{{ $date }}')">{{ $label }}</x-filament::button>
                    @endforeach
                </div>
            </div>

            <div>
                <span style="{{ $fieldLabel }}">Pembanding</span>
                <label style="{{ $checkLabel }}">
                    <x-filament::input.checkbox wire:model.live="compare" />
                    Bandingkan dengan tanggal lain
                </label>
                @if ($compare)
                    <div style="margin-top:8px;">
                        <x-filament::input.wrapper>
                            <x-filament::input type="date" wire:model.live="compareDate" aria-label="Tanggal pembanding" />
                        </x-filament::input.wrapper>
                    </div>
                @endif
            </div>

            <div>
                <span style="{{ $fieldLabel }}">Tampilan</span>
                <label style="{{ $checkLabel }}">
                    <x-filament::input.checkbox wire:model.live="showZero" />
                    Tampilkan akun bersaldo nol
                </label>
            </div>
        </div>
    </x-filament::section>

    <x-filament::section>
        <div style="overflow-x:auto;font-size:.875rem;">
            <table style="width:100%;border-collapse:collapse;">
                <thead>
                    <tr>
                        <th style="{{ $cell }}text-align:left;font-size:.75rem;text-transform:uppercase;letter-spacing:.03em;opacity:.7;">Keterangan</th>
                        <th style="{{ $cell }}text-align:right;font-size:.75rem;text-transform:uppercase;letter-spacing:.03em;opacity:.7;">{{ $compareLabel ? $asOfLabel : 'Jumlah (Rp)' }}</th>
                        @if ($compareLabel)
                            <th style="{{ $cell }}text-align:right;font-size:.75rem;text-transform:uppercase;letter-spacing:.03em;opacity:.7;">{{ $compareLabel }}</th>
                            <th style="{{ $cell }}text-align:right;font-size:.75rem;text-transform:uppercase;letter-spacing:.03em;opacity:.7;">Selisih</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($sections as $section)
                        @php
                            $visibleGroups = collect($section['groups'])->filter(fn ($g) => count($g['rows']) > 0 || $this->showZero || abs($g['total']) >= 0.01 || abs((float) $g['compare_total']) >= 0.01);
                        @endphp
                        <tr style="{{ $band }}">
                            <td style="{{ $cell }}text-transform:uppercase;" colspan="{{ $columns }}">{{ $section['title'] }}</td>
                        </tr>

                        @forelse ($visibleGroups as $group)
                            @if ($group['label'])
                                <tr>
                                    <td style="{{ $cell }}padding-left:20px;font-weight:600;" colspan="{{ $columns }}">{{ $group['label'] }}</td>
                                </tr>
                            @endif

                            @foreach ($group['rows'] as $row)
                                <tr>
                                    <td style="{{ $cell }}padding-left:{{ $group['label'] ? 40 : 24 }}px;">
                                        @if ($row['code'])
                                            <x-filament::link tag="button" type="button" wire:click="mountAction('ledger', { code: '{{ $row['code'] }}' })">{{ $row['code'] }}</x-filament::link>
                                            &ndash; {{ $row['name'] }}
                                        @else
                                            {{ $row['name'] }}
                                        @endif
                                    </td>
                                    {{ $cells($row['amount'], $row['compare']) }}
                                </tr>
                                @if ($row['deduction'])
                                    <tr>
                                        <td style="{{ $cell }}padding-left:{{ $group['label'] ? 60 : 44 }}px;font-size:.8125rem;opacity:.75;font-style:italic;">{{ $row['deduction_label'] }}</td>
                                        <td style="{{ $number }}font-size:.8125rem;opacity:.75;">({{ number_format((float) $row['deduction'], 0, ',', '.') }})</td>
                                        @if ($compareLabel)
                                            <td style="{{ $number }}font-size:.8125rem;opacity:.75;">{{ $row['compare_deduction'] ? '('.number_format($row['compare_deduction'], 0, ',', '.').')' : '-' }}</td>
                                            <td style="{{ $cell }}"></td>
                                        @endif
                                    </tr>
                                @endif
                            @endforeach

                            @if ($group['label'])
                                <tr style="font-weight:600;">
                                    <td style="{{ $cell }}padding-left:20px;">Total {{ $group['label'] }}</td>
                                    {{ $cells($group['total'], $group['compare_total']) }}
                                </tr>
                            @endif
                        @empty
                            <tr>
                                <td style="{{ $cell }}padding-left:20px;opacity:.7;" colspan="{{ $columns }}">Tidak ada saldo pada tanggal ini.</td>
                            </tr>
                        @endforelse

                        <tr style="{{ $band }}">
                            <td style="{{ $cell }}">{{ $section['total_label'] }}</td>
                            {{ $cells($section['total'], $section['compare_total']) }}
                        </tr>
                    @endforeach

                    <tr style="{{ $band }}">
                        <td style="{{ $cell }}">Total Kewajiban dan Ekuitas</td>
                        {{ $cells((float) $data['total_liabilities_and_equity'], $otherData ? (float) $otherData['total_liabilities_and_equity'] : null) }}
                    </tr>
                </tbody>
            </table>
        </div>

        <div style="display:flex;justify-content:flex-end;margin-top:12px;">
            @if ($data['is_balanced'] && ($otherData['is_balanced'] ?? true))
                <x-filament::badge color="success">Seimbang: Aset sama dengan Kewajiban dan Ekuitas</x-filament::badge>
            @elseif ($data['is_balanced'])
                <x-filament::badge color="danger">Tanggal pembanding tidak seimbang</x-filament::badge>
            @else
                <x-filament::badge color="danger">Tidak seimbang, selisih Rp {{ number_format(abs($difference), 0, ',', '.') }}</x-filament::badge>
            @endif
        </div>
    </x-filament::section>

</x-filament-panels::page>
