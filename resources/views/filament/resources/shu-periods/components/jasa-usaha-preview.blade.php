@php
    $rupiah = fn (float $value): string => 'Rp '.number_format($value, 0, ',', '.');
    $cell = 'padding:6px 8px;border-bottom:1px solid rgba(128,128,128,.25);text-align:left;';
    $limit = 100;
    // Urutan di sini menentukan urutan baris: yang mengubah data lama paling atas.
    $statuses = ['delete' => ['Dihapus', '#dc2626'], 'replace' => ['Diganti', '#d97706'], 'new' => ['Baru', '#16a34a'], 'same' => ['Tidak berubah', '#6b7280']];
    $rows = collect($result['rows'] ?? [])->sortBy(fn (array $row): int => array_search($row['status'], array_keys($statuses), true));
    $counts = $rows->countBy('status');
@endphp

<div style="font-size:.875rem;">
    @if ($failure)
        <p style="color:#dc2626;">{{ $failure }}</p>
    @elseif ($result)
        <p style="margin-bottom:8px;">
            <strong>{{ $result['members'] }} anggota</strong> akan diisi &middot;
            @foreach ($statuses as $status => [$label, $color])
                @if ($counts->get($status))
                    <strong style="color:{{ $color }};">{{ $counts->get($status) }} {{ strtolower($label) }}</strong> &middot;
                @endif
            @endforeach
            <strong style="color:#dc2626;">{{ count($result['errors']) }} baris gagal</strong>
        </p>

        <table style="width:100%;border-collapse:collapse;margin-bottom:8px;">
            <thead>
                <tr>
                    <th style="{{ $cell }}"></th>
                    <th style="{{ $cell }}">Total di file</th>
                    <th style="{{ $cell }}">Pendapatan dari anggota di laba rugi</th>
                </tr>
            </thead>
            <tbody>
                @foreach (['trade' => 'Belanja', 'loan_interest' => 'Jasa pinjaman'] as $key => $label)
                    <tr>
                        <td style="{{ $cell }}">{{ $label }}</td>
                        <td style="{{ $cell }}">{{ $rupiah($result[$key]) }}</td>
                        <td style="{{ $cell }}">{{ $rupiah($booked[$key]) }}</td>
                    </tr>
                    @if ($result[$key] > $booked[$key] + 1)
                        <tr>
                            <td style="{{ $cell }}color:#d97706;" colspan="3">{{ $label }} di file lebih besar daripada pendapatan di laba rugi. Periksa angkanya, atau jurnal tahun ini belum diposting.</td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>

        @if ($rows->isNotEmpty())
            <div style="max-height:320px;overflow:auto;margin-bottom:8px;">
                <table style="width:100%;border-collapse:collapse;">
                    <thead>
                        <tr>
                            <th style="{{ $cell }}">Anggota</th>
                            <th style="{{ $cell }}">Belanja</th>
                            <th style="{{ $cell }}">Jasa pinjaman</th>
                            <th style="{{ $cell }}">Hasil</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows->take($limit) as $row)
                            <tr>
                                <td style="{{ $cell }}">{{ $row['name'] }}<br>{{ $row['number'] }}</td>
                                @foreach (['trade', 'loan_interest'] as $key)
                                    <td style="{{ $cell }}">{{ $rupiah($row[$key]) }}
                                        @if (in_array($row['status'], ['replace', 'delete'], true) && $row['old_'.$key] != $row[$key])
                                            <div style="color:#6b7280;">sebelumnya {{ $rupiah($row['old_'.$key]) }}</div>
                                        @endif
                                    </td>
                                @endforeach
                                <td style="{{ $cell }}color:{{ $statuses[$row['status']][1] }};">{{ $statuses[$row['status']][0] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($rows->count() > $limit)
                <p style="margin-bottom:8px;">Hanya {{ $limit }} baris pertama yang ditampilkan; semuanya tetap diproses.</p>
            @endif
        @endif

        @if ($result['errors'] !== [])
            <div style="max-height:200px;overflow:auto;color:#dc2626;">
                @foreach (array_slice($result['errors'], 0, 100) as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif
    @endif
</div>
