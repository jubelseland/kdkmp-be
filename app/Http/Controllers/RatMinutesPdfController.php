<?php

namespace App\Http\Controllers;

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\RatMeeting;
use App\Models\User;
use App\Services\RatAttendanceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class RatMinutesPdfController extends Controller
{
    public function show(RatMeeting $ratMeeting): Response
    {
        /** @var User $user */
        $user = Auth::user();

        abort_unless($user->can('View:RatMeeting') && $user->cooperative_id === $ratMeeting->cooperative_id, 403, 'Akses ditolak.');
        abort_unless($ratMeeting->isRatified(), 404, 'Berita acara tersedia setelah rapat disahkan.');

        $ratMeeting->load(['cooperative', 'agendaItems', 'attendees' => fn ($query) => $query->orderBy('member_number')]);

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
        $path = public_path('assets/logos/'.($cooperative?->type === CooperativeType::Umum ? 'logo-koperasi.png' : 'logo-kdkmp.png'));

        return file_exists($path) ? 'data:image/png;base64,'.base64_encode(file_get_contents($path)) : '';
    }
}
