<?php

namespace App\Filament\Ops\Pages;

use App\Jobs\ResetCooperativeData;
use App\Models\Cooperative;
use App\Models\User;
use App\Services\CooperativeReset\CooperativeResetClosure;
use App\Services\CooperativeReset\CooperativeResetPreviewService;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class CooperativeReset extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.ops.pages.cooperative-reset';

    protected static ?string $title = 'Reset Data Koperasi';

    protected static ?string $navigationLabel = 'Reset Data Koperasi';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'cooperative-reset';

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isOps();
    }

    public function getSubheading(): ?string
    {
        return 'Mengosongkan data operasional satu koperasi. Profil, akun pengelola, dan pengaturan tetap ada.';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Cooperative::query())
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nama Koperasi')->searchable()->sortable(),
                TextColumn::make('nik')->label('NIK')->searchable()->placeholder('-'),
                TextColumn::make('type')->label('Tipe')->badge(),
            ])
            ->recordActions([
                Action::make('reset')
                    ->label('Reset data')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->modalHeading(fn (Cooperative $record): string => "Reset data {$record->name}")
                    ->modalDescription(fn (Cooperative $record): HtmlString => $this->describeImpact($record))
                    ->schema(fn (Cooperative $record): array => $this->isAllowed($record) ? [
                        TextInput::make('confirmation')
                            ->label('Ketik nama koperasi untuk melanjutkan')
                            ->helperText($record->name)
                            ->required()
                            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                if (trim((string) $value) !== trim($record->name)) {
                                    $fail('Nama koperasi tidak sama.');
                                }
                            }),
                    ] : [])
                    ->modalSubmitAction(fn (Action $action, Cooperative $record): Action|false => $this->isAllowed($record)
                        ? $action->label('Reset sekarang')
                        : false)
                    ->action(fn (Cooperative $record) => $this->queueReset($record)),
            ]);
    }

    private function queueReset(Cooperative $cooperative): void
    {
        $closure = app(CooperativeResetClosure::class);

        abort_unless(static::canAccess(), 403);

        if (! $this->isAllowed($cooperative) || $closure->isClosed($cooperative->id)) {
            Notification::make()->title('Reset tidak bisa dijalankan sekarang')->danger()->send();

            return;
        }

        // Ditutup sejak masuk antrean, bukan baru saat job mulai.
        $closure->close($cooperative->id);

        ResetCooperativeData::dispatch($cooperative->id, (int) Auth::id())->afterCommit();

        Notification::make()
            ->title('Reset masuk antrean')
            ->body('Koperasi ditutup sementara. Hasilnya muncul di notifikasi Anda.')
            ->success()
            ->send();
    }

    private function isAllowed(Cooperative $cooperative): bool
    {
        return app(CooperativeResetPreviewService::class)->preview($cooperative)->isAllowed();
    }

    private function describeImpact(Cooperative $cooperative): HtmlString
    {
        $preview = app(CooperativeResetPreviewService::class)->preview($cooperative);

        $lines = [];

        foreach ($preview->counts as $group => $tables) {
            $lines[] = e($group).': '.number_format(array_sum($tables), 0, ',', '.').' baris';
        }

        $lines = [
            '<strong>'.number_format($preview->total(), 0, ',', '.').' baris akan dihapus permanen.</strong>',
            ...$lines,
            ...array_map(fn (string $warning): string => e($warning), $preview->warnings),
            ...array_map(fn (string $blocker): string => '<strong>Ditolak: '.e($blocker).'</strong>', $preview->blockers),
        ];

        return new HtmlString(implode('<br>', $lines));
    }
}
