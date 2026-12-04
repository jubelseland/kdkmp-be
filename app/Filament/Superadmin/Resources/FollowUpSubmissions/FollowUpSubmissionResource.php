<?php

namespace App\Filament\Superadmin\Resources\FollowUpSubmissions;

use App\Enums\FollowUpSubmissionStatus;
use App\Filament\Concerns\CachesNavigationBadgeCount;
use App\Filament\Superadmin\Resources\FollowUpSubmissions\Pages\ListFollowUpSubmissions;
use App\Filament\Superadmin\Resources\FollowUpSubmissions\Tables\FollowUpSubmissionsTable;
use App\Models\CooperativeMonitoringFindingSubmission;
use App\Models\User;
use App\Services\Pimpinan\FollowUpSubmissionService;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Antrian verifikasi bukti tindak lanjut yang diunggah koperasi (monitoring dua arah, tahap 3).
 */
class FollowUpSubmissionResource extends Resource
{
    use CachesNavigationBadgeCount;

    protected static ?string $model = CooperativeMonitoringFindingSubmission::class;

    protected static ?string $slug = 'verifikasi-tindak-lanjut';

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static ?string $navigationLabel = 'Verifikasi Tindak Lanjut';

    protected static ?string $modelLabel = 'bukti tindak lanjut';

    protected static ?string $pluralModelLabel = 'Verifikasi Tindak Lanjut';

    protected static string|UnitEnum|null $navigationGroup = 'Manajemen Koperasi';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && app(FollowUpSubmissionService::class)->canReview($user);
    }

    public static function table(Table $table): Table
    {
        return FollowUpSubmissionsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'finding.monitoring.cooperative.village.district',
                'finding.monitoring.reportingPeriod',
                'submittedBy:id,name',
                'reviewedBy:id,name',
            ]);
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::cachedNavigationBadgeCount(
            fn () => CooperativeMonitoringFindingSubmission::query()
                ->where('status', FollowUpSubmissionStatus::Pending->value),
        );

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'info';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFollowUpSubmissions::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }
}
