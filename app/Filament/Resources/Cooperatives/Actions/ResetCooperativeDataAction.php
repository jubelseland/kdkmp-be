<?php

namespace App\Filament\Resources\Cooperatives\Actions;

use App\Jobs\ResetCooperativeData;
use App\Models\Cooperative;
use App\Models\User;
use App\Services\CooperativeReset\CooperativeResetClosure;
use App\Services\CooperativeReset\CooperativeResetPreviewService;
use App\Support\Brand;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;

class ResetCooperativeDataAction
{
    /**
     * Hanya panel tanpa tenant: di dalam panel koperasi, penutupan ikut mengunci halaman pelakunya.
     *
     * @var list<string>
     */
    private const PANELS = ['superadmin', 'superadmin-umum'];

    public static function make(): Action
    {
        return Action::make('resetData')
            ->label('Reset data')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (): bool => self::isAvailable())
            ->modalHeading(fn (Cooperative $record): string => "Reset data {$record->name}")
            ->modalDescription(fn (Cooperative $record): HtmlString => self::describeImpact($record))
            ->schema(fn (Cooperative $record): array => self::isAllowed($record) ? [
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
            ->modalSubmitAction(fn (Action $action, Cooperative $record): Action|false => self::isAllowed($record)
                ? $action->label('Reset sekarang')->extraAttributes(self::lockUntilNameMatches($record))
                : false)
            ->action(fn (Cooperative $record) => self::queueReset($record));
    }

    public static function isAvailable(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && $user->isOps()
            && in_array(
                Filament::getCurrentPanel()?->getId(),
                [...self::PANELS, ...(Brand::hasPlatformMenuInOps() ? ['ops'] : [])],
                true,
            );
    }

    /**
     * Tombol konfirmasi terkunci di browser sampai nama yang diketik sama persis.
     * Ini hanya kenyamanan; pengecekan sebenarnya tetap aturan validasi di server.
     *
     * @return array<string, string>
     */
    private static function lockUntilNameMatches(Cooperative $cooperative): array
    {
        $mismatch = "(\$wire.mountedActions?.at(-1)?.data?.confirmation ?? '').trim() !== ".Js::from(trim($cooperative->name))->toHtml();

        return [
            'x-bind:disabled' => $mismatch,
            // x-bind:class sudah dipakai tombol Filament, jadi tampilan redupnya lewat style.
            'x-bind:style' => "{$mismatch} ? 'opacity: .5; cursor: not-allowed' : ''",
        ];
    }

    private static function queueReset(Cooperative $cooperative): void
    {
        abort_unless(self::isAvailable(), 403);

        $closure = app(CooperativeResetClosure::class);

        if (! self::isAllowed($cooperative) || $closure->isClosed($cooperative->id)) {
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

    private static function isAllowed(Cooperative $cooperative): bool
    {
        return app(CooperativeResetPreviewService::class)->preview($cooperative)->isAllowed();
    }

    private static function describeImpact(Cooperative $cooperative): HtmlString
    {
        $preview = app(CooperativeResetPreviewService::class)->preview($cooperative);

        $lines = ['<strong>'.number_format($preview->total(), 0, ',', '.').' baris akan dihapus permanen.</strong>'];

        foreach ($preview->counts as $group => $tables) {
            $lines[] = e($group).': '.number_format(array_sum($tables), 0, ',', '.').' baris';
        }

        $lines = [
            ...$lines,
            ...array_map(fn (string $warning): string => e($warning), $preview->warnings),
            ...array_map(fn (string $blocker): string => '<strong>Ditolak: '.e($blocker).'</strong>', $preview->blockers),
        ];

        return new HtmlString(implode('<br>', $lines));
    }
}
