<?php

namespace App\Filament\Resources\LoanTypes\Pages;

use App\Filament\Resources\LoanTypes\LoanTypeResource;
use App\Models\LoanType;
use App\Services\LoanTypeService;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;

class ListLoanTypes extends ListRecords
{
    protected static string $resource = LoanTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Jenis Pinjaman')
                ->icon('heroicon-o-plus-circle')
                ->modalHeading('Tambah Jenis Pinjaman')
                ->using(function (array $data): LoanType {
                    $cooperativeId = Filament::getTenant()?->id
                        ?? Auth::user()?->cooperative_id;

                    $result = app(LoanTypeService::class)->createOrRestore($data, (int) $cooperativeId);

                    if ($result->restored) {
                        Notification::make()
                            ->title('Jenis pinjaman dipulihkan')
                            ->body("Kode \"{$result->loanType->code}\" pernah dipakai sebelumnya. Data lama telah dipulihkan dengan pengaturan baru.")
                            ->success()
                            ->send();
                    } else {
                        Notification::make()
                            ->title('Jenis pinjaman ditambahkan')
                            ->success()
                            ->send();
                    }

                    return $result->loanType;
                })
                ->successNotification(null),
        ];
    }
}
