<?php

namespace App\Http\Controllers;

use App\Support\LandingMars;

class MarsController extends Controller
{
    public function show()
    {
        $times = LandingMars::timings();

        $lines = [];
        foreach (LandingMars::stanzas() as $texts) {
            foreach ($texts as $text) {
                $lines[] = ['text' => $text];
            }
        }

        return view('pages.mars', [
            'stanzas' => LandingMars::stanzas(),
            'config' => [
                'lines' => $lines,
                // Tanpa waktu yang cocok, lirik tampil biasa tanpa sorotan.
                'starts' => $times,
            ],
        ]);
    }
}
