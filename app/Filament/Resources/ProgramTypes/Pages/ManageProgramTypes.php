<?php

namespace App\Filament\Resources\ProgramTypes\Pages;

use App\Filament\Resources\ProgramTypes\ProgramTypeResource;
use App\Models\ProgramType;
use App\Services\ProgramTypeService;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageProgramTypes extends ManageRecords
{
    protected static string $resource = ProgramTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Jenis Tabungan')
                ->icon('heroicon-o-plus-circle')
                ->modalHeading('Tambah Jenis Tabungan')
                ->using(function (array $data): ProgramType {
                    $result = app(ProgramTypeService::class)->createOrRestore($data);

                    if ($result->restored) {
                        Notification::make()
                            ->title('Jenis tabungan dipulihkan')
                            ->body("Kode \"{$result->programType->code}\" pernah dipakai sebelumnya. Data lama telah dipulihkan dengan pengaturan baru.")
                            ->success()
                            ->send();
                    } else {
                        Notification::make()
                            ->title('Jenis tabungan ditambahkan')
                            ->success()
                            ->send();
                    }

                    return $result->programType;
                })
                ->successNotification(null),
        ];
    }
}
