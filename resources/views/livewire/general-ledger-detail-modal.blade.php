@if (isset($error))
    <div style="padding:16px;color:#dc2626;">{{ $error }}</div>
@else
    @php
        $normalSide = $account->normal_balance === 'debit' ? 'D' : 'K';
        $oppositeSide = $normalSide === 'D' ? 'K' : 'D';
        $balanceText = fn (float $amount): string => abs($amount) < 0.5
            ? 'Rp 0'
            : 'Rp '.number_format(abs($amount), 0, ',', '.').' '.($amount >= 0 ? $normalSide : $oppositeSide);
        $amountText = fn (float $amount): string => $amount > 0 ? 'Rp '.number_format($amount, 0, ',', '.') : '-';

        $beginning = $ledgerData['beginning_balance'];
        $beginningAmount = $account->normal_balance === 'debit'
            ? $beginning['debit'] - $beginning['credit']
            : $beginning['credit'] - $beginning['debit'];
        $endingAmount = (float) ($ledgerData['ending_balance'] ?? 0);
        $totalDebit = collect($ledgerData['transactions'])->sum('debit');
        $totalCredit = collect($ledgerData['transactions'])->sum('credit');
        $originalStartDate = $this->originalStartDate ?? $this->startDate;
        $canOpenJournal = \App\Filament\Resources\JournalEntries\JournalEntryResource::canViewAny();

        $startDate = $this->startDate ?? \Carbon\Carbon::now()->startOfMonth()->format('Y-m-d');
        $endDate = $this->endDate ?? \Carbon\Carbon::now()->format('Y-m-d');

        $line = 'rgba(128,128,128,.25)';
        $cell = "padding:8px 10px;border-bottom:1px solid {$line};vertical-align:top;";
        $number = $cell.'text-align:right;white-space:nowrap;';
        $head = $cell.'text-align:left;font-size:.75rem;text-transform:uppercase;letter-spacing:.03em;opacity:.7;position:sticky;top:0;background:inherit;';
    @endphp

    <div style="font-size:.875rem;">
        <div style="display:flex;flex-wrap:wrap;gap:12px 32px;margin-bottom:16px;">
            @foreach ([
                'Periode' => \Carbon\Carbon::parse($startDate)->format('d/m/Y').' - '.\Carbon\Carbon::parse($endDate)->format('d/m/Y'),
                'Saldo awal' => $balanceText($beginningAmount),
                'Total debit' => $amountText($totalDebit),
                'Total kredit' => $amountText($totalCredit),
                'Saldo akhir' => $balanceText($endingAmount),
            ] as $label => $value)
                <div>
                    <div style="font-size:.75rem;opacity:.7;">{{ $label }}</div>
                    <div style="font-weight:600;">{{ $value }}</div>
                </div>
            @endforeach
        </div>

        <div style="max-height:60vh;overflow:auto;border:1px solid {{ $line }};border-radius:8px;">
            <table style="width:100%;border-collapse:collapse;">
                <thead>
                    <tr>
                        <th style="{{ $head }}">Tanggal</th>
                        <th style="{{ $head }}">No. Jurnal</th>
                        <th style="{{ $head }}">Keterangan</th>
                        <th style="{{ $head }}text-align:right;">Debit</th>
                        <th style="{{ $head }}text-align:right;">Kredit</th>
                        <th style="{{ $head }}text-align:right;">Saldo</th>
                    </tr>
                </thead>
                <tbody>
                    <tr style="background:rgba(128,128,128,.08);">
                        <td style="{{ $cell }}white-space:nowrap;">{{ \Carbon\Carbon::parse($startDate)->subDay()->format('d/m/Y') }}</td>
                        <td style="{{ $cell }}" colspan="4">
                            <strong>Saldo awal</strong>
                            @if (abs($beginningAmount) > 0.004)
                                <span style="opacity:.7;">&middot; gabungan seluruh jurnal sebelum tanggal ini</span>
                                <x-filament::link tag="button" size="sm" wire:click="showFromBeginning" style="margin-left:8px;">
                                    Lihat rinciannya
                                </x-filament::link>
                            @elseif ($startDate !== $originalStartDate)
                                <x-filament::link tag="button" size="sm" wire:click="backToSelectedPeriod" style="margin-left:8px;">
                                    Kembali ke periode semula
                                </x-filament::link>
                            @endif
                        </td>
                        <td style="{{ $number }}font-weight:600;">{{ $balanceText($beginningAmount) }}</td>
                    </tr>

                    @forelse ($ledgerData['transactions'] as $transaction)
                        <tr>
                            <td style="{{ $cell }}white-space:nowrap;">{{ \Carbon\Carbon::parse($transaction['date'])->format('d/m/Y') }}</td>
                            <td style="{{ $cell }}white-space:nowrap;">
                                @if ($canOpenJournal && ($transaction['journal_entry_id'] ?? null))
                                    <x-filament::link
                                        :href="\App\Filament\Resources\JournalEntries\JournalEntryResource::getUrl('view', ['record' => $transaction['journal_entry_id']])"
                                        target="_blank"
                                        icon="heroicon-m-arrow-top-right-on-square"
                                        icon-position="after"
                                        size="sm"
                                    >
                                        {{ $transaction['journal_number'] }}
                                    </x-filament::link>
                                @else
                                    {{ $transaction['journal_number'] }}
                                @endif
                            </td>
                            <td style="{{ $cell }}">{{ $transaction['description'] }}</td>
                            <td style="{{ $number }}">{{ $amountText($transaction['debit']) }}</td>
                            <td style="{{ $number }}">{{ $amountText($transaction['credit']) }}</td>
                            <td style="{{ $number }}font-weight:600;">{{ $balanceText((float) $transaction['balance']) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="{{ $cell }}text-align:center;padding:24px;opacity:.7;">Tidak ada transaksi dalam periode ini.</td>
                        </tr>
                    @endforelse

                    <tr style="background:rgba(128,128,128,.08);font-weight:600;">
                        <td style="{{ $cell }}" colspan="3">Total periode &middot; saldo akhir</td>
                        <td style="{{ $number }}">{{ $amountText($totalDebit) }}</td>
                        <td style="{{ $number }}">{{ $amountText($totalCredit) }}</td>
                        <td style="{{ $number }}">{{ $balanceText($endingAmount) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
@endif
