<?php

namespace App\Filament\Resources\Members\Actions;

use App\Models\Member;
use App\Services\MemberUserAccountService;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Model;

class GrantManagerAccessAction
{
    public static function make(): Action
    {
        return Action::make('grantManagerAccess')
            ->label('Buat akses pengelola')
            ->icon('heroicon-o-key')
            ->color('warning')
            ->visible(fn (Model $record): bool => blank($record->user_id))
            ->form([
                Radio::make('account_mode')
                    ->label('Akses login')
                    ->options([
                        'link' => 'Tautkan akun yang sudah ada',
                        'create' => 'Buat akun baru',
                    ])
                    ->descriptions([
                        'link' => 'Pengurus yang sudah punya akun pengelola. Satu orang, satu akun.',
                        'create' => 'Belum punya akun login.',
                    ])
                    ->default(function (Member $record): string {
                        $options = app(MemberUserAccountService::class)
                            ->linkableManagerOptions((int) $record->cooperative_id);

                        return $options === [] ? 'create' : 'link';
                    })
                    ->live()
                    ->dehydrated(false)
                    ->afterStateUpdated(function (mixed $state, Set $set): void {
                        if ($state !== 'link') {
                            $set('link_user_id', null);
                        }

                        if ($state !== 'create') {
                            $set('email', null);
                            $set('password', null);
                        }
                    }),
                Select::make('link_user_id')
                    ->label('Akun pengelola')
                    ->options(function (Member $record): array {
                        return app(MemberUserAccountService::class)
                            ->linkableManagerOptions((int) $record->cooperative_id);
                    })
                    ->searchable()
                    ->preload()
                    ->required(fn (Get $get): bool => $get('account_mode') === 'link')
                    ->visible(fn (Get $get): bool => $get('account_mode') === 'link')
                    ->dehydrated(fn (Get $get): bool => $get('account_mode') === 'link')
                    ->helperText('Hanya pengelola koperasi ini yang belum tertaut ke anggota lain.'),
                TextInput::make('name')
                    ->label('Nama pada akun')
                    ->default(fn (Member $record): string => $record->full_name)
                    ->required(fn (Get $get): bool => $get('account_mode') === 'create')
                    ->visible(fn (Get $get): bool => $get('account_mode') === 'create')
                    ->dehydrated(fn (Get $get): bool => $get('account_mode') === 'create'),
                TextInput::make('email')
                    ->label('Email')
                    ->email()
                    ->required(fn (Get $get): bool => $get('account_mode') === 'create')
                    ->visible(fn (Get $get): bool => $get('account_mode') === 'create')
                    ->dehydrated(fn (Get $get): bool => $get('account_mode') === 'create'),
                TextInput::make('password')
                    ->label('Kata sandi')
                    ->password()
                    ->revealable()
                    ->minLength(8)
                    ->required(fn (Get $get): bool => $get('account_mode') === 'create')
                    ->visible(fn (Get $get): bool => $get('account_mode') === 'create')
                    ->dehydrated(fn (Get $get): bool => $get('account_mode') === 'create'),
            ])
            ->modalHeading('Buat akses pengelola')
            ->modalDescription('Pengurus adalah anggota yang sama. Akun ini dipakai untuk panel dan aplikasi anggota.')
            ->modalSubmitActionLabel('Simpan')
            ->action(function (Member $record, array $data): void {
                $user = app(MemberUserAccountService::class)->grantManagerAccess($record, $data);

                Notification::make()
                    ->title('Akses pengelola disimpan')
                    ->body("Anggota \"{$record->full_name}\" tertaut ke akun {$user->email}.")
                    ->success()
                    ->send();
            });
    }
}
