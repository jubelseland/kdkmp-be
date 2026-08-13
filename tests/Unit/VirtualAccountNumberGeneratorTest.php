<?php

use App\Models\Member;
use App\Support\VirtualAccountNumberGenerator;
use Tests\TestCase;

uses(TestCase::class);

it('membangun VA utama 17 digit dari members.id', function (): void {
    $member = new Member;
    $member->id = 42;

    $result = VirtualAccountNumberGenerator::primaryForMember($member, '6436');

    expect($result['partner_service_id'])->toBe('96436')
        ->and($result['customer_no'])->toBe('000000000042')
        ->and($result['virtual_account_no'])->toBe('96436000000000042')
        ->and(strlen($result['virtual_account_no']))->toBe(17)
        ->and($result['va_strategy'])->toBe('primary');
});

it('menghasilkan VA utama yang stabil untuk member yang sama', function (): void {
    $member = new Member;
    $member->id = 7;

    $first = VirtualAccountNumberGenerator::primaryForMember($member, '6436');
    $second = VirtualAccountNumberGenerator::forMember($member, '6436');

    expect($first)->toBe($second);
});

it('membangun VA dinamis dari sequence dengan namespace 8', function (): void {
    $result = VirtualAccountNumberGenerator::dynamicFromSequence(1, '6663');

    expect($result['partner_service_id'])->toBe('96663')
        ->and($result['customer_no'])->toBe('800000000001')
        ->and($result['virtual_account_no'])->toBe('96663800000000001')
        ->and(strlen($result['virtual_account_no']))->toBe(17)
        ->and($result['va_strategy'])->toBe('dynamic');
});
