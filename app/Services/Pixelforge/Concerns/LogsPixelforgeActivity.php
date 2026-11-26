<?php

namespace App\Services\Pixelforge\Concerns;

use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

/**
 * Gives a class access to the dedicated Pixelforge log channel
 * (storage/logs/pixelforge.log by default), keeping integration noise out of
 * the main application log.
 */
trait LogsPixelforgeActivity
{
    protected function log(): LoggerInterface
    {
        return Log::channel(config('pixelforge.log_channel'));
    }
}
