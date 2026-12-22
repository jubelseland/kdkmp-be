@php
    /** @var \App\Filament\Resources\CashFlowReports\Pages\ListCashFlowReports $this */
    $statement = $this->getStatement();
    $line = 'rgba(128,128,128,.25)';
    $fieldLabel = 'display:block;font-size:.75rem;font-weight:500;opacity:.7;margin-bottom:6px;';
    $cell = "padding:8px 10px;border-bottom:1px solid {$line};";
    $number = $cell.'text-align:right;white-space:nowrap;';
    $band = 'background:rgba(128,128,128,.08);font-weight:600;';
    $sections = [
        ['key' => 'operating_activities', 'title' => 'Arus kas dari aktivitas operasi', 'total' => 'Arus kas bersih dari aktivitas operasi'],
        ['key' => 'investing_activities', 'title' => 'Arus kas dari aktivitas investasi', 'total' => 'Arus kas bersih dari aktivitas investasi'],
        ['key' => 'financing_activities', 'title' => 'Arus kas dari aktivitas pendanaan', 'total' => 'Arus kas bersih dari aktivitas pendanaan'],
    ];
    $date = fn (string $value): string => \Carbon\Carbon::parse($value)->locale('id')->translatedFormat('j F Y');
@endphp

<div style="display:flex;flex-direction:column;gap:16px;">
    <x-filament::section>
        <div style="display:flex;flex-wrap:wrap;align-items:flex-end;gap:16px 24px;">
            <div style="flex:0 1 200px;min-width:170px;">
                <label for="cf-start" style="{{ $fieldLabel }}">Tanggal mulai</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="cf-start" type="date" wire:model.live="filterStartDate" />
                </x-filament::input.wrapper>
            </div>
            <div style="flex:0 1 200px;min-width:170px;">
                <label for="cf-end" style="{{ $fieldLabel }}">Tanggal akhir</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="cf-end" type="date" wire:model.live="filterEndDate" />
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

    @if ($statement === null)
        <x-filament::section>
            <div style="text-align:center;padding:32px 16px;">
                <h3 style="font-size:1.125rem;font-weight:600;margin-bottom:6px;">Laporan arus kas belum bisa dibuat</h3>
                <p style="opacity:.7;">Koperasi belum punya akun kas atau bank aktif. Tandai akun kas/bank dengan kategori arus kas "Kas / Setara Kas" di Daftar Akun.</p>
            </div>
        </x-filament::section>
    @else
        <x-filament::section>
            <div style="overflow-x:auto;font-size:.875rem;">
                <table style="width:100%;border-collapse:collapse;min-width:520px;">
                    <thead>
                        <tr>
                            <th style="{{ $cell }}text-align:left;font-size:.7rem;text-transform:uppercase;letter-spacing:.03em;opacity:.75;">Keterangan</th>
                            <th style="{{ $cell }}text-align:right;font-size:.7rem;text-transform:uppercase;letter-spacing:.03em;opacity:.75;">Jumlah (Rp)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sections as $section)
                            @php $activity = $statement[$section['key']]; @endphp
                            <tr><td colspan="2" style="{{ $cell }}font-weight:600;padding-top:14px;">{{ $section['title'] }}</td></tr>
                            @forelse ($activity['items'] as $item)
                                <tr>
                                    <td style="{{ $cell }}padding-left:24px;">
                                        @if (filled($item['account_code'] ?? null))
                                            <x-filament::link tag="button" wire:click="mountAction('ledger', { code: '{{ $item['account_code'] }}' })">{{ $item['account_code'] }}</x-filament::link>
                                        @endif
                                        {{ $item['account_name'] }}
                                    </td>
                                    <td style="{{ $number }}">{{ $this->formatAmount((float) $item['net_amount']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="2" style="{{ $cell }}padding-left:24px;opacity:.6;">Tidak ada transaksi pada periode ini</td></tr>
                            @endforelse
                            <tr style="{{ $band }}">
                                <td style="{{ $cell }}">{{ $section['total'] }}</td>
                                <td style="{{ $number }}">{{ $this->formatAmount((float) $activity['total']) }}</td>
                            </tr>
                        @endforeach

                        <tr><td colspan="2" style="padding:6px;"></td></tr>
                        <tr style="{{ $band }}">
                            <td style="{{ $cell }}">Kenaikan (penurunan) kas bersih</td>
                            <td style="{{ $number }}">{{ $this->formatAmount((float) $statement['net_cash_flow']) }}</td>
                        </tr>
                        <tr>
                            <td style="{{ $cell }}">Saldo kas dan setara kas, {{ $date(\Carbon\Carbon::parse($statement['period_start'])->subDay()->format('Y-m-d')) }}</td>
                            <td style="{{ $number }}">{{ $this->formatAmount((float) $statement['beginning_cash_balance']) }}</td>
                        </tr>
                        @if (abs((float) $statement['opening_balance_cash']) >= 0.5)
                            <tr>
                                <td style="{{ $cell }}">Saldo kas dari saldo awal migrasi <span style="opacity:.6;font-size:.75rem;">(bawaan pembukuan lama, bukan arus kas kegiatan)</span></td>
                                <td style="{{ $number }}">{{ $this->formatAmount((float) $statement['opening_balance_cash']) }}</td>
                            </tr>
                        @endif
                        <tr style="{{ $band }}">
                            <td style="{{ $cell }}">Saldo kas dan setara kas, {{ $date($statement['period_end']) }}</td>
                            <td style="{{ $number }}">{{ $this->formatAmount((float) $statement['ending_cash_balance']) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p style="margin-top:12px;font-size:.8125rem;">
                @if ($statement['is_balanced'])
                    <x-filament::badge color="success" icon="heroicon-o-check-circle" style="display:inline-flex;">Sesuai saldo kas dan bank di Laporan Posisi Keuangan</x-filament::badge>
                @else
                    <x-filament::badge color="danger" icon="heroicon-o-exclamation-triangle" style="display:inline-flex;">Tidak sesuai saldo kas dan bank di Laporan Posisi Keuangan ({{ $this->formatAmount((float) $statement['ending_cash_from_balance_sheet']) }})</x-filament::badge>
                @endif
            </p>
            <p style="margin-top:8px;font-size:.75rem;opacity:.7;">Angka dalam kurung adalah kas keluar. Aktivitas ditentukan dari akun lawan kas di tiap jurnal; jurnal berstatus draf tidak dihitung.</p>
        </x-filament::section>
    @endif

</div>
