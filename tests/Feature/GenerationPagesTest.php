<?php

namespace Tests\Feature;

use App\Billing\Credits;
use App\Billing\Money;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGenerationJob;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GenerationPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Pricing falls back to config when the endpoint can't be reached.
        config(['pixelforge.api_key' => null]);
        Queue::fake();
        Http::fake(['*/pricing' => Http::response([], 500)]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('generations.index'))->assertRedirect(route('login'));
        $this->post(route('generations.store'), [])->assertRedirect(route('login'));
        $this->get(route('credits.index'))->assertRedirect(route('login'));
    }

    public function test_generate_page_has_pricing_and_only_own_generations(): void
    {
        $user = User::factory()->create();
        $mine = Generation::factory()->for($user)->create();
        Generation::factory()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('pricing.rates')
                ->where('markup_bps', 2500)
                ->has('generations', 1)
                ->where('generations.0.id', $mine->id)
                ->where('billing.balance_nano', '0'));
    }

    public function test_user_can_submit_a_generation_they_can_afford(): void
    {
        $user = User::factory()->withBalance(5 * Money::NANO_PER_DOLLAR)->create();

        $this->actingAs($user)
            ->post(route('generations.store'), [
                'prompt' => str_repeat('a', 400),
                'size' => '1536x1024',
                'quality' => 'high',
                'reference_images' => ['https://example.com/a.png', '', 'https://example.com/b.png'],
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        $generation = $user->generations()->sole();

        $this->assertSame(GenerationStatus::Submitting, $generation->status);
        $this->assertSame(['https://example.com/a.png', 'https://example.com/b.png'], $generation->reference_images);
        // Worst case from the pricing docs: $0.373875 + 25%.
        $this->assertSame(467_343_750, $generation->max_charge_nano);
        $this->assertLessThan($generation->max_charge_nano, $generation->estimated_charge_nano);
        $this->assertNotNull($generation->uuid);
        $this->assertNull($generation->charged_nano);
        Queue::assertPushed(SubmitGenerationJob::class, fn (SubmitGenerationJob $job) => $job->generation->is($generation));
    }

    public function test_generation_is_blocked_when_user_cannot_afford_the_worst_case(): void
    {
        $user = User::factory()->withBalance(100_000_000)->create(); // $0.10

        $this->actingAs($user)
            ->post(route('generations.store'), [
                'prompt' => 'A lighthouse',
                'size' => '1536x1024',
                'quality' => 'high',
            ])
            ->assertSessionHasErrors('credits');

        $this->assertSame(0, $user->generations()->count());
        Queue::assertNothingPushed();
    }

    public function test_in_flight_generations_reserve_credits(): void
    {
        // Enough for exactly one low-quality image at its worst case, not two.
        $user = User::factory()->withBalance(30_000_000)->create();
        $payload = ['prompt' => 'A fox', 'size' => '1024x1024', 'quality' => 'low'];

        $this->actingAs($user)->post(route('generations.store'), $payload)->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('generations.store'), $payload)->assertSessionHasErrors('credits');

        $this->assertSame(1, $user->generations()->count());
    }

    public function test_submission_is_validated(): void
    {
        $user = User::factory()->withBalance(5 * Money::NANO_PER_DOLLAR)->create();

        $this->actingAs($user)
            ->post(route('generations.store'), [
                'prompt' => '',
                'size' => '10x10',
                'quality' => 'ultra',
                'reference_images' => ['not a url', 'https://a.test/1', 'https://a.test/2', 'https://a.test/3', 'https://a.test/4'],
            ])
            ->assertSessionHasErrors(['prompt', 'size', 'quality', 'reference_images']);

        $this->assertSame(0, $user->generations()->count());
    }

    public function test_history_can_be_filtered_by_status(): void
    {
        $user = User::factory()->create();
        Generation::factory()->succeeded()->for($user)->create();
        $failed = Generation::factory()->failed()->for($user)->create();

        $this->actingAs($user)
            ->get(route('generations.index', ['status' => 'failed']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('generations/Index')
                ->has('generations.data', 1)
                ->where('generations.data.0.id', $failed->id)
                ->where('status', 'failed'));
    }

    public function test_generation_detail_is_private(): void
    {
        $generation = Generation::factory()->succeeded()->create();

        $this->actingAs($generation->user)
            ->get(route('generations.show', $generation))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('generations/Show')
                ->where('generation.charged_nano', (string) $generation->charged_nano));

        $this->actingAs(User::factory()->create())
            ->get(route('generations.show', $generation))
            ->assertNotFound();
    }

    public function test_user_can_buy_credits(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('credits.store'), ['package' => 10])->assertRedirect();

        $this->assertSame(10 * Money::NANO_PER_DOLLAR, $user->fresh()->balance_nano);

        $this->actingAs($user)
            ->get(route('credits.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('credits/Index')
                ->has('packages', 3)
                ->has('transactions.data', 1));
    }

    public function test_credits_page_summarises_bought_and_consumed_credits(): void
    {
        $credits = app(Credits::class);
        $user = User::factory()->create();
        $credits->purchase($user, 10);
        $credits->purchase($user, 5);

        $generation = Generation::factory()->succeeded()->for($user)->create([
            'provider_cost_nano' => 305_510_000,
            'charged_nano' => 381_887_500, // provider cost + 25% markup
        ]);
        $credits->chargeForGeneration($generation);

        // Someone else's activity must not leak into the totals.
        $other = User::factory()->create();
        $credits->purchase($other, 25);
        $otherGeneration = Generation::factory()->succeeded()->for($other)->create([
            'provider_cost_nano' => 111_000_000,
            'charged_nano' => 138_750_000,
        ]);
        $credits->chargeForGeneration($otherGeneration);

        $this->actingAs($user)
            ->get(route('credits.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.bought_nano', (string) (15 * Money::NANO_PER_DOLLAR))
                ->where('summary.consumed_nano', '381887500')
                ->where('summary.consumed_without_markup_nano', '305510000'));

        // A user with no history sees zeros.
        $this->actingAs(User::factory()->create())
            ->get(route('credits.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.bought_nano', '0')
                ->where('summary.consumed_nano', '0')
                ->where('summary.consumed_without_markup_nano', '0'));
    }

    public function test_unknown_credit_packages_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('credits.store'), ['package' => 1000])->assertSessionHasErrors('package');

        $this->assertSame(0, $user->fresh()->balance_nano);
    }

    public function test_report_is_admin_only(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.report'))->assertForbidden();
    }

    public function test_report_sums_charged_and_provider_cost_per_day_and_user(): void
    {
        $admin = User::factory()->admin()->create();
        $alice = User::factory()->create(['name' => 'Alice']);

        Generation::factory()->succeeded()->for($alice)->create([
            'provider_cost_nano' => 100,
            'charged_nano' => 125,
            'completed_at' => '2026-11-01 23:59:59',
        ]);
        Generation::factory()->succeeded()->for($alice)->create([
            'provider_cost_nano' => 200,
            'charged_nano' => 250,
            'completed_at' => '2026-11-02 00:00:01',
        ]);
        // Failed generations never count.
        Generation::factory()->failed()->for($alice)->create(['completed_at' => '2026-11-02 01:00:00']);

        $this->actingAs($admin)
            ->get(route('admin.report', ['start_date' => '2026-11-01', 'end_date' => '2026-11-02']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/Report')
                ->where('totals.charged_nano', '375')
                ->where('totals.provider_cost_nano', '300')
                ->where('totals.profit_nano', '75')
                ->has('days', 2)
                ->where('days.0.date', '2026-11-01')
                ->where('days.0.provider_cost_nano', '100')
                ->where('days.1.provider_cost_nano', '200')
                ->where('users.0.name', 'Alice')
                ->where('users.0.generations', 2)
                ->where('reconciliation_available', false));
    }

    public function test_report_reconciles_with_the_pixelforge_usage_report(): void
    {
        config(['pixelforge.api_key' => 'pf_test']);
        Http::fake([
            '*/usage*' => Http::response(['data' => [
                ['date' => '2026-11-01', 'generations' => 1, 'cost_usd' => '0.000000100'],
                ['date' => '2026-11-02', 'generations' => 0, 'cost_usd' => '0.000000000'],
            ]]),
        ]);

        $admin = User::factory()->admin()->create();
        Generation::factory()->succeeded()->create([
            'provider_cost_nano' => 100,
            'charged_nano' => 125,
            'completed_at' => '2026-11-01 12:00:00',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.report', ['start_date' => '2026-11-01', 'end_date' => '2026-11-02']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('reconciliation_available', true)
                ->where('days.0.pixelforge.matches', true)
                ->where('days.1.pixelforge.matches', true));
    }
}
