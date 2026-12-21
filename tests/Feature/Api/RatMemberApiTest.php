<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\RatMeeting;
use App\Models\User;
use App\Services\RatAttendanceService;
use App\Services\RatMaterialService;
use App\Services\RatVotingService;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'village_id' => null, 'slug' => 'koperasi-erat-'.uniqid(), 'name' => 'Koperasi eRAT',
        'type' => CooperativeType::Umum, 'status' => 'active',
    ]);

    $makeMember = function (string $number): array {
        $user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
        $member = Member::create([
            'cooperative_id' => $this->cooperative->id, 'user_id' => $user->id, 'full_name' => "Anggota {$number}",
            'member_number' => $number, 'membership_status' => 'active', 'phone' => '0812'.random_int(10000000, 99999999),
        ]);

        return [$user, $member];
    };

    [$this->user, $this->member] = $makeMember('M-001');
    [$this->otherUser] = $makeMember('M-002');

    // Rapat luar biasa dengan mode tertentu, sudah diumumkan; kedua anggota otomatis diundang.
    $this->announced = function (string $mode = 'hibrida'): RatMeeting {
        $meeting = RatMeeting::create([
            'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'luar_biasa',
            'mode' => $mode, 'title' => 'RALB Uji', 'scheduled_at' => '2027-03-15 09:00:00', 'location' => 'Balai Desa',
        ]);
        $meeting->agendaItems()->create(['order' => 1, 'title' => 'Pinjaman bank', 'requires_decision' => true]);

        return app(RatMaterialService::class)->announce($meeting);
    };
});

it('menampilkan daftar rapat yang mengundang anggota beserta status kehadirannya', function (): void {
    $meeting = ($this->announced)();

    $this->actingAs($this->user)->getJson('/api/v1/member/rat/meetings')
        ->assertSuccessful()
        ->assertJsonPath('data.meetings.0.id', $meeting->id)
        ->assertJsonPath('data.meetings.0.status', 'announced')
        ->assertJsonPath('data.meetings.0.mode', 'hibrida')
        ->assertJsonPath('data.meetings.0.my_attendance.status', 'invited')
        ->assertJsonPath('data.meetings.0.my_attendance.rsvp', null);
});

it('tidak menampilkan rapat draf, rapat koperasi lain, atau rapat yang tidak mengundang anggota', function (): void {
    RatMeeting::create([
        'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => 'luar_biasa',
        'mode' => 'daring', 'title' => 'Draf', 'scheduled_at' => '2027-03-15 09:00:00',
    ]);
    $meeting = ($this->announced)();

    $newcomerUser = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    Member::create([
        'cooperative_id' => $this->cooperative->id, 'user_id' => $newcomerUser->id, 'full_name' => 'Anggota Baru',
        'member_number' => 'M-009', 'membership_status' => 'active', 'phone' => '0812'.random_int(10000000, 99999999),
    ]);

    $this->actingAs($this->user)->getJson('/api/v1/member/rat/meetings')
        ->assertJsonCount(1, 'data.meetings');
    $this->actingAs($newcomerUser)->getJson('/api/v1/member/rat/meetings')
        ->assertJsonCount(0, 'data.meetings');
    $this->actingAs($newcomerUser)->getJson("/api/v1/member/rat/meetings/{$meeting->id}")->assertNotFound();
});

it('menampilkan detail rapat dengan agenda dan bahan, tanpa hasil sebelum disahkan', function (): void {
    $meeting = ($this->announced)();
    $meeting->agendaItems()->update(['result' => 'approved']);

    $this->actingAs($this->user)->getJson("/api/v1/member/rat/meetings/{$meeting->id}")
        ->assertSuccessful()
        ->assertJsonPath('data.online_url', null)
        ->assertJsonPath('data.agenda.0.title', 'Pinjaman bank')
        ->assertJsonPath('data.agenda.0.result', null)
        ->assertJsonPath('data.agenda.0.voting_open', false)
        ->assertJsonPath('data.documents.board_report', false);
});

it('menampilkan hasil keputusan setelah rapat disahkan', function (): void {
    $meeting = ($this->announced)();
    $meeting->agendaItems()->update(['result' => 'approved', 'decision_method' => 'musyawarah']);
    RatMeeting::whereKey($meeting->id)->update(['status' => 'ratified', 'ratified_at' => now()]);

    $this->actingAs($this->user)->getJson("/api/v1/member/rat/meetings/{$meeting->id}")
        ->assertJsonPath('data.agenda.0.result', 'approved')
        ->assertJsonPath('data.agenda.0.result_label', 'Disetujui');
});

