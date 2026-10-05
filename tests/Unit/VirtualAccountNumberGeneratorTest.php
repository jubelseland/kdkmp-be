<?php

use App\Models\Member;
use App\Support\VirtualAccountNumberGenerator;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

it('membangun VA utama dari member_number 12 digit', function (string $memberNumber): void {
    $member = new Member;
    $member->id = 42;
    $member->member_number = $memberNumber;

    $result = VirtualAccountNumberGenerator::primaryForMember($member, '6436');

    expect($result['partner_service_id'])->toBe('96436')
        ->and($result['customer_no'])->toBe($memberNumber)
        ->and($result['virtual_account_no'])->toBe('96436'.$memberNumber)
        ->and(strlen($result['virtual_account_no']))->toBe(17)
        ->and($result['va_strategy'])->toBe(VirtualAccountNumberGenerator::STRATEGY_PRIMARY);
})->with([
    'koperasi dengan desa' => ['272003260111'],
    'koperasi tanpa desa' => ['900123260005'],
]);

it('tidak memberi VA utama untuk anggota tanpa member_number 12 digit', function (?string $memberNumber): void {
    $member = new Member;
    $member->id = 42;
    $member->member_number = $memberNumber;

    expect(VirtualAccountNumberGenerator::hasPrimary($member))->toBeFalse()
        ->and(fn () => VirtualAccountNumberGenerator::primaryForMember($member, '6436'))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'kosong' => [null],
    'format lama' => ['KMP.27.2003.26.0111'],
    'kecamatan 00' => ['002003260111'],
    'diawali 8' => ['826100548217'],
]);

it('menghasilkan VA utama yang stabil untuk member yang sama', function (): void {
    $member = new Member;
    $member->member_number = '272003260111';

    $first = VirtualAccountNumberGenerator::primaryForMember($member, '6436');
    $second = VirtualAccountNumberGenerator::forMember($member, '6436');

    expect($first)->toBe($second);
});

it('membangun kandidat VA dinamis dari tanggal WIB dan 5 digit acak', function (): void {
    $date = CarbonImmutable::parse('2026-10-04 18:30:00', 'UTC');

    $result = VirtualAccountNumberGenerator::dynamicCandidate($date, '6663');

    expect($result['partner_service_id'])->toBe('96663')
        ->and($result['customer_no'])->toMatch('/^8261005[1-9]\d{4}$/')
        ->and($result['virtual_account_no'])->toBe('96663'.$result['customer_no'])
        ->and(strlen($result['virtual_account_no']))->toBe(17)
        ->and($result['va_strategy'])->toBe(VirtualAccountNumberGenerator::STRATEGY_DYNAMIC);
});
