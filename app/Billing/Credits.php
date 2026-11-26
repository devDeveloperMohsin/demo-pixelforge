<?php

namespace App\Billing;

use App\Enums\CreditTransactionType;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Writes to the credit ledger and keeps users.balance_nano in step with it.
 */
class Credits
{
    /**
     * Fake purchase: add a fixed package of credits to the user's balance.
     */
    public function purchase(User $user, int $dollars): CreditTransaction
    {
        if (! in_array($dollars, config('pixelforge.credit_packages'), true)) {
            throw new InvalidArgumentException("Unknown credit package [{$dollars}].");
        }

        return DB::transaction(function () use ($user, $dollars) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            $amount = $dollars * Money::NANO_PER_DOLLAR;
            $locked->balance_nano += $amount;
            $locked->save();

            $transaction = $locked->creditTransactions()->create([
                'type' => CreditTransactionType::Purchase,
                'amount_nano' => $amount,
                'balance_after_nano' => $locked->balance_nano,
                'description' => sprintf('Purchased $%d of credits', $dollars),
            ]);

            $user->balance_nano = $locked->balance_nano;

            return $transaction;
        });
    }

    /**
     * Charge the user for a succeeded generation, exactly once.
     *
     * Call this inside the transaction that settled the generation, with the
     * generation row locked, so concurrent webhooks and polls are serialised.
     * If a charge already exists it is returned unchanged; the unique
     * (generation_id, type) index is the last line of defence against a
     * double charge and makes the surrounding transaction roll back.
     *
     * @throws LogicException When the generation has no settled charge amount.
     */
    public function chargeForGeneration(Generation $generation): CreditTransaction
    {
        if ($generation->charged_nano === null) {
            throw new LogicException("Generation [{$generation->id}] has no charge to record.");
        }

        $existing = CreditTransaction::query()
            ->where('generation_id', $generation->id)
            ->where('type', CreditTransactionType::GenerationCharge)
            ->first();

        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($generation) {
            $user = User::query()->lockForUpdate()->findOrFail($generation->user_id);

            // The worst case was reserved when the generation was created, so
            // the actual (never higher) charge is always covered.
            $user->balance_nano -= $generation->charged_nano;
            $user->save();

            return $user->creditTransactions()->create([
                'generation_id' => $generation->id,
                'type' => CreditTransactionType::GenerationCharge,
                'amount_nano' => -$generation->charged_nano,
                'balance_after_nano' => $user->balance_nano,
                'description' => "Image generation #{$generation->id}",
            ]);
        });
    }
}
