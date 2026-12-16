<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-login-'.uniqid(),
        'name' => 'Koperasi Login',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'email' => 'budi@example.com',
        'phone' => '6281234567890',
        'password' => Hash::make('PasswordLama123!'),
    ]);
    Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Budi',
        'member_number' => 'AG-0001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);
});

it('menerima email, nomor HP dalam berbagai format, atau nomor anggota', function (array $identifier): void {
    $this->postJson('/api/auth/login', [...$identifier, 'password' => 'PasswordLama123!'])
        ->assertSuccessful()
        ->assertJsonPath('data.user.id', $this->user->id)
        ->assertJsonPath('data.user.phone', '6281234567890');
})->with([
    'kolom email lama' => [['email' => 'budi@example.com']],
    'email' => [['login' => 'budi@example.com']],
    'HP 08' => [['login' => '081234567890']],
    'HP +62' => [['login' => '+62 812-3456-7890']],
    'nomor anggota' => [['login' => 'AG-0001']],
]);

it('menolak password salah untuk identitas apa pun', function (string $login): void {
    $this->postJson('/api/auth/login', ['login' => $login, 'password' => 'salah'])
        ->assertUnauthorized();
})->with(['budi@example.com', '081234567890', 'AG-0001', 'tidak-ada']);

it('membatasi percobaan per identitas walau IP berganti', function (): void {
    foreach (range(1, 5) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
            ->postJson('/api/auth/login', ['login' => '081234567890', 'password' => 'salah'])
            ->assertUnauthorized();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
        ->postJson('/api/auth/login', ['login' => '+6281234567890', 'password' => 'salah'])
        ->assertTooManyRequests();
});

it('mendaftar dengan nomor HP tanpa email', function (): void {
    config()->set('auth.phone_verification', false);

    $this->postJson('/api/auth/register', [
        'name' => 'Tanpa Email',
        'phone' => '0813 0000 1111',
        'password' => 'PasswordBaru123!',
        'password_confirmation' => 'PasswordBaru123!',
        'cooperative_id' => $this->cooperative->id,
    ])
        ->assertCreated()
        ->assertJsonPath('data.phone', '6281300001111')
        ->assertJsonPath('data.email', null);
});

it('menolak daftar tanpa nomor HP atau dengan nomor yang sudah dipakai', function (?string $phone): void {
    $this->postJson('/api/auth/register', [
        'name' => 'Ganda',
        'phone' => $phone,
        'password' => 'PasswordBaru123!',
        'password_confirmation' => 'PasswordBaru123!',
        'cooperative_id' => $this->cooperative->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('phone');
})->with([null, '123', '+62 812 3456 7890']);

it('mengganti nomor HP hanya dengan password', function (): void {
    config()->set('auth.phone_verification', false);

    $this->actingAs($this->user)
        ->putJson('/api/auth/phone', ['phone' => '081399998888', 'current_password' => 'salah'])
        ->assertUnprocessable();

    $this->actingAs($this->user)
        ->putJson('/api/auth/phone', ['phone' => '081399998888', 'current_password' => 'PasswordLama123!'])
        ->assertSuccessful()
        ->assertJsonPath('data.phone', '6281399998888');
});

it('mengisi nomor HP akun dari data anggota bila masih kosong dan belum dipakai', function (): void {
    $free = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $taken = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    foreach ([[$free, '081500000001'], [$taken, '081234567890']] as [$user, $phone]) {
        Member::create([
            'cooperative_id' => $this->cooperative->id,
            'user_id' => $user->id,
            'full_name' => 'Anggota '.$user->id,
            'membership_status' => 'active',
            'phone' => $phone,
        ]);
    }

    expect($free->fresh()->phone)->toBe('6281500000001')
        ->and($taken->fresh()->phone)->toBeNull();
});

it('mengisi nomor HP data lama dan melewati nomor yang dipakai lebih dari satu akun', function (): void {
    $users = User::factory()->count(3)->create(['cooperative_id' => $this->cooperative->id]);

    foreach (['081600000001', '081700000001', '+6281700000001'] as $i => $phone) {
        Member::withoutEvents(fn () => Member::create([
            'cooperative_id' => $this->cooperative->id,
            'user_id' => $users[$i]->id,
            'full_name' => 'Lama '.$i,
            'membership_status' => 'active',
            'phone' => $phone,
        ]));
    }

    (require database_path('migrations/2026_12_16_000002_backfill_user_phones.php'))->up();

    expect($users->map(fn (User $user) => $user->fresh()->phone)->all())->toBe(['6281600000001', null, null]);
});
