<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Courier;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    Storage::fake('s3');

    $cooperative = fn (): Cooperative => Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-dok-'.uniqid(),
        'name' => 'Koperasi Dokumen',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $this->cooperative = $cooperative();
    $this->other = $cooperative();
    $this->user = fn (Cooperative $at): User => User::factory()->create([
        'cooperative_id' => $at->id,
        'status' => User::STATUS_APPROVED,
    ]);
    $this->manager = function (Cooperative $at): User {
        $user = ($this->user)($at);
        setPermissionsTeamId($at->id);
        $user->assignRole(Role::findOrCreate('pengurus', 'web'));
        setPermissionsTeamId(null);

        return $user;
    };

    $this->owner = ($this->user)($this->cooperative);
    $member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->owner->id,
        'full_name' => 'Pemilik',
        'membership_status' => 'pending',
    ]);
    MemberDocument::create(['member_id' => $member->id, 'document_type' => 'ktp', 'file_path' => 'members/documents/ktp.png']);
    Courier::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->owner->id,
        'code' => 'KUR-DOK',
        'nik' => '3201234567890066',
        'name' => 'Pemilik',
        'phone' => '081200000000',
        'vehicle_type' => 'motorcycle',
        'vehicle_number' => 'B 1 DOK',
        'ktp' => 'couriers/ktp/ktp.png',
    ]);

    foreach (['members/documents/ktp.png', 'couriers/ktp/ktp.png', 'members/documents/tanpa-data.png'] as $key) {
        Storage::disk('s3')->put($key, "\x89PNG\r\n\x1a\n");
    }
});

dataset('dokumen identitas', ['members/documents/ktp.png', 'couriers/ktp/ktp.png']);

it('menutup dokumen identitas dari yang tidak berhak', function (string $key): void {
    $this->get('/media/'.$key)->assertNotFound();
    $this->get('/media/products/..%2F'.$key)->assertNotFound();

    $this->actingAs(($this->user)($this->cooperative))->get('/media/'.$key)->assertNotFound();
    $this->actingAs(($this->manager)($this->other))->get('/media/'.$key)->assertNotFound();
})->with('dokumen identitas');

it('membuka dokumen untuk pemilik dan pengurus koperasinya tanpa cache publik', function (string $key): void {
    foreach ([$this->owner, ($this->manager)($this->cooperative)] as $user) {
        $response = $this->actingAs($user)->get('/media/'.$key)->assertOk();

        expect($response->headers->get('Cache-Control'))->toContain('private')->not->toContain('public');
    }
})->with('dokumen identitas');

it('membuka dokumen untuk aplikasi yang mengirim token', function (): void {
    $token = $this->owner->createToken('app')->plainTextToken;

    $this->withToken($token)->get('/media/members/documents/ktp.png')->assertOk();
});

it('tidak membuka berkas identitas yang tidak tercatat', function (): void {
    $this->actingAs(($this->manager)($this->cooperative))
        ->get('/media/members/documents/tanpa-data.png')
        ->assertNotFound();
});
