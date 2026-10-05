<?php

namespace App\Filament\Superadmin\Resources\PaymentReviews\Pages;

use App\Filament\Superadmin\Resources\PaymentReviews\PaymentReviewResource;
use App\Models\PaymentGatewayCallbackEvent;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListPaymentReviews extends ListRecords
{
    protected static string $resource = PaymentReviewResource::class;

    public function getSubheading(): ?string
    {
        return 'Pemantauan lintas koperasi. Tindak lanjut (settle ulang / refund / tutup) dilakukan oleh admin koperasi masing-masing.';
    }

    public function getTabs(): array
    {
        return [
            'perlu_ditinjau' => Tab::make('Perlu Ditinjau')
                ->icon('heroicon-m-exclamation-triangle')
                ->badge(fn (): int => PaymentGatewayCallbackEvent::query()->needsReview()->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('review_status', PaymentGatewayCallbackEvent::REVIEW_PENDING)),
            'selesai' => Tab::make('Selesai')
                ->icon('heroicon-m-check-circle')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('review_status', '!=', PaymentGatewayCallbackEvent::REVIEW_PENDING)),
            'semua' => Tab::make('Semua'),
        ];
    }
}
