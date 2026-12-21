@php
    $limit = 100;
    $counts = $rows->countBy('status');
    $statuses = ['new' => ['Baru', '#16a34a'], 'update' => ['Diperbarui', '#d97706'], 'same' => ['Tidak berubah', '#6b7280']];
    $cell = 'padding:6px 8px;border-bottom:1px solid rgba(128,128,128,.25);text-align:left;vertical-align:top;';
@endphp

<div style="font-size:.875rem;">
    @if ($failure)
        <p style="color:#dc2626;">{{ $failure }}</p>
    @else
        <p style="margin-bottom:8px;">
            <strong style="color:#16a34a;">{{ $counts->get('new', 0) }} baru</strong> &middot;
            <strong style="color:#d97706;">{{ $counts->get('update', 0) }} diperbarui</strong> &middot;
            <strong style="color:#6b7280;">{{ $counts->get('same', 0) }} tidak berubah</strong> &middot;
            <strong style="color:#dc2626;">{{ count($errors) }} gagal</strong>
        </p>

        @if ($rows->whereNotNull('warning')->isNotEmpty())
            <p style="margin-bottom:8px;color:#d97706;">{{ $rows->whereNotNull('warning')->count() }} baris perlu diperiksa nomor HP-nya. Data anggotanya tetap diimpor; lihat keterangan di tiap baris soal akun loginnya.</p>
        @endif

        @if (count($errors) > 0)
            <p style="margin-bottom:8px;">Baris gagal akan dilewati. Perbaiki di Excel lalu unggah ulang, atau lanjutkan untuk mengimpor baris lainnya.</p>
        @endif

        <div style="max-height:320px;overflow:auto;">
            <table style="width:100%;border-collapse:collapse;">
                <thead>
                    <tr>
                        <th style="{{ $cell }}">Baris</th>
                        <th style="{{ $cell }}">Nama / NIK</th>
                        <th style="{{ $cell }}">Hasil</th>
                        <th style="{{ $cell }}">Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach (array_slice($errors, 0, $limit) as $error)
                        <tr>
                            <td style="{{ $cell }}">{{ $error['row'] }}</td>
                            <td style="{{ $cell }}">{{ $error['data']['nama_lengkap'] ?? '-' }}<br>{{ $error['data']['nik'] ?? '-' }}</td>
                            <td style="{{ $cell }}color:#dc2626;">Gagal</td>
                            <td style="{{ $cell }}">{{ implode(' ', $error['errors']) }}</td>
                        </tr>
                    @endforeach

                    @foreach ($rows->sortBy(fn (array $row): array => [$row['warning'] === null, array_search($row['status'], array_keys($statuses), true)])->take($limit) as $row)
                        <tr>
                            <td style="{{ $cell }}">{{ $row['row'] }}</td>
                            <td style="{{ $cell }}">{{ $row['name'] }}<br>{{ $row['nik'] }}</td>
                            <td style="{{ $cell }}color:{{ $statuses[$row['status']][1] }};">{{ $statuses[$row['status']][0] }}</td>
                            <td style="{{ $cell }}">{{ $row['note'] }}
                                @if ($row['warning'])
                                    <div style="color:#d97706;">{{ $row['warning'] }}</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($rows->count() > $limit || count($errors) > $limit)
            <p style="margin-top:8px;">Hanya {{ $limit }} baris pertama tiap kelompok yang ditampilkan; semuanya tetap diproses.</p>
        @endif
    @endif
</div>
