<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Filament\Ops\Pages\CooperativeReset;
use App\Jobs\ResetCooperativeData;
use App\Models\Cooperative;
use App\Models\User;
use App\Services\CooperativeReset\CooperativeResetClosure;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    config(['backup.backup.destination.disks' => ['backups-s3']]);
    Storage::fake('backups-s3');
    Storage::fake('s3');
    Storage::fake('s3-proxy');

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-halaman-'.uniqid(),
        'name' => 'Koperasi Halaman',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $this->ops = User::factory()->ops()->create();

    DB::table('members')->insert([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Anggota',
        'member_number' => 'M-HAL-1',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ops'));
});

it('hanya bisa dibuka oleh akun Ops', function (): void {
    $this->actingAs($this->ops);
    expect(CooperativeReset::canAccess())->toBeTrue();

    $this->actingAs(User::factory()->dinas()->create());
    expect(CooperativeReset::canAccess())->toBeFalse();
});

it('mengantrekan reset dan menutup koperasi setelah nama diketik benar', function (): void {
    Queue::fake();
    $this->actingAs($this->ops);

    Livewire::test(CooperativeReset::class)
        ->callAction(TestAction::make('reset')->table($this->cooperative), ['confirmation' => 'Koperasi Halaman'])
        ->assertHasNoFormErrors();

    Queue::assertPushed(ResetCooperativeData::class, fn (ResetCooperativeData $job): bool => $job->cooperativeId === $this->cooperative->id
        && $job->actorId === $this->ops->id);
    expect(app(CooperativeResetClosure::class)->isClosed($this->cooperative->id))->toBeTrue();
});

it('menolak nama koperasi yang salah', function (): void {
    Queue::fake();
    $this->actingAs($this->ops);

    Livewire::test(CooperativeReset::class)
        ->callAction(TestAction::make('reset')->table($this->cooperative), ['confirmation' => 'Koperasi Lain'])
        ->assertHasFormErrors(['confirmation']);

    Queue::assertNothingPushed();
});

it('menghapus data, membuka kembali koperasi, dan memberi tahu pelaku saat job jalan', function (): void {
    ResetCooperativeData::dispatchSync($this->cooperative->id, $this->ops->id);

    expect(DB::table('members')->where('cooperative_id', $this->cooperative->id)->exists())->toBeFalse()
        ->and(app(CooperativeResetClosure::class)->isClosed($this->cooperative->id))->toBeFalse()
        ->and($this->ops->notifications()->count())->toBe(1);
});

it('membuka kembali koperasi jika job gagal', function (): void {
    app(CooperativeResetClosure::class)->close($this->cooperative->id);

    (new ResetCooperativeData($this->cooperative->id, $this->ops->id))->failed(new RuntimeException('Ekspor gagal'));

    expect(app(CooperativeResetClosure::class)->isClosed($this->cooperative->id))->toBeFalse()
        ->and($this->ops->notifications()->count())->toBe(1);
});

it('menolak permintaan API selama koperasi ditutup', function (): void {
    $user = User::factory()->create(['cooperative_id' => $this->cooperative->id, 'affiliation' => Affiliation::Cooperative]);
    app(CooperativeResetClosure::class)->close($this->cooperative->id);

    $this->withToken($user->createToken('test')->plainTextToken)
        ->getJson('/api/v1/auth/profile')
        ->assertStatus(503)
        ->assertJsonPath('code', 'cooperative_maintenance');

    $this->postJson('/api/v1/auth/register', ['cooperative_id' => $this->cooperative->id])->assertStatus(503);
});

it('menolak panel koperasi selama koperasi ditutup', function (): void {
    app(CooperativeResetClosure::class)->close($this->cooperative->id);

    // Ops tidak punya koperasi sendiri, jadi penolakan harus datang dari tenant panel.
    $this->actingAs($this->ops)->get("/koperasi/{$this->cooperative->slug}")->assertStatus(503);
});
