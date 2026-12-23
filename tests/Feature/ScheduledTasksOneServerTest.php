<?php

use Illuminate\Console\Scheduling\Schedule;

it('menjalankan setiap jadwal di satu server saja agar replica tidak memprosesnya ganda', function (): void {
    $events = app(Schedule::class)->events();

    expect($events)->not->toBeEmpty();

    foreach ($events as $event) {
        expect($event->onOneServer)->toBeTrue("Jadwal tanpa onOneServer(): {$event->command}");
    }
});
