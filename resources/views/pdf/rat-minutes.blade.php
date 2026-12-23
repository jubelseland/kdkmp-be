@php
  $rupiah = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
  $date = fn ($value) => $value?->locale('id')->translatedFormat('l, d F Y');
  $outcome = $meeting->ratification_outcome ?? [];
  $shuStatus = $outcome['shu']['status'] ?? null;
  $present = $meeting->attendees->where('status', 'present');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Berita Acara {{ $meeting->title }}</title>
  <style>
    @page { margin: 50px 62px 56px 62px; }
    h1, h2, h3, p, ul, table { margin: 0; padding: 0; }
    * { box-sizing: border-box; }
    body { font-family: Helvetica, Arial, sans-serif; font-size: 11pt; color: #000; line-height: 1.5; }
    p { text-align: justify; }
    table.letterhead { width: 100%; border-collapse: collapse; border-bottom: 1.5px solid #000; margin-bottom: 18px; }
    table.letterhead td { vertical-align: middle; padding: 0 0 8px 0; }
    table.letterhead td.logo { width: 125px; padding-right: 12px; }
    table.letterhead td.logo img { width: 115px; height: 115px; }
    table.letterhead td.identity { text-align: center; }
    .identity .name { font-size: 14.5pt; font-weight: bold; text-transform: uppercase; line-height: 1.35; }
    .identity .legal { font-size: 11.5pt; font-weight: bold; margin-top: 6px; }
    .identity .contact { font-size: 10pt; line-height: 1.5; }
    h2 { text-align: center; font-size: 12.5pt; margin: 4px 0 2px; text-transform: uppercase; }
    .subtitle { text-align: center; margin-bottom: 14px; }
    h3 { font-size: 11pt; margin: 16px 0 6px; }
    table.grid { width: 100%; border-collapse: collapse; }
    table.grid th, table.grid td { border: 1px solid #333; padding: 4px 7px; text-align: left; vertical-align: top; font-size: 10pt; }
    table.grid th { background: #efefef; }
    .right { text-align: right; }
    .approved { font-weight: bold; }
    .rejected { font-weight: bold; }
    .muted { color: #444; }
    .signatures { display: table; width: 100%; margin-top: 36px; page-break-inside: avoid; }
    .signature { display: table-cell; width: 50%; text-align: center; }
    .signature .space { height: 70px; }
    .page-break { page-break-before: always; }
  </style>
</head>
<body>
<div class="page">
  @php
    $village = $cooperative->village;
    $addressLine = collect([
      $cooperative->address,
      ($cooperative->rt || $cooperative->rw) ? trim("RT {$cooperative->rt}/RW {$cooperative->rw}") : null,
      $village?->name,
      $village?->district?->name ? "Kec. {$village->district->name}" : null,
    ])->filter()->implode(', ');
    $contactLine = collect([
      $cooperative->phone ? "Telp: {$cooperative->phone}" : null,
      $cooperative->email ? "Email: {$cooperative->email}" : null,
    ])->filter()->implode(' | ');
  @endphp
  <table class="letterhead">
    <tr>
      <td class="logo">@if ($logoDataUri)<img src="{{ $logoDataUri }}" alt="">@endif</td>
      <td class="identity">
        <div class="name">{{ $cooperative->name }}</div>
        @if ($cooperative->legal_number)<div class="legal">Badan Hukum: {{ $cooperative->legal_number }}</div>@endif
        @if ($addressLine)<div class="contact">Alamat: {{ $addressLine }}</div>@endif
        @if ($contactLine)<div class="contact">{{ $contactLine }}</div>@endif
      </td>
    </tr>
  </table>

  <h2>Berita Acara {{ $meeting->meeting_type->getLabel() }}</h2>
  <p class="subtitle">{{ $meeting->title }} @if ($meeting->isAnnual()) &middot; Tahun Buku {{ $meeting->fiscal_year }} @endif</p>

  <p>
    Pada {{ $date($meeting->meeting_date) }}, bertempat di {{ $meeting->location ?: ($meeting->online_url ? 'rapat daring' : '-') }}
    ({{ $meeting->mode->getLabel() }}), telah dilaksanakan {{ $meeting->title }} yang dipimpin oleh
    <strong>{{ $meeting->chairperson_name }}</strong> dan dicatat oleh <strong>{{ $meeting->secretary_name }}</strong>.
  </p>

  <h3>Kehadiran dan Kuorum</h3>
  <p>
    Anggota yang berhak hadir: <strong>{{ $quorum['eligible'] }}</strong>. Anggota yang hadir: <strong>{{ $quorum['present'] }}</strong>
    (tatap muka {{ $quorum['in_person'] }}, daring {{ $quorum['online'] }}).
    @if ($quorum['percentage'] !== null)
      Kuorum yang dipersyaratkan lebih dari {{ rtrim(rtrim(number_format($quorum['percentage'], 2, ',', '.'), '0'), ',') }}% anggota berhak; rapat dinyatakan sah.
    @else
      Rapat lanjutan tidak memerlukan batas kehadiran minimum; rapat dinyatakan sah.
    @endif
  </p>
  @if ($meeting->isAdjourned())
    <p class="muted">
      Rapat ini merupakan rapat lanjutan. Rapat pertama dijadwalkan {{ $date($meeting->first_session_scheduled_at) }} dan ditunda karena kuorum tidak tercapai
      (hadir {{ $meeting->first_session_present_count }} anggota). Alasan: {{ $meeting->adjournment_reason }}
    </p>
  @endif

  <h3>Mata Acara dan Keputusan</h3>
  <table class="grid">
    <thead><tr><th style="width:4%">No</th><th>Mata Acara</th><th style="width:22%">Keputusan</th></tr></thead>
    <tbody>
      @foreach ($meeting->agendaItems as $item)
        <tr>
          <td>{{ $item->order }}</td>
          <td>
            <strong>{{ $item->title }}</strong>
            @if ($item->minutes)<div class="muted">{{ $item->minutes }}</div>@endif
          </td>
          <td>
            @if ($item->requires_decision)
              <span class="{{ $item->isApproved() ? 'approved' : 'rejected' }}">{{ $item->resultLabel() }}</span><br>
              @if ($item->decision_method === \App\Models\RatAgendaItem::METHOD_VOTING)
                Suara: setuju {{ $item->votes_for }}, tidak setuju {{ $item->votes_against }}, abstain {{ $item->votes_abstain }}
                (hadir {{ $item->present_count }})
              @else
                Musyawarah mufakat
              @endif
            @else
              <span class="muted">Tanpa keputusan</span>
            @endif
          </td>
        </tr>
      @endforeach
    </tbody>
  </table>

  @if ($meeting->isAnnual())
    <h3>Tindak Lanjut</h3>
    <ul style="margin-left:18px">
      @switch ($shuStatus)
        @case('distributed')
          <li>Pembagian SHU disetujui dan dijalankan kepada {{ $outcome['shu']['members_paid'] ?? 0 }} penerima. Jurnal pembagian {{ $outcome['shu']['journal_number'] ?? '-' }} dibuat berstatus draft untuk diposting pengurus.</li>
          @break
        @case('already_distributed')
          <li>Pembagian SHU disetujui; SHU periode ini sudah dibagikan sebelumnya.</li>
          @break
        @case('rejected')
          <li>Pembagian SHU tidak disetujui rapat; SHU tidak dibagikan dan akan dibahas pada rapat lanjutan.</li>
          @break
        @case('no_amount')
          <li>Tidak ada SHU yang dapat dibagikan pada tahun buku ini.</li>
          @break
      @endswitch
      @if (($outcome['locked_months'] ?? 0) > 0)
        <li>Laporan keuangan disahkan dan seluruh bulan tahun buku {{ $meeting->fiscal_year }} dikunci.</li>
      @else
        <li>Laporan keuangan tidak disahkan; buku tahun {{ $meeting->fiscal_year }} tidak dikunci.</li>
      @endif
    </ul>
  @endif

  <p style="margin-top:14px">Demikian berita acara ini dibuat untuk dipergunakan sebagaimana mestinya.</p>

  <div class="signatures">
    <div class="signature">
      <p>Pimpinan Rapat</p>
      <div class="space"></div>
      <strong>{{ $meeting->chairperson_name }}</strong>
    </div>
    <div class="signature">
      <p>Notulis</p>
      <div class="space"></div>
      <strong>{{ $meeting->secretary_name }}</strong>
    </div>
  </div>

  <div class="page-break"></div>
  <h3>Lampiran: Daftar Hadir ({{ $present->count() }} anggota)</h3>
  <table class="grid">
    <thead><tr><th style="width:5%">No</th><th style="width:20%">No. Anggota</th><th>Nama</th><th style="width:18%">Cara Hadir</th><th style="width:20%">Waktu</th></tr></thead>
    <tbody>
      @foreach ($present->values() as $index => $attendee)
        <tr>
          <td>{{ $index + 1 }}</td>
          <td>{{ $attendee->member_number }}</td>
          <td>{{ $attendee->member_name }}</td>
          <td>{{ $attendee->attendance_mode?->getLabel() }}</td>
          <td>{{ $attendee->checked_in_at?->format('d/m/Y H:i') }}</td>
        </tr>
      @endforeach
    </tbody>
  </table>
</div>
</body>
</html>
