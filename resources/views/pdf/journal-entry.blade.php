<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jurnal - {{ $journal->journal_number }}</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            font-size: 10pt;
            color: #1a1a1a;
            background: #fff;
        }

        .page {
            padding: 30px 36px;
        }

        /* ── Header / Letterhead ── */
        .header {
            border-bottom: 2px solid #cc0000;
            margin-bottom: 16px;
            display: table;
            width: 100%;
        }

        .header-left {
            display: table-cell;
            vertical-align: middle;
            padding: 14px 16px 12px 0;
            width: auto;
        }

        .header-right {
            display: table-cell;
            vertical-align: middle;
            text-align: center;
            width: 110px;
            padding: 8px 10px;
        }

        .header-right img {
            max-width: 88px;
            max-height: 80px;
        }

        .cooperative-name {
            font-size: 14pt;
            font-weight: bold;
            color: #cc0000;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .cooperative-address {
            font-size: 8.5pt;
            color: #555;
            margin-top: 3px;
        }

        /* ── Meta info grid ── */
        /* ── Info rows (meta jurnal & posting) ── */
        .info-block {
            margin-bottom: 18px;
        }

        .info-table {
            width: 100%;
            border-collapse: collapse;
        }

        .info-table > tbody > tr > td {
            width: 50%;
            vertical-align: middle;
            padding: 5px 12px 5px 0;
        }

        .info-line {
            width: 100%;
            border-collapse: collapse;
        }

        .info-line td {
            vertical-align: middle;
            padding: 0;
            font-size: 9.5pt;
            line-height: 1.5;
        }

        .info-line .info-label {
            color: #666;
            white-space: nowrap;
            width: 118px;
            min-width: 118px;
            max-width: 118px;
            padding-right: 0;
        }

        .info-line .info-colon {
            color: #666;
            width: 12px;
            min-width: 12px;
            max-width: 12px;
            text-align: center;
            padding: 0 8px 0 0;
        }

        .info-line .info-value {
            font-weight: bold;
            color: #1a1a1a;
        }

        .info-value-status-draft    { color: #374151; }
        .info-value-status-posted   { color: #065f46; }
        .info-value-status-reversed { color: #991b1b; }
        .info-value-type-general    { color: #1e40af; }
        .info-value-type-auto       { color: #075985; }
        .info-value-type-adjusting  { color: #92400e; }
        .info-value-type-closing    { color: #991b1b; }
        .info-value-type-opening    { color: #075985; }

        /* ── Entries table ── */
        .entries-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }

        .entries-table thead th,
        .entries-table tfoot .totals-row td {
            background: #cc0000;
            color: #fff;
            padding: 10px 10px;
            font-size: 10pt;
            font-weight: bold;
            letter-spacing: 0.3px;
            border: none;
        }

        .entries-table thead th {
            text-align: left;
        }

        .entries-table thead th.text-center {
            text-align: center;
        }

        .entries-table thead th.col-account-code,
        .entries-table tbody td.col-account-code {
            white-space: nowrap;
        }

        .entries-table thead th.text-right,
        .entries-table tfoot .totals-row td.text-right {
            text-align: right;
        }

        .entries-table tfoot .totals-row td.totals-label {
            text-align: right;
        }

        .entries-table tbody tr:nth-child(even) {
            background: #f8fafc;
        }

        .entries-table tbody td {
            padding: 6px 9px;
            font-size: 9pt;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: top;
        }

        .entries-table tbody td.text-right {
            text-align: right;
        }

        .entries-table tbody td.text-center {
            text-align: center;
        }

        .account-code {
            font-family: 'Courier New', monospace;
            color: #cc0000;
            font-weight: 600;
        }

        /* ── Totals row (gaya diseragamkan dengan thead di atas) ── */
        .totals-row td {
            background: #cc0000 !important;
        }

        /* ── Balance indicator ── */
        .balance-info {
            margin-top: 8px;
            text-align: right;
            font-size: 9pt;
        }

        .balanced     { color: #065f46; font-weight: bold; }
        .not-balanced { color: #991b1b; font-weight: bold; }

        /* ── Notes / Description ── */
        .description-block {
            margin-bottom: 16px;
            padding: 10px 12px;
            background: #f8fafc;
            border-left: 3px solid #cc0000;
            border-radius: 2px;
        }

        .description-block .block-label {
            font-size: 8pt;
            color: #888;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }

        .description-block p {
            font-size: 9.5pt;
            color: #1a1a1a;
        }

        /* ── Posting info ── */
        .posting-info {
            margin-top: 20px;
            border-top: 1px solid #e5e7eb;
            padding-top: 12px;
        }

        /* ── Footer ── */
        .footer {
            margin-top: 30px;
            border-top: 1px solid #e5e7eb;
            padding-top: 8px;
            display: flex;
            justify-content: space-between;
            font-size: 8pt;
            color: #aaa;
        }

        /* ── Signature area ── */
        .signature-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 36px;
            table-layout: fixed;
        }

        .signature-table td {
            border: 1px solid #333;
            text-align: center;
            vertical-align: middle;
            width: 25%;
        }

        .signature-table .sig-header {
            font-size: 9.5pt;
            color: #333;
            padding: 8px 6px;
            height: 32px;
        }

        .signature-table .sig-space {
            height: 80px;
            padding: 0;
        }
    </style>
</head>
<body>
<div class="page">

    {{-- ── Letterhead ── --}}
    <div class="header">
        <div class="header-left">
            <div class="cooperative-name">{{ $journal->cooperative->name ?? '-' }}</div>
            @if($journal->cooperative?->address)
                <div class="cooperative-address">{{ $journal->cooperative->address }}</div>
            @endif
            @if($journal->cooperative?->phone || $journal->cooperative?->email)
                <div class="cooperative-address">
                    {{ implode(' | ', array_filter([$journal->cooperative->phone ?? null, $journal->cooperative->email ?? null])) }}
                </div>
            @endif
        </div>
        <div class="header-right">
            @if($logoDataUri)
                <img src="{{ $logoDataUri }}" alt="Logo Koperasi">
            @endif
        </div>
    </div>

    {{-- ── Meta info ── --}}
    @php
        $typeLabel = match ($journal->journal_type) {
            'general'         => 'Jurnal Umum',
            'auto'            => 'Jurnal Otomatis',
            'adjusting'       => 'Jurnal Penyesuaian',
            'closing'         => 'Jurnal Penutup',
            'opening_balance' => 'Saldo Awal',
            default           => $journal->journal_type,
        };
        $typeClass = match ($journal->journal_type) {
            'general'         => 'info-value-type-general',
            'auto'            => 'info-value-type-auto',
            'adjusting'       => 'info-value-type-adjusting',
            'closing'         => 'info-value-type-closing',
            'opening_balance' => 'info-value-type-opening',
            default           => 'info-value-type-general',
        };
        $statusLabel = match ($journal->display_status) {
            'draft'    => 'Draft',
            'posted'   => 'Posted',
            'reversed' => 'Reversed',
            default    => $journal->display_status,
        };
        $statusClass = match ($journal->display_status) {
            'draft'    => 'info-value-status-draft',
            'posted'   => 'info-value-status-posted',
            'reversed' => 'info-value-status-reversed',
            default    => 'info-value-status-draft',
        };
    @endphp
    <div class="info-block">
        <table class="info-table">
            <tr>
                <td>
                    <table class="info-line">
                        <tr>
                            <td class="info-label">Tanggal Jurnal</td>
                            <td class="info-colon">:</td>
                            <td class="info-value">{{ $journal->journal_date->translatedFormat('d F Y') }}</td>
                        </tr>
                    </table>
                </td>
                <td>
                    <table class="info-line">
                        <tr>
                            <td class="info-label">Tipe Jurnal</td>
                            <td class="info-colon">:</td>
                            <td class="info-value {{ $typeClass }}">{{ $typeLabel }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
            <tr>
                <td>
                    <table class="info-line">
                        <tr>
                            <td class="info-label">Status</td>
                            <td class="info-colon">:</td>
                            <td class="info-value {{ $statusClass }}">{{ $statusLabel }}</td>
                        </tr>
                    </table>
                </td>
                <td>
                    <table class="info-line">
                        <tr>
                            <td class="info-label">Nomor Jurnal</td>
                            <td class="info-colon">:</td>
                            <td class="info-value">{{ $journal->journal_number }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    {{-- ── Description ── --}}
    @if($journal->description)
    <div class="description-block">
        <div class="block-label">Keterangan</div>
        <p>{{ $journal->description }}</p>
    </div>
    @endif

    @if($journal->notes)
    <div class="description-block" style="border-left-color: #6b7280; margin-top: -8px; margin-bottom: 16px;">
        <div class="block-label">Catatan</div>
        <p>{{ $journal->notes }}</p>
    </div>
    @endif

    {{-- ── Entries table ── --}}
    <table class="entries-table">
        <thead>
            <tr>
                <th class="text-center" style="width:30px">#</th>
                <th class="col-account-code" style="width:115px">KODE AKUN</th>
                <th>NAMA AKUN</th>
                <th>DESKRIPSI</th>
                <th class="text-right" style="width:115px">DEBIT (RP)</th>
                <th class="text-right" style="width:115px">KREDIT (RP)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($journal->details as $i => $detail)
            <tr>
                <td class="text-center">{{ $i + 1 }}</td>
                <td class="col-account-code"><span class="account-code">{{ $detail->chartOfAccount?->code ?? '-' }}</span></td>
                <td>{{ $detail->chartOfAccount?->name ?? '-' }}</td>
                <td style="color:#555">{{ $detail->description ?: '-' }}</td>
                <td class="text-right">
                    @if($detail->debit_amount > 0)
                        {{ number_format($detail->debit_amount, 0, ',', '.') }}
                    @else
                        -
                    @endif
                </td>
                <td class="text-right">
                    @if($detail->credit_amount > 0)
                        {{ number_format($detail->credit_amount, 0, ',', '.') }}
                    @else
                        -
                    @endif
                </td>
            </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="totals-row">
                <td colspan="4" class="totals-label">TOTAL</td>
                <td class="text-right">{{ number_format($journal->total_debit, 0, ',', '.') }}</td>
                <td class="text-right">{{ number_format($journal->total_credit, 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="balance-info">
        @if($journal->isBalanced())
            <span class="balanced">&#10003; Jurnal seimbang</span>
        @else
            <span class="not-balanced">&#9888; Jurnal tidak seimbang (selisih Rp {{ number_format(abs($journal->total_debit - $journal->total_credit), 0, ',', '.') }})</span>
        @endif
    </div>

    {{-- ── Posting info (only if posted/reversed) ── --}}
    @if($journal->status !== 'draft')
    <div class="posting-info">
        <table class="info-table">
            @if($journal->posted_at)
            <tr>
                <td>
                    <table class="info-line">
                        <tr>
                            <td class="info-label">Di-posting oleh</td>
                            <td class="info-colon">:</td>
                            <td class="info-value">{{ $journal->postedByUser?->name ?? '-' }}</td>
                        </tr>
                    </table>
                </td>
                <td>
                    <table class="info-line">
                        <tr>
                            <td class="info-label">Tanggal Posting</td>
                            <td class="info-colon">:</td>
                            <td class="info-value">{{ $journal->posted_at->format('d/m/Y H:i') }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
            @endif
            @if($journal->reversed_at)
            <tr>
                <td>
                    <table class="info-line">
                        <tr>
                            <td class="info-label">Di-balik oleh</td>
                            <td class="info-colon">:</td>
                            <td class="info-value">{{ $journal->reversedByUser?->name ?? '-' }}</td>
                        </tr>
                    </table>
                </td>
                <td>
                    <table class="info-line">
                        <tr>
                            <td class="info-label">Tanggal Balik</td>
                            <td class="info-colon">:</td>
                            <td class="info-value">{{ $journal->reversed_at->format('d/m/Y H:i') }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
            @endif
        </table>
    </div>
    @endif

    {{-- ── Tanda tangan ── --}}
    <table class="signature-table">
        <tr>
            <td class="sig-header">Dibuat oleh,</td>
            <td class="sig-header">Diperiksa oleh,</td>
            <td class="sig-header">Disetujui oleh,</td>
            <td class="sig-header">Diterima oleh,</td>
        </tr>
        <tr>
            <td class="sig-space">&nbsp;</td>
            <td class="sig-space">&nbsp;</td>
            <td class="sig-space">&nbsp;</td>
            <td class="sig-space">&nbsp;</td>
        </tr>
    </table>

    {{-- ── Footer ── --}}
    <div class="footer">
        <span>Dicetak pada: {{ now()->format('d/m/Y H:i') }}</span>
        <span>{{ $journal->cooperative->name ?? '' }} &mdash; Dokumen ini dicetak oleh sistem</span>
    </div>

</div>
</body>
</html>
