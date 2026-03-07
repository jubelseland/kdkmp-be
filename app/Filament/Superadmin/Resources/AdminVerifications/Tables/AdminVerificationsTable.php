<?php

namespace App\Filament\Superadmin\Resources\AdminVerifications\Tables;

use App\Mail\UserApprovedMail;
use App\Mail\UserRejectedMail;
use App\Models\User;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AdminVerificationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('cooperative.name')
                    ->label('Koperasi')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable(),
                TextColumn::make('roles.name')
                    ->label('Jabatan')
                    ->badge()
                    ->placeholder('Belum memilih jabatan'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        User::STATUS_PENDING   => 'Menunggu',
                        User::STATUS_APPROVED  => 'Disetujui',
                        User::STATUS_REJECTED  => 'Ditolak',
                        default                => ucfirst($state),
                    })
                    ->color(fn (string $state) => match ($state) {
                        User::STATUS_APPROVED => 'success',
                        User::STATUS_REJECTED => 'danger',
                        default               => 'warning',
                    })
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Tgl Pengajuan')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                TextColumn::make('approvedBy.name')
                    ->label('Diverifikasi Oleh')
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('approved_at')
                    ->label('Tgl Verifikasi')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->toggleable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve')
                        ->label('Setujui Terpilih')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Setujui Admin Koperasi Terpilih')
                        ->modalDescription('Akun yang dipilih akan diaktifkan dan dapat login ke panel admin.')
                        ->action(function (Collection $records): void {
                            $approvedCount = 0;
                            $emailSentCount = 0;

                            $records->each(function (User $record) use (&$approvedCount, &$emailSentCount): void {
                                if ($record->status !== User::STATUS_PENDING) {
                                    return;
                                }

                                $record->update([
                                    'status'      => User::STATUS_APPROVED,
                                    'approved_by' => Auth::id(),
                                    'approved_at' => now(),
                                ]);
                                $approvedCount++;

                                if (! empty($record->email)) {
                                    try {
                                        Mail::to($record->email)->send(new UserApprovedMail($record));
                                        $emailSentCount++;
                                    } catch (\Throwable $e) {
                                        Log::error('Gagal kirim email approval admin koperasi: ' . $e->getMessage());
                                    }
                                }
                            });

                            Notification::make()
                                ->success()
                                ->title('Pengajuan Disetujui')
                                ->body("{$approvedCount} akun disetujui. {$emailSentCount} email notifikasi terkirim.")
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),

                    BulkAction::make('reject')
                        ->label('Tolak Terpilih')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Tolak Pengajuan Terpilih')
                        ->modalDescription('Pengajuan yang dipilih akan ditolak dan user menerima email notifikasi.')
                        ->action(function (Collection $records): void {
                            $rejectedCount = 0;
                            $emailSentCount = 0;

                            $records->each(function (User $record) use (&$rejectedCount, &$emailSentCount): void {
                                if ($record->status !== User::STATUS_PENDING) {
                                    return;
                                }

                                $record->update([
                                    'status'      => User::STATUS_REJECTED,
                                    'approved_by' => Auth::id(),
                                    'approved_at' => now(),
                                ]);
                                $rejectedCount++;

                                if (! empty($record->email)) {
                                    try {
                                        Mail::to($record->email)->send(new UserRejectedMail($record));
                                        $emailSentCount++;
                                    } catch (\Throwable $e) {
                                        Log::error('Gagal kirim email penolakan admin koperasi: ' . $e->getMessage());
                                    }
                                }
                            });

                            Notification::make()
                                ->success()
                                ->title('Pengajuan Ditolak')
                                ->body("{$rejectedCount} akun ditolak. {$emailSentCount} email notifikasi terkirim.")
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }
}
