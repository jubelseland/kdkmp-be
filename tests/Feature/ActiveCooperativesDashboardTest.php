<?php

use App\Enums\CooperativeType;
use App\Filament\Superadmin\Pages\ActiveCooperativesDashboard as KdkmpActiveCooperativesDashboard;
use App\Filament\Superadmin\Widgets\TopMembersCooperativesChart as KdkmpTopMembersChart;
use App\Filament\SuperadminUmum\Widgets\TopMembersCooperativesChart as UmumTopMembersChart;
use App\Models\Cooperative;
use App\Models\District;
use App\Models\Member;
use App\Models\Province;
use App\Models\Regency;
use App\Models\User;
use App\Models\Village;
use App\Support\CooperativeActivityRanking;
use Filament\Facades\Filament;
use Livewire\Livewire;

it('membatasi chart anggota superadmin ke tipe kdkmp dan umum ke tipe umum', function (): void {
    $kdkmpProperty = new ReflectionProperty(KdkmpTopMembersChart::class, 'cooperativeType');
    $kdkmpProperty->setAccessible(true);
    $umumProperty = new ReflectionProperty(UmumTopMembersChart::class, 'cooperativeType');
    $umumProperty->setAccessible(true);

    expect($kdkmpProperty->getValue(new KdkmpTopMembersChart))->toBe(CooperativeType::KDKMP)
        ->and($umumProperty->getValue(new UmumTopMembersChart))->toBe(CooperativeType::Umum);
});

it('menampilkan dashboard koperasi teraktif di panel superadmin', function (): void {
    $user = User::factory()->create(['cooperative_id' => null]);

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($user);

    Livewire::test(KdkmpActiveCooperativesDashboard::class)
        ->assertSuccessful()
        ->assertSee('Monitoring Koperasi Teraktif')
        ->assertSee('Kecamatan')
        ->assertSee('Top 10 Anggota Aktif')
        ->assertSee('Top 10 Simpanan')
        ->assertSee('Top 10 Pinjaman')
        ->assertSee('Top 10 Omset POS')
        ->assertSee('Top 10 Omset Marketplace');
});

it('memfilter ranking dashboard berdasarkan kecamatan', function (): void {
    $suffix = uniqid();
    $code = substr(preg_replace('/\D/', '', md5($suffix)).'000000', 0, 6);
    $province = Province::create(['code' => substr($code, 0, 2), 'name' => 'Provinsi Filter '.$suffix]);
    $regency = Regency::create([
        'code' => substr($code, 0, 4),
        'name' => 'Kabupaten Filter '.$suffix,
        'province_id' => $province->id,
    ]);
    $districtIn = District::create([
        'code' => $code.'1',
        'name' => 'Kecamatan Dalam '.$suffix,
        'regency_id' => $regency->id,
    ]);
    $districtOut = District::create([
        'code' => $code.'2',
        'name' => 'Kecamatan Luar '.$suffix,
        'regency_id' => $regency->id,
    ]);
    $villageIn = Village::create([
        'code' => $code.'101',
        'name' => 'Desa Dalam '.$suffix,
        'district_id' => $districtIn->id,
    ]);
    $villageOut = Village::create([
        'code' => $code.'201',
        'name' => 'Desa Luar '.$suffix,
        'district_id' => $districtOut->id,
    ]);

    $inDistrict = Cooperative::create([
        'name' => 'Koperasi Dalam Kecamatan '.$suffix,
        'slug' => 'dalam-kec-'.$suffix,
        'village_id' => $villageIn->id,
        'nik' => '63'.str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT),
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);
    $outDistrict = Cooperative::create([
        'name' => 'Koperasi Luar Kecamatan '.$suffix,
        'slug' => 'luar-kec-'.$suffix,
        'village_id' => $villageOut->id,
        'nik' => '63'.str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT),
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    Member::create([
        'cooperative_id' => $inDistrict->id,
        'full_name' => 'Anggota Dalam',
        'member_number' => 'IN-'.$suffix,
        'membership_status' => 'active',
        'phone' => '0811',
    ]);
    Member::create([
        'cooperative_id' => $outDistrict->id,
        'full_name' => 'Anggota Luar',
        'member_number' => 'OUT-'.$suffix,
        'membership_status' => 'active',
        'phone' => '0812',
    ]);

    $user = User::factory()->create(['cooperative_id' => null]);

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($user);

    Livewire::test(KdkmpActiveCooperativesDashboard::class)
        ->assertSuccessful()
        ->set('filters', ['district_id' => $districtIn->id])
        ->assertSet('filters.district_id', $districtIn->id);

    $ranking = app(CooperativeActivityRanking::class)
        ->topByActiveMembers(CooperativeType::KDKMP, $districtIn->id);

    expect($ranking->pluck('id')->all())->toBe([$inDistrict->id]);
});

it('menampilkan nama koperasi lengkap pada label chart tanpa dipotong', function (): void {
    $suffix = uniqid();
    $fullName = 'KOPERASI DESA MERAH PUTIH PAKEMAN SEJAHTERA '.$suffix;

    $cooperative = Cooperative::create([
        'name' => $fullName,
        'slug' => 'koperasi-chart-label-'.$suffix,
        'village_id' => null,
        'nik' => '63'.str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT),
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Chart',
        'member_number' => 'CHART-'.$suffix,
        'membership_status' => 'active',
        'phone' => '0812',
    ]);

    $chart = new KdkmpTopMembersChart;
    $getData = new ReflectionMethod($chart, 'getData');
    $getData->setAccessible(true);
    $data = $getData->invoke($chart);

    $labels = collect($data['labels'])->map(function (array|string $label): string {
        return is_array($label) ? implode(' ', $label) : $label;
    });

    expect($labels->contains($fullName))->toBeTrue()
        ->and($labels->contains(fn (string $label): bool => str_contains($label, '…')))->toBeFalse();
});
