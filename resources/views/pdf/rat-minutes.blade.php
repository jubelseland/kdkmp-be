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
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 10pt; color: #1a1a1a; line-height: 1.5; }
    .page { padding: 30px 40px; }
    .header { display: table; width: 100%; border-bottom: 2px solid #cc0000; margin-bottom: 16px; padding-bottom: 10px; }
    .header .logo { display: table-cell; width: 80px; vertical-align: middle; }
    .header .logo img { max-width: 70px; max-height: 70px; }
    .header .name { display: table-cell; vertical-align: middle; }
    .header .name h1 { font-size: 13pt; }
    .header .name p { font-size: 9pt; color: #555; }
    h2 { text-align: center; font-size: 12pt; margin: 6px 0 2px; text-transform: uppercase; }
    .subtitle { text-align: center; margin-bottom: 14px; color: #444; }
    h3 { font-size: 10.5pt; margin: 14px 0 6px; border-bottom: 1px solid #ddd; padding-bottom: 2px; }
    table.grid { width: 100%; border-collapse: collapse; }
    table.grid th, table.grid td { border: 1px solid #bbb; padding: 4px 6px; text-align: left; vertical-align: top; font-size: 9pt; }
    table.grid th { background: #f2f2f2; }
    .right { text-align: right; }
    .approved { color: #1a7f37; font-weight: bold; }
    .rejected { color: #b42318; font-weight: bold; }
    .muted { color: #666; }
    .signatures { display: table; width: 100%; margin-top: 36px; page-break-inside: avoid; }
    .signature { display: table-cell; width: 50%; text-align: center; }
    .signature .space { height: 70px; }
    .page-break { page-break-before: always; }
  </style>
</head>
<body>
<div class="page">
  <div class="header">
    <div class="logo">@if ($logoDataUri)<img src="{{ $logoDataUri }}" alt="">@endif</div>
    <div class="name">
      <h1>{{ $cooperative->name }}</h1>
      @if ($cooperative->nik)<p>NIK Koperasi: {{ $cooperative->nik }}</p>@endif
    </div>
  </div>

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
