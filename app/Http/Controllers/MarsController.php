<?php

namespace App\Http\Controllers;

use App\Support\LandingMars;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarsController extends Controller
{
    public function show(Request $request)
    {
        $times = LandingMars::timings();
        $record = app()->isLocal() && $request->boolean('rekam');

        $lines = [];
        $i = 0;
        foreach (LandingMars::stanzas() as $stanza => $texts) {
            foreach ($texts as $text) {
                $lines[] = ['text' => $text, 'stanza' => $stanza, 't' => $times[$i] ?? null];
                $i++;
            }
        }

        return view('pages.mars', [
            'stanzas' => LandingMars::stanzas(),
            'config' => [
                'lines' => $lines,
                'calibrated' => $times !== null,
                // Lirik hanya disorot bila waktunya sudah direkam; di lokal boleh memakai perkiraan untuk uji coba.
                'sync' => $times !== null || app()->isLocal(),
                'local' => app()->isLocal(),
                'record' => $record,
                'saveUrl' => route('tentang.mars.waktu'),
                'token' => csrf_token(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(app()->isLocal(), 404);

        $data = $request->validate([
            'times' => ['required', 'array', 'size:'.LandingMars::lineCount()],
            'times.*' => ['required', 'numeric', 'min:0'],
        ]);

        LandingMars::save($data['times']);

        return response()->json(['saved' => true]);
    }
}
