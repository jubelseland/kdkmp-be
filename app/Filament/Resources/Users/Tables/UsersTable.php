<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\Affiliation;
use App\Filament\Actions\ImpersonateUser;
use App\Mail\UserApprovedMail;
use App\Mail\UserRejectedMail;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('cooperative.name')
                    ->label('Koperasi')
                    ->placeholder('-')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('name')
                    ->label('Nama')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('affiliation')
                    ->label('Jenis akun')
                    ->formatStateUsing(fn (?Affiliation $state): string => $state?->label() ?? '—')
                    ->badge()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable(),
                TextColumn::make('assignedRoles.name')
                    ->label('Peran')
                    ->placeholder('Belum ada peran')
                    ->badge(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        User::STATUS_PENDING => 'Menunggu',
                        User::STATUS_APPROVED => 'Disetujui',
                        User::STATUS_REJECTED => 'Ditolak',
                        default => ucfirst($state),
                    })
                    ->color(fn (string $state) => match ($state) {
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
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('affiliation')
                    ->label('Jenis akun')
                    ->options(collect(Affiliation::cases())->mapWithKeys(
                        fn (Affiliation $affiliation): array => [$affiliation->value => $affiliation->label()]
                    )),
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
                    ImpersonateUser::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve')
                        ->label('Setujui Terpilih')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function (Collection $records) {
                            $approvedCount = 0;
                            $emailSentCount = 0;

                            $records->each(function (User $record) use (&$approvedCount, &$emailSentCount) {
                                if (in_array($record->status, [User::STATUS_PENDING, User::STATUS_REJECTED], true)) {
                                    $record->update([
                                        'status' => User::STATUS_APPROVED,
                                        'approved_by' => Auth::id(),
                                        'approved_at' => now(),
                                    ]);
                                    $approvedCount++;

                                    // Send email notification
                                    if ($record->email) {
                                        try {
                                            Mail::to($record->email)
                                                ->send(new UserApprovedMail($record));
                                            $emailSentCount++;
                                        } catch (\Exception $e) {
                                            Log::error('Failed to send user approval email: '.$e->getMessage());
                                        }
                                    }
                                }
                            });

                            Notification::make()
                                ->success()
                                ->title('Akun Berhasil Disetujui')
                                ->body("{$approvedCount} akun disetujui. {$emailSentCount} email notifikasi terkirim.")
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),

                    BulkAction::make('reject')
                        ->label('Tolak Terpilih')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(function (Collection $records) {
                            $rejectedCount = 0;
                            $emailSentCount = 0;

                            $records->each(function (User $record) use (&$rejectedCount, &$emailSentCount) {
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
                                            Mail::to($record->email)
                                                ->send(new UserRejectedMail($record));
                                            $emailSentCount++;
                                        } catch (\Exception $e) {
                                            Log::error('Failed to send user rejection email: '.$e->getMessage());
                                        }
                                    }
                                }
                            });

                            Notification::make()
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
