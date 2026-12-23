<?php

use App\Contracts\SimkopdesHttpClientInterface;
use App\Enums\CooperativeType;
use App\Filament\Resources\Members\Pages\ListMembers;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;
use App\Services\Simkopdes\SimkopdesMemberPullService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'simkopdes.enabled' => true,
        'simkopdes.secret_key' => '1a2b3c4d5e6f7g8h9i0j1k2l3m4n5o6p',
        'simkopdes.secret_key_iv' => '1234567890abcdef',
    ]);

    $this->cooperative = Cooperative::create([
        'village_id' => null, 'slug' => 'koperasi-tarik-'.uniqid(), 'nik' => '12345678901', 'name' => 'Koperasi Tarik',
        'type' => CooperativeType::KDKMP->value, 'status' => 'active', 'simkopdes_partnership_verified_at' => now(),
    ]);

    Member::create([
        'cooperative_id' => $this->cooperative->id, 'member_number' => 'M-OLD', 'nik' => '3201000000000001',
        'full_name' => 'Nama Lama', 'gender' => 'male', 'phone' => '0800', 'membership_status' => 'active',
    ]);

    $client = Mockery::mock(SimkopdesHttpClientInterface::class);
    $client->shouldReceive('send')->once()->andReturn(['status' => 200, 'json' => ['data' => ['anggota' => [
        ['nik' => '3201000000000001', 'nama' => 'NAMA DARI PUSAT', 'jenis_kelamin' => 'LAKI-LAKI', 'phone' => '6281200000001'],
        ['nik' => '3201000000000002', 'nama' => 'ANGGOTA BARU', 'jenis_kelamin' => 'PEREMPUAN', 'phone' => '+62812-0000-0002'],
        ['nik' => '123', 'nama' => 'NIK RUSAK'],
    ]]]]);
    app()->instance(SimkopdesHttpClientInterface::class, $client);
});

it('hanya menambah anggota baru dan tidak mengubah yang sudah ada', function (): void {
    $service = app(SimkopdesMemberPullService::class);

    expect($service->preview($this->cooperative))->toMatchArray(['existing' => 1, 'invalid' => 1]);

    $result = $service->import($this->cooperative);
    $new = Member::query()->where('nik', '3201000000000002')->sole();

    expect($result)->toBe(['created' => 1, 'existing' => 1, 'invalid' => 1, 'failed' => 0])
        ->and($new->phone)->toBe('6281200000002')
        ->and($new->gender)->toBe('female')
        ->and($new->membership_status)->toBe('active')
        ->and(Member::query()->where('nik', '3201000000000001')->sole()->full_name)->toBe('Nama Lama');
});

it('menyimpan lewat tombol di halaman anggota setelah konfirmasi', function (): void {
    Gate::before(fn (): bool => true);
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));

    Livewire::test(ListMembers::class)
        ->mountAction('pullSimkopdesMembers')
        ->assertMountedActionModalSee('1 anggota baru akan ditambahkan')
        ->callMountedAction()
        ->assertNotified('1 anggota ditambahkan');

    expect(Member::query()->where('cooperative_id', $this->cooperative->id)->count())->toBe(2);
});
