@php
    $rupiah = fn (float $value): string => 'Rp '.number_format($value, 0, ',', '.');
    $cell = 'padding:6px 8px;border-bottom:1px solid rgba(128,128,128,.25);text-align:left;';
    $types = ['pokok' => 'Pokok', 'wajib' => 'Wajib', 'sukarela' => 'Sukarela'];
@endphp

<div style="font-size:.875rem;">
    @if ($failure)
        <p style="color:#dc2626;">{{ $failure }}</p>
    @elseif ($result)
        <p style="margin-bottom:8px;">
            <strong>{{ count($result['rows']) }} anggota</strong> akan diisi &middot;
            <strong style="color:#dc2626;">{{ count($result['errors']) }} baris gagal</strong>
        </p>

        @if ($result['rows'] === [] && $result['errors'] === [])
            <p style="color:#d97706;">Tidak ada saldo terisi di berkas. Pastikan memakai templat saldo awal.</p>
        @endif

        @foreach ($result['warnings'] as $warning)
            <p style="color:#d97706;margin-bottom:8px;">{{ $warning }}</p>
        @endforeach

        @if ($result['rows'] !== [])
            <table style="width:100%;border-collapse:collapse;margin-bottom:8px;">
                <tbody>
                    @foreach ($types as $key => $label)
                        <tr>
                            <td style="{{ $cell }}">Total simpanan {{ strtolower($label) }}</td>
                            <td style="{{ $cell }}">{{ $rupiah($result['totals'][$key]) }}</td>
                        </tr>
                    @endforeach
                    <tr>
                        <td style="{{ $cell }}"><strong>Total</strong></td>
                        <td style="{{ $cell }}"><strong>{{ $rupiah(array_sum($result['totals'])) }}</strong></td>
                    </tr>
                </tbody>
            </table>

            <x-import-preview-table :headers="['Anggota', ...array_values($types)]">
                @foreach ($result['rows'] as $row)
                    <tr data-search="{{ mb_strtolower($row['name'].' '.$row['number']) }}">
                        <td style="{{ $cell }}">{{ $row['name'] }}<br>{{ $row['number'] }}</td>
                        @foreach (array_keys($types) as $key)
                            <td style="{{ $cell }}">{{ isset($row['amounts'][$key]) ? $rupiah($row['amounts'][$key]) : '-' }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </x-import-preview-table>
        @endif

        @if ($result['errors'] !== [])
            <p>Baris yang gagal tidak diimpor; baris lain tetap diimpor.</p>
            <div style="max-height:200px;overflow:auto;color:#dc2626;">
                @foreach ($result['errors'] as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif
    @endif
</div>
