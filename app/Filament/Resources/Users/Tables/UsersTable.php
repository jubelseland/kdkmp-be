<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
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
                TextColumn::make('roles')
                    ->label('Peran')
                    ->placeholder('Belum ada peran')
                    ->badge()
                    ->state(function (User $record): array {
                        // Set team context to user's cooperative
                        setPermissionsTeamId($record->cooperative_id);

                        // Get roles for this team
                        return $record->roles()->pluck('name')->toArray();
                    })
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
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: false),
                TextColumn::make('updated_at')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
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
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    \Filament\Actions\BulkAction::make('approve')
                        ->label('Setujui Terpilih')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Setujui Akun Terpilih')
                        ->modalDescription('Apakah Anda yakin ingin menyetujui akun yang dipilih? Email notifikasi akan dikirim.')
                        ->modalSubmitActionLabel('Setujui')
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records) {
                            $approvedCount = 0;
                            $emailSentCount = 0;

                            foreach ($records as $record) {
                                if ($record->status === User::STATUS_PENDING) {
                                    $record->update([
                                        'status' => User::STATUS_APPROVED,
                                        'approved_by' => Auth::id(),
                                        'approved_at' => now(),
                                    ]);
                                    $approvedCount++;

                                    // Send email notification
                                    if ($record->email) {
                                        try {
                                            \Illuminate\Support\Facades\Mail::to($record->email)
                                                ->send(new \App\Mail\UserApprovedMail($record));
                                            $emailSentCount++;
                                            \Illuminate\Support\Facades\Log::info("User approval email sent to {$record->email}");
                                        } catch (\Exception $e) {
                                            \Illuminate\Support\Facades\Log::error("Failed to send user approval email: " . $e->getMessage());
                                        }
                                    }
                                }
                            }

                            \Filament\Notifications\Notification::make()
                                ->success()
                                ->title('Akun Berhasil Disetujui')
                                ->body("{$approvedCount} akun disetujui. {$emailSentCount} email notifikasi terkirim.")
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),

                    \Filament\Actions\BulkAction::make('reject')
                        ->label('Tolak Terpilih')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Tolak Akun Terpilih')
                        ->modalDescription('Apakah Anda yakin ingin menolak akun yang dipilih? Email notifikasi akan dikirim.')
                        ->modalSubmitActionLabel('Tolak')
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records) {
                            $rejectedCount = 0;
                            $emailSentCount = 0;

                            foreach ($records as $record) {
                                if ($record->status === User::STATUS_PENDING) {
                                    $record->update([
                                        'status' => User::STATUS_REJECTED,
                                        'approved_by' => Auth::id(),
                                        'approved_at' => now(),
                                    ]);
                                    $rejectedCount++;

                                    // Send email notification
                                    if ($record->email) {
                                        try {
                                            \Illuminate\Support\Facades\Mail::to($record->email)
                                                ->send(new \App\Mail\UserRejectedMail($record));
                                            $emailSentCount++;
                                            \Illuminate\Support\Facades\Log::info("User rejection email sent to {$record->email}");
                                        } catch (\Exception $e) {
                                            \Illuminate\Support\Facades\Log::error("Failed to send user rejection email: " . $e->getMessage());
                                        }
                                    }
                                }
                            }

                            \Filament\Notifications\Notification::make()
                                ->success()
                                ->title('Akun Berhasil Ditolak')
                                ->body("{$rejectedCount} akun ditolak. {$emailSentCount} email notifikasi terkirim.")
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),

                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
