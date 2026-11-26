<?php

namespace Tests\Feature;

use App\Billing\Credits;
use App\Billing\Money;
use App\Enums\CreditTransactionType;
use App\Enums\GenerationStatus;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class BillingModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_relationships_are_wired_up(): void
    {
        $user = User::factory()->create();
        $generation = Generation::factory()->succeeded()->for($user)->create();
        $event = WebhookEvent::factory()->create(['generation_id' => $generation->id]);
        $charge = CreditTransaction::factory()->create([
            'user_id' => $user->id,
            'generation_id' => $generation->id,
            'type' => CreditTransactionType::GenerationCharge,
            'amount_nano' => -$generation->charged_nano,
        ]);

        $this->assertTrue($user->generations->first()->is($generation));
        $this->assertTrue($generation->user->is($user));
        $this->assertTrue($generation->webhookEvents->first()->is($event));
        $this->assertTrue($event->generation->is($generation));
        $this->assertTrue($generation->charge->is($charge));
        $this->assertTrue($user->creditTransactions->contains($charge));
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertTrue($generation->isFinal());
    }

    public function test_a_generation_can_only_be_charged_once(): void
    {
        $generation = Generation::factory()->succeeded()->create();

        $attributes = [
            'user_id' => $generation->user_id,
            'generation_id' => $generation->id,
            'type' => CreditTransactionType::GenerationCharge,
            'amount_nano' => -1,
            'balance_after_nano' => 0,
        ];

        CreditTransaction::query()->create($attributes);

        $this->expectException(QueryException::class);

        CreditTransaction::query()->create($attributes);
    }

    public function test_webhook_event_ids_are_unique(): void
    {
        WebhookEvent::factory()->create(['event_id' => 'evt_1']);

        $this->expectException(QueryException::class);

        WebhookEvent::factory()->create(['event_id' => 'evt_1']);
    }

    public function test_purchases_may_repeat_without_a_generation(): void
    {
        $user = User::factory()->create();
        $credits = new Credits;

        $credits->purchase($user, 5);
        $credits->purchase($user, 10);

        $this->assertSame(15 * Money::NANO_PER_DOLLAR, $user->fresh()->balance_nano);
        $this->assertSame(2, $user->creditTransactions()->count());
        $this->assertSame(
            15 * Money::NANO_PER_DOLLAR,
            $user->creditTransactions()->latest('id')->first()->balance_after_nano,
        );
    }

    public function test_unknown_credit_package_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Credits)->purchase(User::factory()->create(), 7);
    }

    public function test_available_balance_reserves_active_generations(): void
    {
        $user = User::factory()->withBalance(1_000_000_000)->create();

        Generation::factory()->queued()->for($user)->create(['max_charge_nano' => 300_000_000]);
        Generation::factory()->processing()->for($user)->create(['max_charge_nano' => 200_000_000]);
        Generation::factory()->succeeded()->for($user)->create(['max_charge_nano' => 900_000_000]);
        Generation::factory()->failed()->for($user)->create(['max_charge_nano' => 900_000_000]);

        $this->assertSame(500_000_000, $user->availableBalanceNano());
    }
}
