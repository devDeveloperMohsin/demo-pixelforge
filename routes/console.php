<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Safety net for lost webhooks and stuck Pixelforge work (see the command for details).
Schedule::command('pixelforge:sync')->everyMinute()->withoutOverlapping();
