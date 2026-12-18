<?php

namespace App\Filament\Resources\MemberResignations\Tables;

use App\Models\MemberResignation;
use App\Services\MemberResignationService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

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
                    ->description(fn ($record) => $record->member->member_number)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('reason')
                    ->label('Alasan')
                    ->limit(50)
                    ->tooltip(fn ($record) => $record->reason),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'gray',
                    })
                    ->icon(fn (string $state): string => match ($state) {
                        'pending' => 'heroicon-o-clock',
                        'approved' => 'heroicon-o-check-circle',
                        'rejected' => 'heroicon-o-x-circle',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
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
                                fn ($query, $date) => $query->whereDateFrom('request_date', $date)
                            )
                            ->when(
                                $data['request_date_to'],
                                fn ($query, $date) => $query->whereDateUntil('request_date', $date)
                            );
                    }),

                TrashedFilter::make(),
            ], layout: FiltersLayout::Modal)
            ->filtersFormWidth(Width::ThreeExtraLarge)
            ->recordActions([
                ActionGroup::make([
                    EditAction::make()
                        ->visible(fn ($record) => $record && $record->status === 'pending'),
                    Action::make('approve')
                        ->authorize(fn (MemberResignation $record): bool => Auth::user()?->can('update', $record) ?? false)
                        ->label('Setujui')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->visible(fn ($record) => $record && $record->status === 'pending')
                        ->requiresConfirmation()
                        ->modalHeading('Setujui Pengunduran Diri')
                        ->modalDescription('Semua saldo simpanan anggota dibuatkan penarikan yang siap dicairkan dari menu Penarikan Simpanan, dan tagihan yang belum dibayar dibatalkan.')
                        ->form([
                            Placeholder::make('withdrawal_preview')
                                ->label('Saldo yang akan dikembalikan')
                                ->content(function (MemberResignation $record): HtmlString {
                                    $preview = app(MemberResignationService::class)->getWithdrawalPreview($record);

                                    $obligationNote = $preview['unpaid_obligations'] > 0
                                        ? '<p class="mt-2 text-xs text-gray-500">Tagihan belum dibayar Rp '.number_format($preview['unpaid_obligations'], 0, ',', '.').' akan dibatalkan.</p>'
                                        : '';

                                    if ($preview['items'] === []) {
                                        return new HtmlString('<p class="text-sm text-gray-500">Tidak ada saldo simpanan yang perlu dikembalikan.</p>'.$obligationNote);
                                    }

                                    $rows = '';
                                    foreach ($preview['items'] as $item) {
                                        $amount = 'Rp '.number_format($item['balance'], 0, ',', '.');
                                        $rows .= '<tr>'
                                            .'<td class="py-1 pr-4 text-sm">'.e($item['name']).'</td>'
                                            .'<td class="py-1 text-sm text-right font-medium">'.$amount.'</td>'
                                            .'</tr>';
                                    }

                                    $total = 'Rp '.number_format($preview['total'], 0, ',', '.');

                                    return new HtmlString(
                                        '<div class="rounded-lg border border-gray-200 dark:border-gray-700 p-3">'
                                        .'<table class="w-full">'
                                        .'<tbody>'.$rows.'</tbody>'
                                        .'<tfoot>'
                                        .'<tr class="border-t border-gray-200 dark:border-gray-700">'
                                        .'<td class="pt-2 pr-4 text-sm font-semibold">Total pengembalian</td>'
                                        .'<td class="pt-2 text-sm text-right font-semibold text-success-600">'.$total.'</td>'
                                        .'</tr>'
                                        .'</tfoot>'
                                        .'</table>'
                                        .$obligationNote
                                        .'</div>'
                                    );
                                }),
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
                                    ->body('Pengunduran diri telah disetujui. Cairkan saldo anggota dari menu Penarikan Simpanan')
                                    ->success()
                                    ->send();
                            } catch (\Exception $e) {
                                Notification::make()
                                    ->title('Gagal Menyetujui')
                                    ->body('Terjadi kesalahan: '.$e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                    Action::make('reject')
                        ->authorize(fn (MemberResignation $record): bool => Auth::user()?->can('update', $record) ?? false)
                        ->label('Tolak')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->visible(fn ($record) => $record && $record->status === 'pending')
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
                                    ->body('Terjadi kesalahan: '.$e->getMessage())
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
