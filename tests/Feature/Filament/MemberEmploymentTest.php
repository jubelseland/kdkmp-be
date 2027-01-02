<?php

use App\Enums\CooperativeType;
use App\Enums\EmploymentStatus;
use App\Filament\Resources\Agencies\Pages\ManageAgencies;
use App\Filament\Resources\Members\Pages\CreateMember;
use App\Filament\Resources\Members\Pages\EditMember;
use App\Filament\Resources\Members\Pages\ListMembers;
use App\Filament\Resources\Members\Pages\ViewMember;
use App\Models\Agency;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberEmployment;
use App\Models\User;
use App\Services\Employment\MemberEmploymentService;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

const NIP_UJI = '198501012010011001';

function employeeCooperative(string $name, bool $enabled = true): Cooperative
{
    $cooperative = Cooperative::query()->create(['name' => $name, 'type' => CooperativeType::Umum, 'status' => 'active']);
    $cooperative->forceFill(['employee_features_enabled' => $enabled])->save();

    return $cooperative;
}

function employeeMember(Cooperative $cooperative, string $name, ?array $employment = null): Member
{
    $member = Member::query()->create([
        'cooperative_id' => $cooperative->id,
        'nik' => fake()->unique()->numerify('################'),
        'full_name' => $name,
        'gender' => 'male',
        'address' => 'Alamat uji',
        'phone' => '0812'.fake()->unique()->numerify('########'),
        'membership_status' => 'active',
        'join_date' => '2026-01-01',
    ]);
    app(MemberEmploymentService::class)->save($member, $employment);

    return $member;
}

/** @return array<string, mixed> */
function memberInput(array $employment = []): array
{
    return [
        'nik' => '3120990009898994',
        'full_name' => 'Anggota Baru',
        'phone' => '081234567890',
        'gender' => 'male',
        'address' => 'Jl. Uji',
        'join_date' => '2026-08-01',
        ...collect($employment)->mapWithKeys(fn (mixed $value, string $key): array => ["employment.{$key}" => $value])->all(),
    ];
}

beforeEach(function () {
    Gate::before(fn (): bool => true);

    $this->cooperative = employeeCooperative('Koperasi Pegawai');
    $this->agency = Agency::factory()->for($this->cooperative)->create(['name' => 'Dinas Pendidikan']);

    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id, 'status' => User::STATUS_APPROVED]));
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
});

it('saves employment data with a new member', function () {
    Livewire::test(CreateMember::class)
        ->fillForm(memberInput(['status' => 'pns']))
        ->fillForm(['employment.agency_id' => $this->agency->id, 'employment.nip' => '19850101 201001 1 001', 'employment.grade' => 'III/a'])
        ->call('create')
        ->assertHasNoFormErrors();

    $employment = Member::query()->sole()->employment;
    expect($employment->status)->toBe(EmploymentStatus::Pns)
        ->and($employment->agency_id)->toBe($this->agency->id)
        ->and($employment->nip)->toBe(NIP_UJI)
        ->and($employment->grade)->toBe('III/a');
});

it('requires a valid NIP for PNS and PPPK but not for non-ASN', function () {
    Livewire::test(CreateMember::class)
        ->fillForm(memberInput())
        ->call('create')
        ->assertHasFormErrors(['employment.status' => 'required'])
        ->fillForm(['employment.status' => 'pppk'])
        ->call('create')
        ->assertHasFormErrors(['employment.nip' => 'required', 'employment.agency_id' => 'required'])
        ->fillForm(['employment.nip' => '12345'])
        ->call('create')
        ->assertHasFormErrors(['employment.nip']);

    expect(Member::query()->count())->toBe(0);

    Livewire::test(CreateMember::class)
        ->fillForm(memberInput(['status' => 'non_asn', 'agency_id' => $this->agency->id]))
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Member::query()->sole()->employment->nip)->toBeNull();
});

it('rejects a NIP already used in the cooperative and an agency of another cooperative', function () {
    employeeMember($this->cooperative, 'Anggota Lama', ['status' => 'pns', 'agency_id' => $this->agency->id, 'nip' => NIP_UJI]);
    $foreign = Agency::factory()->for(employeeCooperative('Koperasi Lain'))->create();

    Livewire::test(CreateMember::class)
        ->fillForm(memberInput(['status' => 'pns', 'agency_id' => $foreign->id, 'nip' => NIP_UJI]))
        ->call('create')
        ->assertHasFormErrors(['employment.nip', 'employment.agency_id']);

    $member = employeeMember($this->cooperative, 'Anggota Lain');
    expect(fn () => app(MemberEmploymentService::class)->save($member, ['status' => 'non_asn', 'agency_id' => $foreign->id]))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(MemberEmploymentService::class)->save($member, ['status' => 'pns', 'agency_id' => $this->agency->id, 'nip' => NIP_UJI]))
        ->toThrow(ValidationException::class);
});

