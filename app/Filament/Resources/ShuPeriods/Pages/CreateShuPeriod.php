<?php

namespace App\Filament\Resources\ShuPeriods\Pages;

use App\Filament\Resources\ShuPeriods\ShuPeriodResource;
use App\Models\ShuDistribution;
use App\Models\ShuPeriod;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateShuPeriod extends CreateRecord
{
    protected static string $resource = ShuPeriodResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    public function getTitle(): string
    {
        return 'Buat Periode SHU';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Set cooperative_id dari Filament tenant
        $data['cooperative_id'] = Filament::getTenant()?->id;

        return $data;
    }

    protected function handleRecordCreation(array $data): \Illuminate\Database\Eloquent\Model
    {
        $cooperativeId = $data['cooperative_id'];
        $periodYear = $data['period_year'];

        // Validasi: Cek apakah sudah ada distribusi untuk tahun tersebut
        $hasDistributions = ShuDistribution::whereHas('shuPeriod', function ($query) use ($cooperativeId, $periodYear) {
            $query->where('cooperative_id', $cooperativeId)
                ->where('period_year', $periodYear);
        })->exists();

        if ($hasDistributions) {
            throw ValidationException::withMessages([
                'period_year' => 'Tidak dapat membuat periode SHU untuk tahun ' . $periodYear . ' karena sudah ada distribusi SHU untuk tahun tersebut.',
            ]);
        }

        return DB::transaction(function () use ($data, $cooperativeId, $periodYear) {
            // Cek apakah ada active record dengan cooperative_id dan period_year yang sama
            $activeRecord = ShuPeriod::where('cooperative_id', $cooperativeId)
                ->where('period_year', $periodYear)
                ->first();

            if ($activeRecord) {
                throw ValidationException::withMessages([
                    'period_year' => 'Periode SHU untuk tahun ' . $periodYear . ' sudah ada.',
                ]);
            }

            // Cek apakah ada soft-deleted record
            $softDeletedRecord = ShuPeriod::withTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('period_year', $periodYear)
                ->whereNotNull('deleted_at')
                ->first();

            if ($softDeletedRecord) {
                // Restore dan update record yang di-soft delete
                $softDeletedRecord->restore();

                // Reset status ke draft dan reset data perhitungan
                $softDeletedRecord->update([
                    'period_start_date' => $data['period_start_date'],
                    'period_end_date' => $data['period_end_date'],
                    'notes' => $data['notes'] ?? null,
                    'status' => 'draft',
                    'total_revenue' => 0,
                    'total_cogs' => 0,
                    'total_expense' => 0,
                    'shu_before_tax' => 0,
                    'tax_amount' => 0,
                    'shu_amount' => 0,
                    'calculated_at' => null,
                    'calculated_by' => null,
                ]);

                // Hapus allocations lama jika ada
                $softDeletedRecord->allocations()->delete();

                return $softDeletedRecord;
            }

            // Jika tidak ada record (baik active maupun soft-deleted), buat baru
            return ShuPeriod::create($data);
        });
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()
            ->title('Periode SHU dibuat')
            ->body('Silakan klik aksi "Hitung SHU" untuk melakukan perhitungan.')
            ->success();
    }
}
