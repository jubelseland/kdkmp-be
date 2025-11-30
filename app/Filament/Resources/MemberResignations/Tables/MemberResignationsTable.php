<?php

namespace App\Filament\Resources\MemberResignations\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use App\Models\Member;
use App\Services\MemberResignationService;
use Filament\Support\Enums\Width;
use Filament\Tables\Enums\FiltersLayout;

class MemberResignationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('resignation_number')
                    ->label('Nomor Pengajuan')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('member.full_name')
                    ->label('Nama Anggota')
                    ->description(fn($record) => $record->member->member_number)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('reason')
                    ->label('Alasan')
                    ->limit(50)
                    ->tooltip(fn($record) => $record->reason),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'pending' => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'gray',
                    })
                    ->icon(fn(string $state): string => match ($state) {
                        'pending' => 'heroicon-o-clock',
                        'approved' => 'heroicon-o-check-circle',
                        'rejected' => 'heroicon-o-x-circle',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        'pending' => 'Menunggu Persetujuan',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        default => $state,
                    })
                    ->sortable(),
                TextColumn::make('request_date')
                    ->label('Tanggal Pengajuan')
                    ->date()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('approval_date')
                    ->label('Tanggal Persetujuan')
                    ->placeholder('Belum disetujui')
                    ->date()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('resign_date')
                    ->label('Tanggal Efektif')
                    ->placeholder('Belum ditetapkan')
                    ->date()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('approvedBy.name')
                    ->label('Disetujui Oleh')
                    ->placeholder('Belum disetujui')
                    ->searchable()
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'pending' => 'Menunggu Persetujuan',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                    ])
                    ->multiple(),

                SelectFilter::make('member_id')
                    ->label('Anggota')
                    ->relationship('member', 'full_name')
                    ->searchable()
                    ->preload(),

                Filter::make('request_date_range')
                    ->form([
                        DatePicker::make('request_date_from')
                            ->label('Tanggal Pengajuan Dari'),
                        DatePicker::make('request_date_to')
                            ->label('Tanggal Pengajuan Sampai'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when(
                                $data['request_date_from'],
                                fn($query, $date) => $query->whereDate('request_date', '>=', $date)
                            )
                            ->when(
                                $data['request_date_to'],
                                fn($query, $date) => $query->whereDate('request_date', '<=', $date)
                            );
                    }),

                TrashedFilter::make(),
            ], layout: FiltersLayout::Modal)
            ->filtersFormWidth(Width::ThreeExtraLarge)
            ->recordActions([
                ActionGroup::make([
                    EditAction::make()
                        ->visible(fn($record) => $record && $record->status === 'pending'),
                    Action::make('approve')
                        ->label('Setujui')
                        ->icon('heroicon-m-check-circle')
                        ->color('success')
                        ->visible(fn($record) => $record && $record->status === 'pending')
                        ->requiresConfirmation()
                        ->modalHeading('Setujui Pengunduran Diri')
                        ->modalDescription('Apakah Anda yakin ingin menyetujui pengunduran diri ini? Sistem akan otomatis membuat transaksi penarikan untuk simpanan Pokok dan Wajib.')
                        ->form([
                            Textarea::make('approval_notes')
                                ->label('Catatan Persetujuan (Opsional)')
                                ->placeholder('Masukkan catatan persetujuan')
                                ->rows(3),
                        ])
                        ->action(function ($record, array $data) {
                            try {
                                $service = app(MemberResignationService::class);
                                $service->approve($record, Auth::id(), $data['approval_notes'] ?? null);

                                Notification::make()
                                    ->title('Pengunduran Diri Disetujui')
                                    ->body('Pengunduran diri telah disetujui dan transaksi penarikan telah dibuat')
                                    ->success()
                                    ->send();
                            } catch (\Exception $e) {
                                Notification::make()
                                    ->title('Gagal Menyetujui')
                                    ->body('Terjadi kesalahan: ' . $e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                    Action::make('reject')
                        ->label('Tolak')
                        ->icon('heroicon-m-x-circle')
                        ->color('danger')
                        ->visible(fn($record) => $record && $record->status === 'pending')
                        ->requiresConfirmation()
                        ->modalHeading('Tolak Pengunduran Diri')
                        ->modalDescription('Apakah Anda yakin ingin menolak pengunduran diri ini?')
                        ->form([
                            Textarea::make('approval_notes')
                                ->label('Alasan Penolakan')
                                ->placeholder('Masukkan alasan penolakan')
                                ->required()
                                ->rows(3),
                        ])
                        ->action(function ($record, array $data) {
                            try {
                                $service = app(MemberResignationService::class);
                                $service->reject($record, Auth::id(), $data['approval_notes']);

                                Notification::make()
                                    ->title('Pengunduran Diri Ditolak')
                                    ->body('Pengunduran diri telah ditolak')
                                    ->danger()
                                    ->send();
                            } catch (\Exception $e) {
                                Notification::make()
                                    ->title('Gagal Menolak')
                                    ->body('Terjadi kesalahan: ' . $e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                ]),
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
