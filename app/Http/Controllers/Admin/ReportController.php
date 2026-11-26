<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Generation;
use App\Services\Pixelforge\UsageService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class ReportController extends Controller
{
    /**
     * Charged vs provider cost vs profit per UTC day and per user. Only
     * succeeded generations count, bucketed by the day Pixelforge completed them.
     */
    public function index(Request $request, UsageService $usage): Response
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $to = Carbon::parse($validated['end_date'] ?? now('UTC')->toDateString(), 'UTC')->startOfDay();
        $from = isset($validated['start_date'])
            ? Carbon::parse($validated['start_date'], 'UTC')->startOfDay()
            : $to->copy()->subDays(29);

        if ($from->diffInDays($to) >= UsageService::MAX_DAYS) {
            $from = $to->copy()->subDays(UsageService::MAX_DAYS - 1);
        }

        // Aggregate rows aren't generations, so query the base builder (plain rows).
        $base = fn () => Generation::query()
            ->succeeded()
            ->where('completed_at', '>=', $from)
            ->where('completed_at', '<', $to->copy()->addDay())
            ->toBase();

        $sums = 'COUNT(*) as generations, SUM(charged_nano) as charged_nano, SUM(provider_cost_nano) as provider_cost_nano';

        $dailyRows = $base()
            ->selectRaw("DATE(completed_at) as day, {$sums}")
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $theirs = $usage->daily($from, $to);

        $days = [];
        $totals = ['generations' => 0, 'charged' => 0, 'provider_cost' => 0];

        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            $key = $day->toDateString();
            $row = $dailyRows->get($key);

            $charged = (int) ($row->charged_nano ?? 0);
            $cost = (int) ($row->provider_cost_nano ?? 0);
            $count = (int) ($row->generations ?? 0);

            $totals['generations'] += $count;
            $totals['charged'] += $charged;
            $totals['provider_cost'] += $cost;

            $days[] = [
                'date' => $key,
                'generations' => $count,
                'charged_nano' => (string) $charged,
                'provider_cost_nano' => (string) $cost,
                'profit_nano' => (string) ($charged - $cost),
                'pixelforge' => $theirs === null ? null : [
                    'generations' => $theirs[$key]['generations'] ?? 0,
                    'cost_nano' => (string) ($theirs[$key]['cost_nano'] ?? 0),
                    'matches' => ($theirs[$key]['cost_nano'] ?? 0) === $cost
                        && ($theirs[$key]['generations'] ?? 0) === $count,
                ],
            ];
        }

        $users = $base()
            ->join('users', 'users.id', '=', 'generations.user_id')
            ->selectRaw("users.id as user_id, users.name, users.email, {$sums}")
            ->groupBy('users.id', 'users.name', 'users.email')
            ->orderByDesc(DB::raw('SUM(charged_nano)'))
            ->get()
            ->map(fn (stdClass $row) => $this->presentRow($row, ['user_id' => (int) $row->user_id, 'name' => $row->name, 'email' => $row->email]));

        $breakdown = $base()
            ->join('users', 'users.id', '=', 'generations.user_id')
            ->selectRaw("DATE(completed_at) as day, users.id as user_id, users.name, {$sums}")
            ->groupBy('day', 'users.id', 'users.name')
            ->orderByDesc('day')
            ->orderBy('users.name')
            ->get()
            ->map(fn (stdClass $row) => $this->presentRow($row, ['date' => $row->day, 'user_id' => (int) $row->user_id, 'name' => $row->name]));

        return Inertia::render('admin/Report', [
            'start_date' => $from->toDateString(),
            'end_date' => $to->toDateString(),
            'totals' => [
                'generations' => $totals['generations'],
                'charged_nano' => (string) $totals['charged'],
                'provider_cost_nano' => (string) $totals['provider_cost'],
                'profit_nano' => (string) ($totals['charged'] - $totals['provider_cost']),
            ],
            'days' => $days,
            'users' => $users,
            'breakdown' => $breakdown,
            'reconciliation_available' => $theirs !== null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function presentRow(stdClass $row, array $extra): array
    {
        $charged = (int) $row->charged_nano;
        $cost = (int) $row->provider_cost_nano;

        return [
            ...$extra,
            'generations' => (int) $row->generations,
            'charged_nano' => (string) $charged,
            'provider_cost_nano' => (string) $cost,
            'profit_nano' => (string) ($charged - $cost),
        ];
    }
}
