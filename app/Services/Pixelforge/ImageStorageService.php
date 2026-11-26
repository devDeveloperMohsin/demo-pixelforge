<?php

namespace App\Services\Pixelforge;

use App\Models\Generation;
use App\Services\Pixelforge\Concerns\LogsPixelforgeActivity;
use App\Services\Pixelforge\Exceptions\ServiceUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Keeps our own copy of finished images.
 *
 * Pixelforge's signed image URLs stop working 24 hours after completion, and
 * fetching a fresh URL doesn't extend that. Downloading the PNG once, while
 * the URL is valid, keeps the image visible in the user's history.
 */
class ImageStorageService
{
    use LogsPixelforgeActivity;

    /** Downloads can be large, so they get a longer timeout than API calls. */
    private const DOWNLOAD_TIMEOUT_SECONDS = 30;

    /**
     * Download the generation's image and record where it was stored.
     *
     * @return string|null The stored path, or null if there is nothing (left) to download.
     *
     * @throws ServiceUnavailableException When the download fails and is worth retrying.
     */
    public function store(Generation $generation): ?string
    {
        if ($generation->image_path !== null) {
            return $generation->image_path;
        }

        if ($generation->image_url === null || $generation->image_url_expires_at?->isPast()) {
            $this->log()->notice('No downloadable image for generation.', [
                'generation_uuid' => $generation->uuid,
                'expired' => $generation->image_url !== null,
            ]);

            return null;
        }

        try {
            $response = Http::timeout(self::DOWNLOAD_TIMEOUT_SECONDS)->get($generation->image_url);
        } catch (ConnectionException $e) {
            throw new ServiceUnavailableException('Could not download the generated image.', 'image_download_failed', previous: $e);
        }

        if (! $response->successful() || ! str_starts_with((string) $response->header('Content-Type'), 'image/')) {
            throw new ServiceUnavailableException(
                "Image download returned HTTP {$response->status()}.",
                'image_download_failed',
                $response->status(),
            );
        }

        $path = trim((string) config('pixelforge.images.directory'), '/')."/{$generation->uuid}.png";
        Storage::disk(config('pixelforge.images.disk'))->put($path, $response->body());

        $generation->forceFill(['image_path' => $path])->save();

        $this->log()->info('Stored generated image.', [
            'generation_uuid' => $generation->uuid,
            'path' => $path,
            'bytes' => strlen($response->body()),
        ]);

        return $path;
    }
}
