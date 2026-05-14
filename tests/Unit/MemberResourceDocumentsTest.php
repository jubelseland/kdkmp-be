<?php

use App\Http\Resources\Auth\MemberResource;
use App\Models\Member;
use App\Models\MemberDocument;
use Illuminate\Support\Collection;
use Tests\TestCase;

uses(TestCase::class);

it('menyertakan ktp_photo dan selfie_photo saat relasi documents dimuat', function (): void {
    $member = new Member([
        'id' => 1,
        'nik' => '1234567890123456',
        'full_name' => 'Test',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '0812',
        'membership_status' => 'pending',
    ]);

    $member->setRelation('documents', new Collection([
        new MemberDocument(['document_type' => 'ktp', 'file_path' => 'members/documents/ktp1.jpg']),
        new MemberDocument(['document_type' => 'selfie_photo', 'file_path' => 'members/documents/self1.jpg']),
    ]));

    $data = (new MemberResource($member))->resolve();

    expect($data['ktp_photo'])->toBe('members/documents/ktp1.jpg')
        ->and($data['selfie_photo'])->toBe('members/documents/self1.jpg');
});

it('tidak menyertakan ktp_photo dan selfie_photo saat documents tidak dimuat', function (): void {
    $member = new Member([
        'id' => 1,
        'nik' => '1234567890123456',
        'full_name' => 'Test',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '0812',
        'membership_status' => 'pending',
    ]);

    $data = (new MemberResource($member))->resolve();

    expect($data)->not->toHaveKey('ktp_photo')
        ->and($data)->not->toHaveKey('selfie_photo');
});
