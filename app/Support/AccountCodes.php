<?php

namespace App\Support;

/**
 * Kode akun COA yang dipakai langsung oleh jurnal otomatis.
 * Satu tempat agar perubahan kode tidak perlu mencari angka di banyak service.
 */
final class AccountCodes
{
    public const KAS = '1101';

    public const BANK = '1102';

    public const PINJAMAN_ANGGOTA = '1109';

    public const PENYISIHAN_PINJAMAN = '1110';

    public const SIMPANAN_SUKARELA = '2101';

    /** Hak penitip barang konsinyasi yang belum dibayar. */
    public const UTANG_KONSINYASI = '2107';

    public const UTANG_PAJAK = '2110';

    /** Akun lama penampung SHU anggota; jurnal baru memakai UTANG_SHU_ANGGOTA. */
    public const DANA_SHU_LAINNYA = '2114';

    public const UTANG_SHU_ANGGOTA = '2117';

    public const SHU = '3106';

    public const IKHTISAR_HASIL_USAHA = '3108';

    public const PENDAPATAN_JASA_PINJAMAN = '4109';

    /** Bagian koperasi dari penjualan barang titipan. */
    public const PENDAPATAN_KONSINYASI = '4110';

    public const PENDAPATAN_DENDA_PINJAMAN = '4112';

    public const PENDAPATAN_PROVISI_PINJAMAN = '4113';

    public const CADANGAN_UMUM = '3104';

    public const PENDAPATAN_LAINNYA = '4205';

    public const BEBAN_PAJAK = '5210';

    public const BEBAN_LAINNYA = '5401';
}
