<?php

namespace Database\Seeders;

use App\Models\District;
use App\Models\Village;
use Illuminate\Database\Seeder;

class VillageSeeder extends Seeder
{
  /**
   * Run the database seeds.
   */
  public function run(): void
  {
    // Ambil Kabupaten Tangerang (code: 3603)
    $tangerangDistricts = District::whereHas('regency', function ($query) {
      $query->where('code', '3603');
    })->get()->keyBy('code');

    if ($tangerangDistricts->isEmpty()) {
      $this->command->error('Districts Kabupaten Tangerang not found. Please run DistrictSeeder first.');
      return;
    }

    // Data desa/kelurahan lengkap untuk semua kecamatan di Kabupaten Tangerang
    $villagesData = [
      // 36.03.01 - Balaraja (1 Kelurahan, 8 Desa)
      '360301' => [
        ['code' => '3603011001', 'name' => 'Balaraja', 'type' => 'kelurahan'],
        ['code' => '3603012001', 'name' => 'Cangkudu', 'type' => 'desa'],
        ['code' => '3603012002', 'name' => 'Gembong', 'type' => 'desa'],
        ['code' => '3603012003', 'name' => 'Saga', 'type' => 'desa'],
        ['code' => '3603012004', 'name' => 'Sentul', 'type' => 'desa'],
        ['code' => '3603012005', 'name' => 'Sentul Jaya', 'type' => 'desa'],
        ['code' => '3603012006', 'name' => 'Sukamurni', 'type' => 'desa'],
        ['code' => '3603012007', 'name' => 'Talagasari', 'type' => 'desa'],
        ['code' => '3603012008', 'name' => 'Tobat', 'type' => 'desa'],
      ],
      // 36.03.18 - Cikupa (2 Kelurahan, 12 Desa)
      '360318' => [
        ['code' => '3603181001', 'name' => 'Bunder', 'type' => 'kelurahan'],
        ['code' => '3603181002', 'name' => 'Sukamulya', 'type' => 'kelurahan'],
        ['code' => '3603182001', 'name' => 'Bitung Jaya', 'type' => 'desa'],
        ['code' => '3603182002', 'name' => 'Bojong', 'type' => 'desa'],
        ['code' => '3603182003', 'name' => 'Budi Mulya', 'type' => 'desa'],
        ['code' => '3603182004', 'name' => 'Cibadak', 'type' => 'desa'],
        ['code' => '3603182005', 'name' => 'Cikupa', 'type' => 'desa'],
        ['code' => '3603182006', 'name' => 'Dukuh', 'type' => 'desa'],
        ['code' => '3603182007', 'name' => 'Pasir Gadung', 'type' => 'desa'],
        ['code' => '3603182008', 'name' => 'Pasir Jaya', 'type' => 'desa'],
        ['code' => '3603182009', 'name' => 'Sukadamai', 'type' => 'desa'],
        ['code' => '3603182010', 'name' => 'Sukanagara', 'type' => 'desa'],
        ['code' => '3603182011', 'name' => 'Talaga', 'type' => 'desa'],
        ['code' => '3603182012', 'name' => 'Talagasari', 'type' => 'desa'],
      ],
      // 36.03.22 - Cisauk (1 Kelurahan, 5 Desa)
      '360322' => [
        ['code' => '3603221001', 'name' => 'Cisauk', 'type' => 'kelurahan'],
        ['code' => '3603222001', 'name' => 'Cibogo', 'type' => 'desa'],
        ['code' => '3603222002', 'name' => 'Dangdang', 'type' => 'desa'],
        ['code' => '3603222003', 'name' => 'Mekar Wangi', 'type' => 'desa'],
        ['code' => '3603222004', 'name' => 'Sampora', 'type' => 'desa'],
        ['code' => '3603222005', 'name' => 'Suradita', 'type' => 'desa'],
      ],
      // 36.03.05 - Cisoka (10 Desa)
      '360305' => [
        ['code' => '3603052001', 'name' => 'Bojong Loa', 'type' => 'desa'],
        ['code' => '3603052002', 'name' => 'Carenang', 'type' => 'desa'],
        ['code' => '3603052003', 'name' => 'Caringin', 'type' => 'desa'],
        ['code' => '3603052004', 'name' => 'Cempaka', 'type' => 'desa'],
        ['code' => '3603052005', 'name' => 'Cibugel', 'type' => 'desa'],
        ['code' => '3603052006', 'name' => 'Cisoka', 'type' => 'desa'],
        ['code' => '3603052007', 'name' => 'Jeungjing', 'type' => 'desa'],
        ['code' => '3603052008', 'name' => 'Karangharja', 'type' => 'desa'],
        ['code' => '3603052009', 'name' => 'Selapajang', 'type' => 'desa'],
        ['code' => '3603052010', 'name' => 'Sukatani', 'type' => 'desa'],
      ],
      // 36.03.17 - Curug (3 Kelurahan, 4 Desa)
      '360317' => [
        ['code' => '3603171001', 'name' => 'Binong', 'type' => 'kelurahan'],
        ['code' => '3603171002', 'name' => 'Curug Kulon', 'type' => 'kelurahan'],
        ['code' => '3603171003', 'name' => 'Sukabakti', 'type' => 'kelurahan'],
        ['code' => '3603172001', 'name' => 'Cukanggalih', 'type' => 'desa'],
        ['code' => '3603172002', 'name' => 'Curug Wetan', 'type' => 'desa'],
        ['code' => '3603172003', 'name' => 'Kadu', 'type' => 'desa'],
        ['code' => '3603172004', 'name' => 'Kadu Jaya', 'type' => 'desa'],
      ],
      // 36.03.28 - Gunung Kaler (9 Desa)
      '360328' => [
        ['code' => '3603282001', 'name' => 'Cibetok', 'type' => 'desa'],
        ['code' => '3603282002', 'name' => 'Cipaeh', 'type' => 'desa'],
        ['code' => '3603282003', 'name' => 'Gunung Kaler', 'type' => 'desa'],
        ['code' => '3603282004', 'name' => 'Kandawati', 'type' => 'desa'],
        ['code' => '3603282005', 'name' => 'Kedung', 'type' => 'desa'],
        ['code' => '3603282006', 'name' => 'Onyam', 'type' => 'desa'],
        ['code' => '3603282007', 'name' => 'Rancagede', 'type' => 'desa'],
        ['code' => '3603282008', 'name' => 'Sidoko', 'type' => 'desa'],
        ['code' => '3603282009', 'name' => 'Tamiang', 'type' => 'desa'],
      ],
      // 36.03.04 - Jambe (10 Desa)
      '360304' => [
        ['code' => '3603042001', 'name' => 'Ancol Pasir', 'type' => 'desa'],
        ['code' => '3603042002', 'name' => 'Daru', 'type' => 'desa'],
        ['code' => '3603042003', 'name' => 'Jambe', 'type' => 'desa'],
        ['code' => '3603042004', 'name' => 'Kutruk', 'type' => 'desa'],
        ['code' => '3603042005', 'name' => 'Mekarsari', 'type' => 'desa'],
        ['code' => '3603042006', 'name' => 'Pasir Barat', 'type' => 'desa'],
        ['code' => '3603042007', 'name' => 'Ranca Buaya', 'type' => 'desa'],
        ['code' => '3603042008', 'name' => 'Sukamanah', 'type' => 'desa'],
        ['code' => '3603042009', 'name' => 'Taban', 'type' => 'desa'],
        ['code' => '3603042010', 'name' => 'Tipar Raya', 'type' => 'desa'],
      ],
      // 36.03.02 - Jayanti (8 Desa)
      '360302' => [
        ['code' => '3603022001', 'name' => 'Cikande', 'type' => 'desa'],
        ['code' => '3603022002', 'name' => 'Dangdeur', 'type' => 'desa'],
        ['code' => '3603022003', 'name' => 'Jayanti', 'type' => 'desa'],
        ['code' => '3603022004', 'name' => 'Pabuaran', 'type' => 'desa'],
        ['code' => '3603022005', 'name' => 'Pangkat', 'type' => 'desa'],
        ['code' => '3603022006', 'name' => 'Pasir Gintung', 'type' => 'desa'],
        ['code' => '3603022007', 'name' => 'Pasir Muncang', 'type' => 'desa'],
        ['code' => '3603022008', 'name' => 'Sumurbandung', 'type' => 'desa'],
      ],
      // 36.03.24 - Kelapa Dua (5 Kelurahan, 1 Desa)
      '360324' => [
        ['code' => '3603241001', 'name' => 'Bencongan', 'type' => 'kelurahan'],
        ['code' => '3603241002', 'name' => 'Bencongan Indah', 'type' => 'kelurahan'],
        ['code' => '3603241003', 'name' => 'Bojong Nangka', 'type' => 'kelurahan'],
        ['code' => '3603241004', 'name' => 'Kelapa Dua', 'type' => 'kelurahan'],
        ['code' => '3603241005', 'name' => 'Pakulonan Barat', 'type' => 'kelurahan'],
        ['code' => '3603242001', 'name' => 'Curug Sangereng', 'type' => 'desa'],
      ],
      // 36.03.09 - Kemiri (7 Desa)
      '360309' => [
        ['code' => '3603092001', 'name' => 'Karang Anyar', 'type' => 'desa'],
        ['code' => '3603092002', 'name' => 'Kemiri', 'type' => 'desa'],
        ['code' => '3603092003', 'name' => 'Klebet', 'type' => 'desa'],
        ['code' => '3603092004', 'name' => 'Legok Suka Maju', 'type' => 'desa'],
        ['code' => '3603092005', 'name' => 'Lontar', 'type' => 'desa'],
        ['code' => '3603092006', 'name' => 'Patramanggala', 'type' => 'desa'],
        ['code' => '3603092007', 'name' => 'Ranca Labuh', 'type' => 'desa'],
      ],
      // 36.03.06 - Kresek (9 Desa)
      '360306' => [
        ['code' => '3603062001', 'name' => 'Jengkol', 'type' => 'desa'],
        ['code' => '3603062002', 'name' => 'Kemuning', 'type' => 'desa'],
        ['code' => '3603062003', 'name' => 'Koper', 'type' => 'desa'],
        ['code' => '3603062004', 'name' => 'Kresek', 'type' => 'desa'],
        ['code' => '3603062005', 'name' => 'Pasir Ampo', 'type' => 'desa'],
        ['code' => '3603062006', 'name' => 'Patrasana', 'type' => 'desa'],
        ['code' => '3603062007', 'name' => 'Rancailat', 'type' => 'desa'],
        ['code' => '3603062008', 'name' => 'Renged', 'type' => 'desa'],
        ['code' => '3603062009', 'name' => 'Talok', 'type' => 'desa'],
      ],
      // 36.03.07 - Kronjo (10 Desa)
      '360307' => [
        ['code' => '3603072001', 'name' => 'Bakung', 'type' => 'desa'],
        ['code' => '3603072002', 'name' => 'Blukbuk', 'type' => 'desa'],
        ['code' => '3603072003', 'name' => 'Cirumpak', 'type' => 'desa'],
        ['code' => '3603072004', 'name' => 'Kronjo', 'type' => 'desa'],
        ['code' => '3603072005', 'name' => 'Muncung', 'type' => 'desa'],
        ['code' => '3603072006', 'name' => 'Pagedangan Ilir', 'type' => 'desa'],
        ['code' => '3603072007', 'name' => 'Pagedangan Udik', 'type' => 'desa'],
        ['code' => '3603072008', 'name' => 'Pagenjahan', 'type' => 'desa'],
        ['code' => '3603072009', 'name' => 'Pasilian', 'type' => 'desa'],
        ['code' => '3603072010', 'name' => 'Pasir', 'type' => 'desa'],
      ],
      // 36.03.14 - Kosambi (3 Kelurahan, 7 Desa)
      '360314' => [
        ['code' => '3603141001', 'name' => 'Dadap', 'type' => 'kelurahan'],
        ['code' => '3603141002', 'name' => 'Kosambi Barat', 'type' => 'kelurahan'],
        ['code' => '3603141003', 'name' => 'Salembaran Jaya', 'type' => 'kelurahan'],
        ['code' => '3603142001', 'name' => 'Belimbing', 'type' => 'desa'],
        ['code' => '3603142002', 'name' => 'Cengklong', 'type' => 'desa'],
        ['code' => '3603142003', 'name' => 'Jati Mulya', 'type' => 'desa'],
        ['code' => '3603142004', 'name' => 'Kosambi Timur', 'type' => 'desa'],
        ['code' => '3603142005', 'name' => 'Rawa Burung', 'type' => 'desa'],
        ['code' => '3603142006', 'name' => 'Rawa Rengas', 'type' => 'desa'],
        ['code' => '3603142007', 'name' => 'Salembaran Jati', 'type' => 'desa'],
      ],
      // 36.03.20 - Legok (1 Kelurahan, 10 Desa)
      '360320' => [
        ['code' => '3603201001', 'name' => 'Babakan', 'type' => 'kelurahan'],
        ['code' => '3603202001', 'name' => 'Babat', 'type' => 'desa'],
        ['code' => '3603202002', 'name' => 'Bojongkamal', 'type' => 'desa'],
        ['code' => '3603202003', 'name' => 'Caringin', 'type' => 'desa'],
        ['code' => '3603202004', 'name' => 'Ciangir', 'type' => 'desa'],
        ['code' => '3603202005', 'name' => 'Cirarab', 'type' => 'desa'],
        ['code' => '3603202006', 'name' => 'Kemuning', 'type' => 'desa'],
        ['code' => '3603202007', 'name' => 'Legok', 'type' => 'desa'],
        ['code' => '3603202008', 'name' => 'Palasari', 'type' => 'desa'],
        ['code' => '3603202009', 'name' => 'Rancagong', 'type' => 'desa'],
        ['code' => '3603202010', 'name' => 'Serdang Wetan', 'type' => 'desa'],
      ],
      // 36.03.08 - Mauk (1 Kelurahan, 11 Desa)
      '360308' => [
        ['code' => '3603081001', 'name' => 'Mauk Timur', 'type' => 'kelurahan'],
        ['code' => '3603082001', 'name' => 'Banyu Asih', 'type' => 'desa'],
        ['code' => '3603082002', 'name' => 'Gunung Sari', 'type' => 'desa'],
        ['code' => '3603082003', 'name' => 'Jatiwaringin', 'type' => 'desa'],
        ['code' => '3603082004', 'name' => 'Kedung Dalem', 'type' => 'desa'],
        ['code' => '3603082005', 'name' => 'Ketapang', 'type' => 'desa'],
        ['code' => '3603082006', 'name' => 'Marga Mulya', 'type' => 'desa'],
        ['code' => '3603082007', 'name' => 'Mauk Barat', 'type' => 'desa'],
        ['code' => '3603082008', 'name' => 'Sasak', 'type' => 'desa'],
        ['code' => '3603082009', 'name' => 'Tanjung Anom', 'type' => 'desa'],
        ['code' => '3603082010', 'name' => 'Tegal Kunir Kidul', 'type' => 'desa'],
        ['code' => '3603082011', 'name' => 'Tegal Kunir Lor', 'type' => 'desa'],
      ],
      // 36.03.29 - Mekarbaru (8 Desa)
      '360329' => [
        ['code' => '3603292001', 'name' => 'Cijeruk', 'type' => 'desa'],
        ['code' => '3603292002', 'name' => 'Gandaria', 'type' => 'desa'],
        ['code' => '3603292003', 'name' => 'Jenggot', 'type' => 'desa'],
        ['code' => '3603292004', 'name' => 'Kedaung', 'type' => 'desa'],
        ['code' => '3603292005', 'name' => 'Klutuk', 'type' => 'desa'],
        ['code' => '3603292006', 'name' => 'Kosambi Dalam', 'type' => 'desa'],
        ['code' => '3603292007', 'name' => 'Mekarbaru', 'type' => 'desa'],
        ['code' => '3603292008', 'name' => 'Waliwis', 'type' => 'desa'],
      ],
      // 36.03.21 - Pagedangan (1 Kelurahan, 10 Desa)
      '360321' => [
        ['code' => '3603211001', 'name' => 'Medang', 'type' => 'kelurahan'],
        ['code' => '3603212001', 'name' => 'Cicalengka', 'type' => 'desa'],
        ['code' => '3603212002', 'name' => 'Cihuni', 'type' => 'desa'],
        ['code' => '3603212003', 'name' => 'Cijantra', 'type' => 'desa'],
        ['code' => '3603212004', 'name' => 'Jatake', 'type' => 'desa'],
        ['code' => '3603212005', 'name' => 'Kadu Sirung', 'type' => 'desa'],
        ['code' => '3603212006', 'name' => 'Karang Tenga', 'type' => 'desa'],
        ['code' => '3603212007', 'name' => 'Lengkong Kulon', 'type' => 'desa'],
        ['code' => '3603212008', 'name' => 'Malang Nengah', 'type' => 'desa'],
        ['code' => '3603212009', 'name' => 'Pagedangan', 'type' => 'desa'],
        ['code' => '3603212010', 'name' => 'Situ Gadung', 'type' => 'desa'],
      ],
      // 36.03.15 - Pakuhaji (1 Kelurahan, 13 Desa)
      '360315' => [
        ['code' => '3603151001', 'name' => 'Pakuhaji', 'type' => 'kelurahan'],
        ['code' => '3603152001', 'name' => 'Buaran Bambu', 'type' => 'desa'],
        ['code' => '3603152002', 'name' => 'Buaran Mangga', 'type' => 'desa'],
        ['code' => '3603152003', 'name' => 'Bunisari', 'type' => 'desa'],
        ['code' => '3603152004', 'name' => 'Gaga', 'type' => 'desa'],
        ['code' => '3603152005', 'name' => 'Kalibaru', 'type' => 'desa'],
        ['code' => '3603152006', 'name' => 'Kiara Payung', 'type' => 'desa'],
        ['code' => '3603152007', 'name' => 'Kohod', 'type' => 'desa'],
        ['code' => '3603152008', 'name' => 'Kramat', 'type' => 'desa'],
        ['code' => '3603152009', 'name' => 'Laksana', 'type' => 'desa'],
        ['code' => '3603152010', 'name' => 'Paku Alam', 'type' => 'desa'],
        ['code' => '3603152011', 'name' => 'Rawa Boni', 'type' => 'desa'],
        ['code' => '3603152012', 'name' => 'Sukawali', 'type' => 'desa'],
        ['code' => '3603152013', 'name' => 'Surya Bahari', 'type' => 'desa'],
      ],
      // 36.03.19 - Panongan (1 Kelurahan, 7 Desa)
      '360319' => [
        ['code' => '3603191001', 'name' => 'Mekar Bakti', 'type' => 'kelurahan'],
        ['code' => '3603192001', 'name' => 'Ciakar', 'type' => 'desa'],
        ['code' => '3603192002', 'name' => 'Mekar Jaya', 'type' => 'desa'],
        ['code' => '3603192003', 'name' => 'Panongan', 'type' => 'desa'],
        ['code' => '3603192004', 'name' => 'Peusar', 'type' => 'desa'],
        ['code' => '3603192005', 'name' => 'Ranca Iyuh', 'type' => 'desa'],
        ['code' => '3603192006', 'name' => 'Ranca Kalapa', 'type' => 'desa'],
        ['code' => '3603192007', 'name' => 'Serdang Kulon', 'type' => 'desa'],
      ],
      // 36.03.12 - Pasar Kemis (4 Kelurahan, 5 Desa)
      '360312' => [
        ['code' => '3603121001', 'name' => 'Kuta Baru', 'type' => 'kelurahan'],
        ['code' => '3603121002', 'name' => 'Kutabumi', 'type' => 'kelurahan'],
        ['code' => '3603121003', 'name' => 'Kuta Jaya', 'type' => 'kelurahan'],
        ['code' => '3603121004', 'name' => 'Sindangsari', 'type' => 'kelurahan'],
        ['code' => '3603122001', 'name' => 'Gelam Jaya', 'type' => 'desa'],
        ['code' => '3603122002', 'name' => 'Pangadegan', 'type' => 'desa'],
        ['code' => '3603122003', 'name' => 'Pasar Kemis', 'type' => 'desa'],
        ['code' => '3603122004', 'name' => 'Suka Asih', 'type' => 'desa'],
        ['code' => '3603122005', 'name' => 'Sukamantri', 'type' => 'desa'],
      ],
      // 36.03.11 - Rajeg (1 Kelurahan, 12 Desa)
      '360311' => [
        ['code' => '3603111001', 'name' => 'Sukatani', 'type' => 'kelurahan'],
        ['code' => '3603112001', 'name' => 'Daon', 'type' => 'desa'],
        ['code' => '3603112002', 'name' => 'Jambu Karya', 'type' => 'desa'],
        ['code' => '3603112003', 'name' => 'Lembangsari', 'type' => 'desa'],
        ['code' => '3603112004', 'name' => 'Mekarsari', 'type' => 'desa'],
        ['code' => '3603112005', 'name' => 'Pangarengan', 'type' => 'desa'],
        ['code' => '3603112006', 'name' => 'Rajeg', 'type' => 'desa'],
        ['code' => '3603112007', 'name' => 'Rajeg Mulya', 'type' => 'desa'],
        ['code' => '3603112008', 'name' => 'Ranca Bango', 'type' => 'desa'],
        ['code' => '3603112009', 'name' => 'Sukamanah', 'type' => 'desa'],
        ['code' => '3603112010', 'name' => 'Sukasari', 'type' => 'desa'],
        ['code' => '3603112011', 'name' => 'Tanjakan', 'type' => 'desa'],
        ['code' => '3603112012', 'name' => 'Tanjakan Mekar', 'type' => 'desa'],
      ],
      // 36.03.16 - Sepatan (1 Kelurahan, 7 Desa)
      '360316' => [
        ['code' => '3603161001', 'name' => 'Sepatan', 'type' => 'kelurahan'],
        ['code' => '3603162001', 'name' => 'Karet', 'type' => 'desa'],
        ['code' => '3603162002', 'name' => 'Kayu Agung', 'type' => 'desa'],
        ['code' => '3603162003', 'name' => 'Kayu Bongkok', 'type' => 'desa'],
        ['code' => '3603162004', 'name' => 'Mekar Jaya', 'type' => 'desa'],
        ['code' => '3603162005', 'name' => 'Pisangan Jaya', 'type' => 'desa'],
        ['code' => '3603162006', 'name' => 'Pondok Jaya', 'type' => 'desa'],
        ['code' => '3603162007', 'name' => 'Sarakan', 'type' => 'desa'],
      ],
      // 36.03.26 - Sepatan Timur (8 Desa)
      '360326' => [
        ['code' => '3603262001', 'name' => 'Gempol Sari', 'type' => 'desa'],
        ['code' => '3603262002', 'name' => 'Jati Mulya', 'type' => 'desa'],
        ['code' => '3603262003', 'name' => 'Kampung Kelor', 'type' => 'desa'],
        ['code' => '3603262004', 'name' => 'Kedaung Barat', 'type' => 'desa'],
        ['code' => '3603262005', 'name' => 'Lebak Wangi', 'type' => 'desa'],
        ['code' => '3603262006', 'name' => 'Pondok Kelor', 'type' => 'desa'],
        ['code' => '3603262007', 'name' => 'Sangiang', 'type' => 'desa'],
        ['code' => '3603262008', 'name' => 'Tanah Merah', 'type' => 'desa'],
      ],
      // 36.03.25 - Sindang Jaya (7 Desa)
      '360325' => [
        ['code' => '3603252001', 'name' => 'Badak Anom', 'type' => 'desa'],
        ['code' => '3603252002', 'name' => 'Sindangasih', 'type' => 'desa'],
        ['code' => '3603252003', 'name' => 'Sindang Jaya', 'type' => 'desa'],
        ['code' => '3603252004', 'name' => 'Sindangpanon', 'type' => 'desa'],
        ['code' => '3603252005', 'name' => 'Sindangsono', 'type' => 'desa'],
        ['code' => '3603252006', 'name' => 'Sukaharja', 'type' => 'desa'],
        ['code' => '3603252007', 'name' => 'Wanakerta', 'type' => 'desa'],
      ],
      // 36.03.27 - Solear (7 Desa)
      '360327' => [
        ['code' => '3603272001', 'name' => 'Cikareo', 'type' => 'desa'],
        ['code' => '3603272002', 'name' => 'Cikasungka', 'type' => 'desa'],
        ['code' => '3603272003', 'name' => 'Cikuya', 'type' => 'desa'],
        ['code' => '3603272004', 'name' => 'Cireundeu', 'type' => 'desa'],
        ['code' => '3603272005', 'name' => 'Munjul', 'type' => 'desa'],
        ['code' => '3603272006', 'name' => 'Pasanggrahan', 'type' => 'desa'],
        ['code' => '3603272007', 'name' => 'Solear', 'type' => 'desa'],
      ],
      // 36.03.10 - Sukadiri (8 Desa)
      '360310' => [
        ['code' => '3603102001', 'name' => 'Buaran Jati', 'type' => 'desa'],
        ['code' => '3603102002', 'name' => 'Gintung', 'type' => 'desa'],
        ['code' => '3603102003', 'name' => 'Karang Serang', 'type' => 'desa'],
        ['code' => '3603102004', 'name' => 'Kosambi', 'type' => 'desa'],
        ['code' => '3603102005', 'name' => 'Mekar Kondang', 'type' => 'desa'],
        ['code' => '3603102006', 'name' => 'Pekayon', 'type' => 'desa'],
        ['code' => '3603102007', 'name' => 'Rawa Kidang', 'type' => 'desa'],
        ['code' => '3603102008', 'name' => 'Sukadiri', 'type' => 'desa'],
      ],
      // 36.03.23 - Sukamulya (8 Desa)
      '360323' => [
        ['code' => '3603232001', 'name' => 'Benda', 'type' => 'desa'],
        ['code' => '3603232002', 'name' => 'Bunar', 'type' => 'desa'],
        ['code' => '3603232003', 'name' => 'Buniayu', 'type' => 'desa'],
        ['code' => '3603232004', 'name' => 'Kaliasin', 'type' => 'desa'],
        ['code' => '3603232005', 'name' => 'Kubang', 'type' => 'desa'],
        ['code' => '3603232006', 'name' => 'Merak', 'type' => 'desa'],
        ['code' => '3603232007', 'name' => 'Parahu', 'type' => 'desa'],
        ['code' => '3603232008', 'name' => 'Sukamulya', 'type' => 'desa'],
      ],
      // 36.03.13 - Teluknaga (13 Desa)
      '360313' => [
        ['code' => '3603132001', 'name' => 'Babakan Asem', 'type' => 'desa'],
        ['code' => '3603132002', 'name' => 'Bojong Renged', 'type' => 'desa'],
        ['code' => '3603132003', 'name' => 'Kampung Besar', 'type' => 'desa'],
        ['code' => '3603132004', 'name' => 'Kampung Melayu Barat', 'type' => 'desa'],
        ['code' => '3603132005', 'name' => 'Kampung Melayu Timur', 'type' => 'desa'],
        ['code' => '3603132006', 'name' => 'Keboncau', 'type' => 'desa'],
        ['code' => '3603132007', 'name' => 'Lemo', 'type' => 'desa'],
        ['code' => '3603132008', 'name' => 'Muara', 'type' => 'desa'],
        ['code' => '3603132009', 'name' => 'Pangkalan', 'type' => 'desa'],
        ['code' => '3603132010', 'name' => 'Tanjung Burung', 'type' => 'desa'],
        ['code' => '3603132011', 'name' => 'Tanjung Pasir', 'type' => 'desa'],
        ['code' => '3603132012', 'name' => 'Tegal Angus', 'type' => 'desa'],
        ['code' => '3603132013', 'name' => 'Teluknaga', 'type' => 'desa'],
      ],
      // 36.03.03 - Tigaraksa (2 Kelurahan, 12 Desa)
      '360303' => [
        ['code' => '3603031001', 'name' => 'Kadu Agung', 'type' => 'kelurahan'],
        ['code' => '3603031002', 'name' => 'Tigaraksa', 'type' => 'kelurahan'],
        ['code' => '3603032001', 'name' => 'Bantar Panjang', 'type' => 'desa'],
        ['code' => '3603032002', 'name' => 'Cileles', 'type' => 'desa'],
        ['code' => '3603032003', 'name' => 'Cisereh', 'type' => 'desa'],
        ['code' => '3603032004', 'name' => 'Margasari', 'type' => 'desa'],
        ['code' => '3603032005', 'name' => 'Matagara', 'type' => 'desa'],
        ['code' => '3603032006', 'name' => 'Pasir Bolang', 'type' => 'desa'],
        ['code' => '3603032007', 'name' => 'Pasir Nangka', 'type' => 'desa'],
        ['code' => '3603032008', 'name' => 'Pematang', 'type' => 'desa'],
        ['code' => '3603032009', 'name' => 'Pete', 'type' => 'desa'],
        ['code' => '3603032010', 'name' => 'Sodong', 'type' => 'desa'],
        ['code' => '3603032011', 'name' => 'Tapos', 'type' => 'desa'],
        ['code' => '3603032012', 'name' => 'Tegalsari', 'type' => 'desa'],
      ],
    ];

    $totalVillages = 0;
    $processedDistricts = 0;

    foreach ($villagesData as $districtCode => $villages) {
      $district = $tangerangDistricts->get($districtCode);

      if (!$district) {
        $this->command->warn("District dengan code {$districtCode} tidak ditemukan. Skip.");
        continue;
      }

      $processedDistricts++;

      foreach ($villages as $village) {
        // Format nama dengan prefix Kelurahan/Desa
        $villageName = $village['type'] === 'kelurahan'
          ? 'Kelurahan ' . $village['name']
          : 'Desa ' . $village['name'];

        Village::updateOrCreate(
          [
            'code' => $village['code'],
            'district_id' => $district->id
          ],
          ['name' => $villageName]
        );
        $totalVillages++;
      }
    }

    $this->command->info("✅ Village seeder selesai!");
    $this->command->info("📊 Total kecamatan diproses: {$processedDistricts}/" . $tangerangDistricts->count());
    $this->command->info("📊 Total desa/kelurahan: {$totalVillages}");
  }
}
