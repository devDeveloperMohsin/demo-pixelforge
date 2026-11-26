<?php

namespace App\Http\Controllers;

use App\Billing\Credits;
use App\Billing\Money;
use App\Enums\CreditTransactionType;
use App\Models\CreditTransaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CreditController extends Controller
{
    public function index(Request $request): Response
    {
        $transactions = $request->user()
            ->creditTransactions()
            ->with('generation:id,uuid,prompt')
            ->latest()
            ->latest('id')
            ->paginate(15)
            ->through(fn (CreditTransaction $transaction) => [
                'id' => $transaction->id,
                'type' => $transaction->type->value,
                'description' => $transaction->description,
                'amount_nano' => (string) $transaction->amount_nano,
                'balance_after_nano' => (string) $transaction->balance_after_nano,
                'generation_id' => $transaction->generation_id,
                'created_at' => $transaction->created_at?->toIso8601String(),
            ]);

        // Lifetime totals across ALL of the user's transactions (not just this page).
        // Purchases are positive amounts; generation charges are stored as negatives.
        $totals = $request->user()
            ->creditTransactions()
            ->toBase()
            ->selectRaw('type, SUM(amount_nano) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $bought = (int) ($totals[CreditTransactionType::Purchase->value] ?? 0);
        $consumed = abs((int) ($totals[CreditTransactionType::GenerationCharge->value] ?? 0));

        // What Pixelforge actually billed for those same generations, i.e. the
        // consumed amount WITHOUT our markup. Each generation stores its own
        // provider cost, so this stays correct if markup_bps changes later.
        $withoutMarkup = (int) $request->user()
            ->generations()
            ->succeeded()
            ->sum('provider_cost_nano');

        return Inertia::render('credits/Index', [
            'summary' => [
                'bought_nano' => (string) $bought,
                'consumed_nano' => (string) $consumed,
                'consumed_without_markup_nano' => (string) $withoutMarkup,
            ],
            'packages' => array_map(fn (int $dollars) => [
                'dollars' => $dollars,
                'nano' => (string) ($dollars * Money::NANO_PER_DOLLAR),
            ], config('pixelforge.credit_packages')),
            'transactions' => $transactions,
        ]);
    }

    public function store(Request $request, Credits $credits): RedirectResponse
    {
        $validated = $request->validate([
            'package' => ['required', 'integer', Rule::in(config('pixelforge.credit_packages'))],
        ]);

        $credits->purchase($request->user(), (int) $validated['package']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Credits added to your account.')]);

        return back();
    }
}