it('edits employment data, and drops a grade that does not fit the new status', function () {
    $member = employeeMember($this->cooperative, 'Anggota', ['status' => 'pns', 'agency_id' => $this->agency->id, 'nip' => NIP_UJI, 'grade' => 'III/a']);

    // OPD yang dinonaktifkan tetap sah untuk anggota lamanya.
    $this->agency->update(['is_active' => false]);

    Livewire::test(EditMember::class, ['record' => $member->id])
        ->assertFormSet(['employment.status' => 'pns', 'employment.nip' => NIP_UJI, 'employment.grade' => 'III/a'])
        ->fillForm(['employment.status' => 'pppk'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($member->employment()->sole())
        ->status->toBe(EmploymentStatus::Pppk)
        ->grade->toBeNull()
        ->agency_id->toBe($this->agency->id);
});

it('still lets an older member be edited before the employment data is known', function () {
    $member = employeeMember($this->cooperative, 'Anggota Lama');

    Livewire::test(EditMember::class, ['record' => $member->id])
        ->fillForm(['full_name' => 'Nama Baru'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($member->refresh()->full_name)->toBe('Nama Baru')
        ->and(MemberEmployment::query()->count())->toBe(0);
});

it('hides and keeps the data when the features are off', function () {
    $member = employeeMember($this->cooperative, 'Anggota', ['status' => 'pns', 'agency_id' => $this->agency->id, 'nip' => NIP_UJI]);
    $this->cooperative->forceFill(['employee_features_enabled' => false])->save();

    Livewire::test(EditMember::class, ['record' => $member->id])
        ->assertDontSee('Data Kepegawaian')
        ->fillForm(['full_name' => 'Nama Baru'])
        ->call('save')
        ->assertHasNoFormErrors();
    Livewire::test(ViewMember::class, ['record' => $member->id])->assertDontSee('Data Kepegawaian');
    Livewire::test(ListMembers::class)->assertTableColumnHidden('employment.agency.name');

    expect($member->employment()->sole()->nip)->toBe(NIP_UJI);

    Livewire::test(CreateMember::class)->fillForm(memberInput())->call('create')->assertHasNoFormErrors();
});

it('shows, searches, and filters members by employment', function () {
    $asn = employeeMember($this->cooperative, 'Budi', ['status' => 'pns', 'agency_id' => $this->agency->id, 'nip' => NIP_UJI]);
    $other = Agency::factory()->for($this->cooperative)->create(['name' => 'Dinas Sosial']);
    $nonAsn = employeeMember($this->cooperative, 'Siti', ['status' => 'non_asn', 'agency_id' => $other->id]);

    Livewire::test(ViewMember::class, ['record' => $asn->id])->assertSee(['Data Kepegawaian', 'Dinas Pendidikan', NIP_UJI]);

    Livewire::test(ListMembers::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$asn, $nonAsn])
        ->searchTable(NIP_UJI)
        ->assertCanSeeTableRecords([$asn])
        ->assertCanNotSeeTableRecords([$nonAsn])
        ->searchTable('')
        ->filterTable('agency', $other->id)
        ->assertCanSeeTableRecords([$nonAsn])
        ->assertCanNotSeeTableRecords([$asn])
        ->resetTableFilters()
        ->filterTable('employment_status', 'pns')
        ->assertCanSeeTableRecords([$asn])
        ->assertCanNotSeeTableRecords([$nonAsn]);
});

it('does not delete an agency that still has members', function () {
    employeeMember($this->cooperative, 'Anggota', ['status' => 'non_asn', 'agency_id' => $this->agency->id]);

    Livewire::test(ManageAgencies::class)
        ->callAction(TestAction::make(DeleteAction::class)->table($this->agency))
        ->assertNotified('OPD belum bisa dihapus');

    expect($this->agency->fresh())->not->toBeNull();
});

it('keeps the retirement date when a member retires, without requiring an agency', function () {
    $member = employeeMember($this->cooperative, 'Anggota', [
        'status' => 'pns', 'agency_id' => $this->agency->id, 'nip' => NIP_UJI, 'grade' => 'III/a', 'service_end_date' => '2027-06-01',
    ]);

    Livewire::test(EditMember::class, ['record' => $member->id])
        ->fillForm(['employment.status' => 'retired'])
        ->fillForm(['employment.agency_id' => null, 'employment.nip' => '123'])
        ->call('save')
        ->assertHasFormErrors(['employment.nip'])
        ->fillForm(['employment.nip' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($member->employment()->sole())
        ->status->toBe(EmploymentStatus::Retired)
        ->agency_id->toBeNull()
        ->grade->toBeNull()
        ->service_end_date->toDateString()->toBe('2027-06-01');

    Livewire::test(ViewMember::class, ['record' => $member->id])->assertSee(['Pensiunan', 'Tanggal Pensiun']);
    Livewire::test(ListMembers::class)->loadTable()
        ->assertCanSeeTableRecords([$member])
        ->assertSeeHtmlInOrder(['fi-ta-placeholder', 'Pensiunan']);
});
