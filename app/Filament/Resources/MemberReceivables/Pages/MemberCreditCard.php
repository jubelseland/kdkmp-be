<?php

namespace App\Filament\Resources\MemberReceivables\Pages;

use App\Exports\MemberCreditSheetExport;
use App\Filament\Resources\MemberReceivables\Actions\ReceivePaymentAction;
use App\Filament\Resources\MemberReceivables\MemberReceivableResource;
use App\Models\Member;
use App\Models\User;
use App\Services\MemberCreditService;
use App\Support\SafePermission;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Kartu piutang anggota: riwayat belanja kredit, pembayaran, retur, dan hapus buku dengan saldo berjalan.
 */
class MemberCreditCard extends Page
{
    protected static string $resource = MemberReceivableResource::class;

    protected string $view = 'filament.member-credit.card';

    public Member $member;

    public static function canAccess(array $parameters = []): bool
    {
        $user = Auth::user();

        return $user instanceof User && SafePermission::userCanAny($user, [
            MemberCreditService::PERMISSION_VIEW_REPORT,
            MemberCreditService::PERMISSION_RECEIVE_PAYMENT,
        ]);
    }

    public function mount(Member|int|string $member): void
    {
        // Parameter rute bisa sudah berupa model; anggota koperasi lain tidak bisa dibuka lewat URL.
        $this->member = Member::query()
            ->where('cooperative_id', Filament::getTenant()?->getKey())
            ->findOrFail($member instanceof Member ? $member->getKey() : $member);
    }

    public function getTitle(): string
    {
        return 'Kartu Piutang: '.$this->member->full_name;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function ledger(): Collection
    {
        return app(MemberCreditService::class)->ledger($this->member);
    }

    /**
     * @return array{limit: float, used: float, available: float, next_due_date: string|null, has_overdue: bool, eligible: bool, reason: string|null}
     */
    public function summary(): array
    {
        return app(MemberCreditService::class)->summary($this->member->refresh());
    }

    protected function getHeaderActions(): array
    {
        return [
            ReceivePaymentAction::make(memberId: (int) $this->member->id)
                ->after(fn () => $this->member->refresh()),
            Action::make('export')
                ->label('Ekspor Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->action(fn () => Excel::download(
                    new MemberCreditSheetExport(
                        'Kartu Piutang',
                        ['Tanggal', 'Jenis', 'Keterangan', 'Debit', 'Kredit', 'Saldo'],
                        $this->ledger()->map(fn (array $row): array => [
                            $row['date']->format('d/m/Y H:i'),
                            $row['type'],
                            $row['description'],
                            $row['debit'],
                            $row['credit'],
                            $row['balance'],
                        ])->all(),
                    ),
                    'Kartu_Piutang_'.str($this->member->member_number ?: $this->member->id)->slug().'_'.now()->format('Y-m-d').'.xlsx',
                )),
            Action::make('back')
                ->label('Kembali')
                ->color('gray')
                ->url(MemberReceivableResource::getUrl('index')),
        ];
    }
}
