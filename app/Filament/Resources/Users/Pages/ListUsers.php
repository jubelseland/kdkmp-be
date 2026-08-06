<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Services\UserAdminCreateService;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Pengguna')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Tambah Pengguna')
                ->using(function (array $data): User {
                    $result = app(UserAdminCreateService::class)->createOrRestore($data);

                    if ($result->restored) {
                        Notification::make()
                            ->title('Pengguna dipulihkan')
                            ->body("Email \"{$result->user->email}\" pernah dipakai sebelumnya. Data lama telah dipulihkan.")
                            ->success()
                            ->send();
                    } else {
                        Notification::make()
                            ->title('Pengguna ditambahkan')
                            ->success()
                            ->send();
                    }

                    return $result->user;
                })
                ->successNotification(null),
        ];
    }
}
