<?php

namespace App\Enums;

use App\Enums\Concerns\HasMemberOptions;

/**
 * Pekerjaan anggota.
 */
enum Occupation: string
{
    use HasMemberOptions;

    case TidakBekerja = 'tidak_bekerja';
    case Pelajar = 'pelajar';
    case Pns = 'pns';
    case Tni = 'tni';
    case Polri = 'polri';
    case KaryawanSwasta = 'karyawan_swasta';
    case KaryawanBumn = 'karyawan_bumn';
    case KaryawanBumd = 'karyawan_bumd';
    case Buruh = 'buruh';
    case Petani = 'petani';
    case Peternak = 'peternak';
    case Nelayan = 'nelayan';
    case Wiraswasta = 'wiraswasta';
    case Pedagang = 'pedagang';
    case Guru = 'guru';
    case Dosen = 'dosen';
    case Dokter = 'dokter';
    case Bidan = 'bidan';
    case Perawat = 'perawat';
    case Apoteker = 'apoteker';
    case TenagaKesehatanLain = 'tenaga_kesehatan_lain';
    case Sopir = 'sopir';
    case TukangBangunan = 'tukang_bangunan';
    case TukangOjek = 'tukang_ojek';
    case TukangListrik = 'tukang_listrik';
    case TukangKayu = 'tukang_kayu';
    case TukangJahit = 'tukang_jahit';
    case TukangCukur = 'tukang_cukur';
    case TukangKebun = 'tukang_kebun';
    case TukangParkir = 'tukang_parkir';
    case TukangSapu = 'tukang_sapu';
    case Pensiunan = 'pensiunan';
    case Seniman = 'seniman';
    case Artis = 'artis';
    case Atlet = 'atlet';
    case Pengacara = 'pengacara';
    case Notaris = 'notaris';
    case Akuntan = 'akuntan';
    case Arsitek = 'arsitek';
    case Konsultan = 'konsultan';
    case Ustadz = 'ustadz';
    case Pendeta = 'pendeta';
    case Pastor = 'pastor';
    case Biksu = 'biksu';
    case Biarawati = 'biarawati';
    case Politis = 'politis';
    case PejabatPemerintah = 'pejabat_pemerintah';
    case Pengusaha = 'pengusaha';
    case Manajer = 'manajer';
    case Direktur = 'direktur';
    case StafAdministrasi = 'staf_administrasi';
    case Pramugari = 'pramugari';
    case Pramugara = 'pramugara';
    case Pramusaji = 'pramusaji';
    case Pramuniaga = 'pramuniaga';
    case Satpam = 'satpam';
    case Security = 'security';
    case Pemulung = 'pemulung';
    case AsistenRumahTangga = 'asisten_rumah_tangga';
    case Pembantu = 'pembantu';
    case BabySitter = 'baby_sitter';
    case Suster = 'suster';
    case Montir = 'montir';
    case Mekanik = 'mekanik';
    case DriverOnline = 'driver_online';
    case Desainer = 'desainer';
    case Programmer = 'programmer';
    case Teknisi = 'teknisi';
    case Peneliti = 'peneliti';
    case Penulis = 'penulis';
    case Editor = 'editor';
    case Fotografer = 'fotografer';
    case Videografer = 'videografer';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::TidakBekerja => 'Tidak Bekerja',
            self::Pelajar => 'Pelajar/Mahasiswa',
            self::Pns => 'Pegawai Negeri Sipil (PNS)',
            self::Tni => 'TNI',
            self::Polri => 'Polri',
            self::KaryawanSwasta => 'Karyawan Swasta',
            self::KaryawanBumn => 'Karyawan BUMN',
            self::KaryawanBumd => 'Karyawan BUMD',
            self::Buruh => 'Buruh',
            self::Petani => 'Petani',
            self::Peternak => 'Peternak',
            self::Nelayan => 'Nelayan',
            self::Wiraswasta => 'Wiraswasta',
            self::Pedagang => 'Pedagang',
            self::Guru => 'Guru',
            self::Dosen => 'Dosen',
            self::Dokter => 'Dokter',
            self::Bidan => 'Bidan',
            self::Perawat => 'Perawat',
            self::Apoteker => 'Apoteker',
            self::TenagaKesehatanLain => 'Tenaga Kesehatan Lain',
            self::Sopir => 'Sopir',
            self::TukangBangunan => 'Tukang Bangunan',
            self::TukangOjek => 'Tukang Ojek',
            self::TukangListrik => 'Tukang Listrik',
            self::TukangKayu => 'Tukang Kayu',
            self::TukangJahit => 'Tukang Jahit',
            self::TukangCukur => 'Tukang Cukur',
            self::TukangKebun => 'Tukang Kebun',
            self::TukangParkir => 'Tukang Parkir',
            self::TukangSapu => 'Tukang Sapu',
            self::Pensiunan => 'Pensiunan',
            self::Seniman => 'Seniman',
            self::Artis => 'Artis',
            self::Atlet => 'Atlet',
            self::Pengacara => 'Pengacara',
            self::Notaris => 'Notaris',
            self::Akuntan => 'Akuntan',
            self::Arsitek => 'Arsitek',
            self::Konsultan => 'Konsultan',
            self::Ustadz => 'Ustadz/Ustadzah',
            self::Pendeta => 'Pendeta',
            self::Pastor => 'Pastor',
            self::Biksu => 'Biksu',
            self::Biarawati => 'Biarawati',
            self::Politis => 'Politisi',
            self::PejabatPemerintah => 'Pejabat Pemerintah',
            self::Pengusaha => 'Pengusaha',
            self::Manajer => 'Manajer',
            self::Direktur => 'Direktur',
            self::StafAdministrasi => 'Staf Administrasi',
            self::Pramugari => 'Pramugari',
            self::Pramugara => 'Pramugara',
            self::Pramusaji => 'Pramusaji',
            self::Pramuniaga => 'Pramuniaga',
            self::Satpam => 'Satpam',
            self::Security => 'Security',
            self::Pemulung => 'Pemulung',
            self::AsistenRumahTangga => 'Asisten Rumah Tangga',
            self::Pembantu => 'Pembantu',
            self::BabySitter => 'Baby Sitter',
            self::Suster => 'Suster',
            self::Montir => 'Montir',
            self::Mekanik => 'Mekanik',
            self::DriverOnline => 'Driver Online',
            self::Desainer => 'Desainer',
            self::Programmer => 'Programmer',
            self::Teknisi => 'Teknisi',
            self::Peneliti => 'Peneliti',
            self::Penulis => 'Penulis',
            self::Editor => 'Editor',
            self::Fotografer => 'Fotografer',
            self::Videografer => 'Videografer',
            self::Lainnya => 'Lainnya',
        };
    }
}
