<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Filament\Superadmin\Resources\RatMeetings\Pages\ListRatMeetings;
use App\Filament\Superadmin\Resources\RatMeetings\Pages\ViewRatMeeting;
use App\Filament\Superadmin\Resources\RatMeetings\RatMeetingResource;
use App\Models\Cooperative;
use App\Models\RatMeeting;
use App\Models\User;
use App\Support\PermissionTeam;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('superadmin'));

    $this->cooperative = Cooperative::create([
        'name' => 'KDKMP Uji Dinas', 'slug' => 'kdkmp-uji-dinas-'.uniqid(), 'status' => 'active', 'type' => CooperativeType::KDKMP,
    ]);

    $this->meeting = function (string $status, string $title): RatMeeting {
        $meeting = RatMeeting::create([
            'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'luar_biasa',
            'mode' => 'tatap_muka', 'title' => $title, 'scheduled_at' => '2027-03-15 09:00:00',
        ]);
        RatMeeting::whereKey($meeting->id)->update(['status' => $status, 'chairperson_name' => 'Budi', 'secretary_name' => 'Siti', 'ratified_at' => $status === 'ratified' ? now() : null]);

        return $meeting->fresh();
    };

    $this->userWith = function (Affiliation $affiliation, array $permissions): User {
        $user = User::factory()->create([
            'affiliation' => $affiliation,
            'cooperative_id' => $affiliation === Affiliation::Cooperative ? $this->cooperative->id : null,
        ]);

        PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
        $role = Role::findOrCreate('rat-dinas-'.uniqid(), 'web');
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
            $role->givePermissionTo($permission);
        }
        PermissionTeam::syncUserRoles($user, [$role->id]);
        PermissionTeam::activate(PermissionTeam::forUser($user));

        return $user->fresh();
    };
});

it('dinas melihat rapat yang diumumkan dan disahkan, bukan draf', function (): void {
    $ratified = ($this->meeting)('ratified', 'RAT Disahkan');
    $announced = ($this->meeting)('announced', 'RAT Diumumkan');
    $draft = ($this->meeting)('draft', 'RAT Draf');

    $this->actingAs(($this->userWith)(Affiliation::Dinas, ['ViewAny:RatMeeting', 'View:RatMeeting']));

    Livewire::test(ListRatMeetings::class)
        ->set('activeTab', 'semua')
        ->assertCanSeeTableRecords([$ratified, $announced])
        ->assertCanNotSeeTableRecords([$draft])
        ->set('activeTab', 'disahkan')
        ->assertCanSeeTableRecords([$ratified])
        ->assertCanNotSeeTableRecords([$announced]);
});

it('dinas membuka rincian rapat hanya untuk dibaca', function (): void {
    $ratified = ($this->meeting)('ratified', 'RAT Disahkan');
    $this->actingAs(($this->userWith)(Affiliation::Dinas, ['ViewAny:RatMeeting', 'View:RatMeeting']));

    Livewire::test(ViewRatMeeting::class, ['record' => $ratified->getKey()])
        ->assertSuccessful()
        ->assertSee('RAT Disahkan')
        ->assertSee('Budi');

    expect(RatMeetingResource::canCreate())->toBeFalse()
        ->and(RatMeetingResource::canEdit($ratified))->toBeFalse()
        ->and(RatMeetingResource::canDelete($ratified))->toBeFalse();
});

it('pengguna koperasi tidak mengakses daftar rapat dinas', function (): void {
    $this->actingAs(($this->userWith)(Affiliation::Cooperative, ['ViewAny:RatMeeting', 'View:RatMeeting']));

    expect(RatMeetingResource::canAccess())->toBeFalse();
});

it('dinas tanpa izin lihat rapat tidak mengakses resource', function (): void {
    $this->actingAs(($this->userWith)(Affiliation::Dinas, ['ViewAny:Village']));

    expect(RatMeetingResource::canAccess())->toBeFalse();
});

it('dinas dengan izin mengunduh berita acara rapat yang disahkan', function (): void {
    $ratified = ($this->meeting)('ratified', 'RAT Disahkan');

    $this->actingAs(($this->userWith)(Affiliation::Dinas, ['ViewAny:RatMeeting', 'View:RatMeeting']))
        ->get(route('rat-meetings.minutes', $ratified))
        ->assertSuccessful()
        ->assertHeader('content-type', 'application/pdf');

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    $this->actingAs(($this->userWith)(Affiliation::Dinas, ['ViewAny:Village']))
        ->get(route('rat-meetings.minutes', $ratified))
        ->assertForbidden();
});