it('mengonfirmasi rencana hadir selama rapat diumumkan dan menolaknya setelah dimulai', function (): void {
    $meeting = ($this->announced)();

    $this->actingAs($this->user)->postJson("/api/v1/member/rat/meetings/{$meeting->id}/rsvp", ['attending' => true])
        ->assertSuccessful()
        ->assertJsonPath('data.rsvp', 'attending');

    $this->actingAs($this->user)->postJson("/api/v1/member/rat/meetings/{$meeting->id}/rsvp", ['attending' => false])
        ->assertJsonPath('data.rsvp', 'not_attending');

    $this->actingAs($this->user)->postJson("/api/v1/member/rat/meetings/{$meeting->id}/rsvp", [])->assertUnprocessable();

    RatMeeting::whereKey($meeting->id)->update(['status' => 'in_progress', 'started_at' => now()]);

    $this->actingAs($this->user)->postJson("/api/v1/member/rat/meetings/{$meeting->id}/rsvp", ['attending' => true])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'rat.not_allowed');
});

it('check-in mandiri hanya saat rapat berlangsung dan tercatat sebagai kehadiran daring', function (): void {
    $meeting = ($this->announced)('hibrida');

    $this->actingAs($this->user)->postJson("/api/v1/member/rat/meetings/{$meeting->id}/check-in")->assertUnprocessable();

    RatMeeting::whereKey($meeting->id)->update(['status' => 'in_progress', 'started_at' => now()]);

    $this->actingAs($this->user)->postJson("/api/v1/member/rat/meetings/{$meeting->id}/check-in")
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'present')
        ->assertJsonPath('data.attendance_mode', 'daring');

    $this->actingAs($this->user)->postJson("/api/v1/member/rat/meetings/{$meeting->id}/check-in")->assertSuccessful();

    expect(app(RatAttendanceService::class)->quorum($meeting->fresh())['present'])->toBe(1);
});

it('menolak check-in mandiri pada rapat tatap muka', function (): void {
    $meeting = ($this->announced)('tatap_muka');
    RatMeeting::whereKey($meeting->id)->update(['status' => 'in_progress', 'started_at' => now()]);

    $this->actingAs($this->user)->postJson("/api/v1/member/rat/meetings/{$meeting->id}/check-in")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'rat.not_allowed');
});

it('menyajikan isi bahan rapat yang dibekukan', function (): void {
    $meeting = ($this->announced)();
    $material = $meeting->materials()->create([
        'material_type' => 'balance_sheet', 'title' => 'Neraca', 'payload' => ['total_assets' => 1000], 'captured_at' => now(),
    ]);

    $this->actingAs($this->user)->getJson("/api/v1/member/rat/meetings/{$meeting->id}/materials/{$material->id}")
        ->assertSuccessful()
        ->assertJsonPath('data.title', 'Neraca')
        ->assertJsonPath('data.payload.total_assets', 1000);

    $this->actingAs($this->user)->getJson("/api/v1/member/rat/meetings/{$meeting->id}/materials/999999")->assertNotFound();

    $this->actingAs($this->user)->getJson("/api/v1/member/rat/meetings/{$meeting->id}")
        ->assertJsonPath('data.materials.0.title', 'Neraca')
        ->assertJsonMissingPath('data.materials.0.payload');
});

it('menolak akses tanpa autentikasi', function (): void {
    $this->getJson('/api/v1/member/rat/meetings')->assertUnauthorized();
});

