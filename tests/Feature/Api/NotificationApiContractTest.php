<?php

use App\Models\User;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->user = User::factory()->create([
        'name' => 'User Notifikasi',
    ]);

    $this->unreadNotification = $this->user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => 'App\\Notifications\\MemberApprovalNotification',
        'data' => [
            'type' => 'member_approval',
            'title' => 'Pendaftaran Disetujui',
            'message' => 'Selamat! Pendaftaran Anda sebagai member telah disetujui.',
            'created_at' => now()->addMinute()->toISOString(),
        ],
        'read_at' => null,
        'created_at' => now()->addMinute(),
    ]);

    $this->readNotification = $this->user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => 'App\\Notifications\\MemberRejectionNotification',
        'data' => [
            'type' => 'member_rejection',
            'title' => 'Pendaftaran Ditolak',
            'message' => 'Maaf, pendaftaran Anda ditolak.',
            'created_at' => now()->toISOString(),
        ],
        'read_at' => now(),
        'created_at' => now(),
    ]);
});

it('mengunci kontrak daftar notifikasi dengan meta.pagination', function () {
    $response = $this->actingAs($this->user)->getJson('/api/notifications');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.unread_count', 1)
        ->assertJsonPath('data.notifications.0.type', 'member_approval')
        ->assertJsonPath('data.notifications.0.title', 'Pendaftaran Disetujui')
        ->assertJsonPath('data.notifications.0.is_read', false)
        ->assertJsonStructure([
            'data' => [
                'notifications' => [
                    [
                        'id',
                        'type',
                        'title',
                        'message',
                        'is_read',
                        'read_at',
                        'created_at',
                        'data',
                    ],
                ],
                'unread_count',
            ],
            'meta' => [
                'pagination' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                    'from',
                    'to',
                ],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
        ])
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.pagination');

    expect($response->json('data.notifications.0.created_at'))->toEndWith('Z');
});

it('memfilter unread_only dan menolak filter tidak valid', function () {
    $this->actingAs($this->user)
        ->getJson('/api/notifications?unread_only=true&per_page=10')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.notifications')
        ->assertJsonPath('data.notifications.0.is_read', false)
        ->assertJsonPath('data.unread_count', 1);

    $this->actingAs($this->user)
        ->getJson('/api/notifications?unread_only=maybe')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['unread_only']]);

    $this->actingAs($this->user)
        ->getJson('/api/notifications?per_page=0')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['per_page']]);
});

it('mengunci kontrak unread count', function () {
    $this->actingAs($this->user)
        ->getJson('/api/notifications/unread-count')
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.unread_count', 1)
        ->assertJsonPath('message', 'Jumlah notifikasi anggota belum dibaca berhasil diambil');
});

it('menandai satu notifikasi sebagai dibaca dan code not found', function () {
    $this->actingAs($this->user)
        ->putJson('/api/notifications/'.$this->unreadNotification->id.'/read')
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Notifikasi anggota berhasil ditandai sebagai dibaca')
        ->assertJsonMissingPath('data');

    expect($this->unreadNotification->fresh()->read_at)->not->toBeNull();

    $this->actingAs($this->user)
        ->getJson('/api/notifications/unread-count')
        ->assertSuccessful()
        ->assertJsonPath('data.unread_count', 0);

    $this->actingAs($this->user)
        ->putJson('/api/notifications/'.(string) Str::uuid().'/read')
        ->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Notifikasi tidak ditemukan')
        ->assertJsonPath('code', 'notification.not_found');
});

it('menandai semua notifikasi sebagai dibaca', function () {
    $this->actingAs($this->user)
        ->putJson('/api/notifications/mark-all-read')
        ->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Semua notifikasi anggota berhasil ditandai sebagai dibaca');

    expect($this->user->unreadNotifications()->count())->toBe(0);
});

it('tidak menandai notifikasi milik user lain', function () {
    $otherUser = User::factory()->create();
    $otherNotification = $otherUser->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => 'App\\Notifications\\OtherNotification',
        'data' => [
            'type' => 'other',
            'title' => 'Milik Orang Lain',
            'message' => 'Tidak boleh diakses',
        ],
        'read_at' => null,
    ]);

    $this->actingAs($this->user)
        ->putJson('/api/notifications/'.$otherNotification->id.'/read')
        ->assertNotFound()
        ->assertJsonPath('code', 'notification.not_found');

    expect($otherNotification->fresh()->read_at)->toBeNull();
});
