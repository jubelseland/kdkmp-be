<?php

namespace App\Http\Controllers;

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class JournalEntryPdfController extends Controller
{
    public function show(JournalEntry $journalEntry): Response
    {
        /** @var User $user */
        $user = Auth::user();

        abort_if(
            $user->cooperative_id !== $journalEntry->cooperative_id,
            403,
            'Akses ditolak.'
        );

        $journalEntry->load([
            'cooperative',
            'details.chartOfAccount',
            'postedByUser:id,name',
            'reversedByUser:id,name',
        ]);

        $logoDataUri = $this->resolveLogoDataUri($journalEntry->cooperative);

        $pdf = Pdf::loadView('pdf.journal-entry', [
            'journal' => $journalEntry,
            'logoDataUri' => $logoDataUri,
        ])->setPaper('a4');

        $filename = 'Jurnal-'.str_replace('/', '_', $journalEntry->journal_number).'.pdf';

        return $pdf->stream($filename);
    }

    private function resolveLogoDataUri(?Cooperative $cooperative): string
    {
        // Coba logo yang diunggah koperasi dari S3
        if ($cooperative?->logo) {
            try {
                $content = Storage::disk('s3')->get($cooperative->logo);
                $mime = Storage::disk('s3')->mimeType($cooperative->logo) ?: 'image/png';

                return 'data:'.$mime.';base64,'.base64_encode($content);
            } catch (\Throwable) {
                // Lanjut ke default
            }
        }

        // Fallback berdasarkan tipe koperasi
        $type = $cooperative?->type ?? CooperativeType::KDKMP;
        $filename = $type === CooperativeType::Umum ? 'logo-koperasi.png' : 'logo-kdkmp.png';
        $path = public_path('assets/logos/'.$filename);

        if (file_exists($path)) {
            return 'data:image/png;base64,'.base64_encode(file_get_contents($path));
        }

        return '';
    }
}