it('anggota yang hadir memberi suara rahasia dan tidak dapat memilih dua kali', function (): void {
    $meeting = ($this->announced)('daring');
    $item = $meeting->agendaItems()->first();
    RatMeeting::whereKey($meeting->id)->update(['status' => 'in_progress', 'started_at' => now()]);

    $this->actingAs($this->user)->postJson("/api/v1/member/rat/meetings/{$meeting->id}/agenda/{$item->id}/vote", ['choice' => 'for'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'rat.not_allowed');

    $this->actingAs($this->user)->postJson("/api/v1/member/rat/meetings/{$meeting->id}/check-in")->assertSuccessful();
    app(RatVotingService::class)->open($item->fresh());

    $this->actingAs($this->user)->getJson("/api/v1/member/rat/meetings/{$meeting->id}")
        ->assertJsonPath('data.agenda.0.voting_open', true)
        ->assertJsonPath('data.agenda.0.has_voted', false);

    $this->actingAs($this->user)->postJson("/api/v1/member/rat/meetings/{$meeting->id}/agenda/{$item->id}/vote", ['choice' => 'against'])
        ->assertSuccessful()
        ->assertJsonPath('data.has_voted', true)
        ->assertJsonMissingPath('data.choice');

    $this->actingAs($this->user)->postJson("/api/v1/member/rat/meetings/{$meeting->id}/agenda/{$item->id}/vote", ['choice' => 'for'])
        ->assertUnprocessable();

    $this->actingAs($this->user)->getJson("/api/v1/member/rat/meetings/{$meeting->id}")
        ->assertJsonPath('data.agenda.0.has_voted', true);

    // Anggota lain belum memilih; status "sudah memilih" tidak bocor antar anggota.
    $this->actingAs($this->otherUser)->getJson("/api/v1/member/rat/meetings/{$meeting->id}")
        ->assertJsonPath('data.agenda.0.has_voted', false);

    expect($item->fresh())->ballots_against->toBe(1)->ballots_for->toBe(0);
});

it('menolak pilihan suara tidak valid, voting yang belum dibuka, dan mata acara lain', function (): void {
    $meeting = ($this->announced)('daring');
    $item = $meeting->agendaItems()->first();
    RatMeeting::whereKey($meeting->id)->update(['status' => 'in_progress', 'started_at' => now()]);
    $this->actingAs($this->user)->postJson("/api/v1/member/rat/meetings/{$meeting->id}/check-in")->assertSuccessful();

    $url = "/api/v1/member/rat/meetings/{$meeting->id}/agenda/{$item->id}/vote";

    $this->actingAs($this->user)->postJson($url, ['choice' => 'ragu'])->assertUnprocessable();
    $this->actingAs($this->user)->postJson($url, ['choice' => 'for'])->assertUnprocessable()->assertJsonPath('code', 'rat.not_allowed');
    $this->actingAs($this->user)->postJson("/api/v1/member/rat/meetings/{$meeting->id}/agenda/999999/vote", ['choice' => 'for'])->assertNotFound();
});

it('suara terhitung dan keputusan tercatat saat pengurus menutup voting', function (): void {
    $meeting = ($this->announced)('daring');
    $item = $meeting->agendaItems()->first();
    RatMeeting::whereKey($meeting->id)->update(['status' => 'in_progress', 'started_at' => now()]);
    app(RatVotingService::class)->open($item->fresh());

    foreach ([[$this->user, 'for'], [$this->otherUser, 'for']] as [$user, $choice]) {
        $this->actingAs($user)->postJson("/api/v1/member/rat/meetings/{$meeting->id}/check-in")->assertSuccessful();
        $this->actingAs($user)->postJson("/api/v1/member/rat/meetings/{$meeting->id}/agenda/{$item->id}/vote", ['choice' => $choice])->assertSuccessful();
    }

    expect(app(RatVotingService::class)->close($item->fresh())->result)->toBe('approved');
});

it('mengunduh dokumen laporan rapat sebagai PDF bagi anggota yang diundang', function (): void {
    Storage::fake('s3-proxy');
    Storage::disk('s3-proxy')->put('cooperatives/rat/lpj.pdf', '%PDF-1.4 uji');

    $meeting = ($this->announced)();
    RatMeeting::whereKey($meeting->id)->update(['board_report_path' => 'cooperatives/rat/lpj.pdf', 'supervisor_report_path' => 'cooperatives/rat/hilang.pdf']);

    $this->actingAs($this->user)->get("/api/v1/member/rat/meetings/{$meeting->id}/documents/board_report")
        ->assertSuccessful()
        ->assertHeader('content-type', 'application/pdf')
        ->assertContent('%PDF-1.4 uji');

    // Berkas belum diunggah, berkas hilang dari penyimpanan, dan jenis tidak dikenal.
    $this->actingAs($this->user)->getJson("/api/v1/member/rat/meetings/{$meeting->id}/documents/work_plan")->assertNotFound()->assertJsonPath('code', 'rat.document_not_found');
    $this->actingAs($this->user)->getJson("/api/v1/member/rat/meetings/{$meeting->id}/documents/supervisor_report")->assertNotFound();
    $this->actingAs($this->user)->getJson("/api/v1/member/rat/meetings/{$meeting->id}/documents/rahasia")->assertNotFound();

    $outsider = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    Member::create([
        'cooperative_id' => $this->cooperative->id, 'user_id' => $outsider->id, 'full_name' => 'Anggota Baru',
        'member_number' => 'M-010', 'membership_status' => 'active', 'phone' => '0812'.random_int(10000000, 99999999),
    ]);
    $this->actingAs($outsider)->getJson("/api/v1/member/rat/meetings/{$meeting->id}/documents/board_report")->assertNotFound();
});
