<?php

namespace App\Http\Controllers;

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\RatMeeting;
use App\Models\User;
use App\Services\RatAttendanceService;
use App\Support\PermissionTeam;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class RatMinutesPdfController extends Controller
{
    public function show(RatMeeting $ratMeeting): Response
    {
        /** @var User $user */
        $user = Auth::user();

        $sameCooperative = $user->isSuperAdmin()
            || ($user->canAccessDinasWorkspace() && ! $user->isCooperativeUser())
            || (int) $user->cooperative_id === (int) $ratMeeting->cooperative_id;

        abort_unless($sameCooperative, 403, 'Akses ditolak.');

        // Peran terikat team (koperasi sendiri, atau global untuk dinas); rute ini di luar panel sehingga team harus diaktifkan manual.
        PermissionTeam::activate(PermissionTeam::forUser($user));

        $canOpen = $user->can('View:RatMeeting') || $user->can('Update:RatMeeting');

        abort_unless($canOpen && $sameCooperative, 403, 'Akses ditolak.');
        abort_unless($ratMeeting->isRatified(), 404, 'Berita acara tersedia setelah rapat disahkan.');

        $ratMeeting->load(['cooperative.village.district', 'agendaItems', 'attendees' => fn ($query) => $query->orderBy('member_number')]);

        $quorum = app(RatAttendanceService::class)->quorum($ratMeeting);
        $cooperative = $ratMeeting->cooperative;

        $pdf = Pdf::loadView('pdf.rat-minutes', [
            'meeting' => $ratMeeting,
            'cooperative' => $cooperative,
            'quorum' => $quorum,
            'logoDataUri' => $this->logoDataUri($cooperative),
        ])->setPaper('a4');

        return $pdf->stream("Berita-Acara-RAT-{$ratMeeting->fiscal_year}.pdf");
    }

    private function logoDataUri(?Cooperative $cooperative): string
    {
        if ($cooperative?->logo) {
            try {
                $disk = Storage::disk('s3');

                return 'data:'.($disk->mimeType($cooperative->logo) ?: 'image/png').';base64,'.base64_encode($disk->get($cooperative->logo));
            } catch (\Throwable) {
                // Lanjut ke logo bawaan
            }
        }

        $path = public_path('assets/logos/'.($cooperative?->type === CooperativeType::Umum ? 'logo-koperasi.png' : 'logo-kdkmp.png'));

        return file_exists($path) ? 'data:image/png;base64,'.base64_encode(file_get_contents($path)) : '';
    }
}
