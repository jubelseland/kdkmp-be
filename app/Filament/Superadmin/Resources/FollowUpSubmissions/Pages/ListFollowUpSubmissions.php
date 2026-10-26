<?php

namespace App\Filament\Superadmin\Resources\FollowUpSubmissions\Pages;

use App\Enums\FollowUpSubmissionStatus;
use App\Filament\Superadmin\Resources\FollowUpSubmissions\FollowUpSubmissionResource;
use App\Models\CooperativeMonitoringFindingSubmission;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListFollowUpSubmissions extends ListRecords
{
    protected static string $resource = FollowUpSubmissionResource::class;

    public function getSubheading(): ?string
    {
        return 'Bukti tindak lanjut rekomendasi monitoring yang diunggah koperasi. Terima untuk menandai rekomendasi selesai, atau tolak dengan catatan agar koperasi mengunggah ulang.';
    }

    public function getTabs(): array
    {
        return [
            'menunggu' => Tab::make('Menunggu verifikasi')
                ->icon('heroicon-m-inbox-arrow-down')
                ->badge(fn (): int => CooperativeMonitoringFindingSubmission::query()
                    ->where('status', FollowUpSubmissionStatus::Pending->value)
                    ->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', FollowUpSubmissionStatus::Pending->value)),
            'diterima' => Tab::make('Diterima')
                ->icon('heroicon-m-check-circle')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', FollowUpSubmissionStatus::Accepted->value)),
            'ditolak' => Tab::make('Ditolak')
                ->icon('heroicon-m-x-circle')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', FollowUpSubmissionStatus::Rejected->value)),
            'semua' => Tab::make('Semua'),
        ];
    }
}
