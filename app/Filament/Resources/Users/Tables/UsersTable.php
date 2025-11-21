<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('cooperative.name')
                    ->label('Koperasi')
                    ->searchable(),
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable(),
                TextColumn::make('roles.name')
                    ->label('Peran')
                    ->placeholder('Belum ada peran')
                    ->badge()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn(string $state) => match ($state) {
                        User::STATUS_PENDING => 'Menunggu',
                        User::STATUS_APPROVED => 'Disetujui',
                        User::STATUS_REJECTED => 'Ditolak',
                        default => ucfirst($state),
                    })
                    ->color(fn(string $state) => match ($state) {
                        User::STATUS_APPROVED => 'success',
                        User::STATUS_REJECTED => 'danger',
                        default => 'warning',
                    })
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        User::STATUS_PENDING => 'Menunggu',
                        User::STATUS_APPROVED => 'Disetujui',
                        User::STATUS_REJECTED => 'Ditolak',
                    ]),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Setujui')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn(User $record) => $record->status === User::STATUS_PENDING)
                    ->requiresConfirmation()
                    ->action(function (User $record) {
                        $record->update([
                            'status' => User::STATUS_APPROVED,
                            'approved_by' => Auth::id(),
                            'approved_at' => now(),
                        ]);

                        // Send email notification
                        if ($record->email) {
                            try {
                                \Illuminate\Support\Facades\Mail::to($record->email)
                                    ->send(new \App\Mail\UserApprovedMail($record));

                                \Illuminate\Support\Facades\Log::info("User approval email sent to {$record->email}");
                            } catch (\Exception $e) {
                                \Illuminate\Support\Facades\Log::error("Failed to send user approval email: " . $e->getMessage());
                            }
                        }
                    })
                    ->successNotificationTitle('Akun berhasil disetujui dan email telah dikirim.'),
                Action::make('reject')
                    ->label('Tolak')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->visible(fn(User $record) => $record->status === User::STATUS_PENDING)
                    ->requiresConfirmation()
                    ->action(function (User $record) {
                        $record->update([
                            'status' => User::STATUS_REJECTED,
                            'approved_by' => Auth::id(),
                            'approved_at' => now(),
                        ]);

                        // Send email notification
                        if ($record->email) {
                            try {
                                \Illuminate\Support\Facades\Mail::to($record->email)
                                    ->send(new \App\Mail\UserRejectedMail($record));

                                \Illuminate\Support\Facades\Log::info("User rejection email sent to {$record->email}");
                            } catch (\Exception $e) {
                                \Illuminate\Support\Facades\Log::error("Failed to send user rejection email: " . $e->getMessage());
                            }
                        }
                    })
                    ->successNotificationTitle('Akun ditandai sebagai ditolak dan email telah dikirim.'),
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
