<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\CourierEducationContents\CourierEducationContentResource;
use App\Filament\Resources\CourierEducationContents\Pages\CreateCourierEducationContent;
use App\Models\Cooperative;
use App\Models\Courier;
use App\Models\CourierEducationContent;
use App\Models\User;
use Database\Seeders\PembinaRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createPembina(): User
{
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    return $pembina;
}

function createCourierForCooperative(string $suffix, CooperativeType $type): User
{
    $cooperative = Cooperative::create([
        'name' => 'Koperasi '.$suffix,
        'slug' => 'koperasi-edukasi-'.$suffix,
        'status' => 'active',
        'type' => $type,
    ]);

    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    Courier::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $user->id,
        'code' => 'CR-EDU-'.$suffix,
        'name' => 'Kurir '.$suffix,
        'nik' => '32010101010'.str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT),
        'phone' => '0812'.random_int(10000000, 99999999),
        'vehicle_type' => 'motorcycle',
        'vehicle_number' => 'B'.random_int(1000, 9999).'XYZ',
        'ktp' => 'couriers/ktp/test.jpg',
        'is_available' => true,
        'is_active' => true,
    ]);

    return $user;
}

it('memberi pembina izin mengelola pusat edukasi kurir', function (): void {
    $pembina = createPembina();

    expect($pembina->can('viewAny', CourierEducationContent::class))->toBeTrue()
        ->and($pembina->can('create', CourierEducationContent::class))->toBeTrue();
});

it('pembina membuat konten edukasi global dari panel dinas', function (): void {
    $pembina = createPembina();

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($pembina);

    $this->get(CourierEducationContentResource::getUrl('index', panel: 'superadmin'))->assertOk();

    Livewire::test(CreateCourierEducationContent::class)
        ->fillForm([
            'title' => 'Keselamatan Berkendara',
            'description' => 'Panduan singkat',
            'content' => '<p>Selalu pakai helm.</p>',
            'status' => CourierEducationContent::STATUS_PUBLISHED,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $content = CourierEducationContent::query()->sole();

    expect($content->slug)->toBe('keselamatan-berkendara')
        ->and($content->author_id)->toBe($pembina->id)
        ->and($content->published_at)->not->toBeNull();
});

it('konten edukasi tampil untuk kurir dari semua koperasi', function (): void {
    $author = User::factory()->dinas()->create();

    $published = CourierEducationContent::create([
        'author_id' => $author->id,
        'title' => 'Tips Antar Paket',
        'content' => 'Isi konten',
        'status' => CourierEducationContent::STATUS_PUBLISHED,
        'published_at' => now(),
    ]);

    CourierEducationContent::create([
        'author_id' => $author->id,
        'title' => 'Masih Draft',
        'content' => 'Isi konten',
        'status' => CourierEducationContent::STATUS_DRAFT,
    ]);

    foreach ([
        createCourierForCooperative('a', CooperativeType::KDKMP),
        createCourierForCooperative('b', CooperativeType::Umum),
    ] as $courierUser) {
        $this->actingAs($courierUser)
            ->getJson('/api/courier/education-contents')
            ->assertSuccessful()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.education_contents.0.id', $published->id);

        $this->actingAs($courierUser)
            ->getJson('/api/courier/education-contents/'.$published->id)
            ->assertSuccessful()
            ->assertJsonPath('data.slug', 'tips-antar-paket');
    }
});

it('membuat slug unik secara global', function (): void {
    $author = User::factory()->dinas()->create();

    $first = CourierEducationContent::create([
        'author_id' => $author->id,
        'title' => 'Panduan COD',
        'content' => 'Isi',
    ]);

    $second = CourierEducationContent::create([
        'author_id' => $author->id,
        'title' => 'Panduan COD',
        'content' => 'Isi',
    ]);

    expect($first->slug)->toBe('panduan-cod')
        ->and($second->slug)->toBe('panduan-cod-1');
});
