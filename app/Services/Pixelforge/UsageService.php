<?php

namespace App\Services\Pixelforge;

use App\Billing\Money;
use App\Services\Pixelforge\Concerns\LogsPixelforgeActivity;
use App\Services\Pixelforge\Exceptions\PixelforgeException;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Pixelforge's own record of what it billed, from `GET /v1/usage`.
 *
 * This is the source of truth for provider costs, per UTC day of completion,
 * for the API key in use. Our recorded costs are reconciled against it.
 */
class UsageService
{
    use LogsPixelforgeActivity;

    /** The longest range Pixelforge accepts in one request. */
    public const MAX_DAYS = 92;

    public function __construct(
        private readonly PixelforgeClient $client,
        private readonly PixelforgeAuthenticator $authenticator,
    ) {}

    /**
     * Usage per UTC day, keyed by `YYYY-MM-DD`, or null when it can't be
     * fetched (no key configured, or the request failed).
     *
     * Ranges longer than {@see MAX_DAYS} are shortened to end on `$to`.
     *
     * @return array<string, array{generations: int, cost_nano: int}>|null
     */
    public function daily(Carbon $from, Carbon $to): ?array
    {
        if (! $this->authenticator->hasKey()) {
            return null;
        }

        if ($from->diffInDays($to) >= self::MAX_DAYS) {
            $from = $to->copy()->subDays(self::MAX_DAYS - 1);
        }

        try {
            $response = $this->client->get('usage', [
                'start_date' => $from->toDateString(),
                'end_date' => $to->toDateString(),
            ]);

            return $this->parse((array) $response->json('data'));
        } catch (PixelforgeException|InvalidArgumentException $e) {
            $this->log()->warning('Could not load Pixelforge usage report.', [
                'start_date' => $from->toDateString(),
                'end_date' => $to->toDateString(),
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<string, array{generations: int, cost_nano: int}>
     *
     * @throws InvalidArgumentException When a cost isn't a decimal string.
     */
    private function parse(array $rows): array
    {
        $days = [];

        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['date'] ?? null)) {
                continue;
            }

            $days[$row['date']] = [
                'generations' => (int) ($row['generations'] ?? 0),
                // cost_usd is an exact 9-decimal string; never go through floats.
                'cost_nano' => Money::fromDollarString((string) ($row['cost_usd'] ?? '0')),
            ];
        }

        return $days;
    }
}
