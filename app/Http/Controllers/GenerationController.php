<?php

namespace App\Http\Controllers;

use App\Actions\Generations\CreateGeneration;
use App\Enums\GenerationStatus;
use App\Exceptions\InsufficientCreditsException;
use App\Http\Requests\StoreGenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Models\Generation;
use App\Services\Pixelforge\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    /**
     * Generate page: the prompt form with a live estimate and the latest generations.
     */
    public function create(Request $request, PricingService $pricing): Response
    {
        $recent = $request->user()
            ->generations()
            ->latest()
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(fn (Generation $generation) => (new GenerationResource($generation))->resolve());

        return Inertia::render('Dashboard', [
            'pricing' => $pricing->get(),
            'markup_bps' => (int) config('pixelforge.markup_bps'),
            'sizes' => Generation::SIZES,
            'qualities' => Generation::QUALITIES,
            'max_reference_images' => Generation::MAX_REFERENCE_IMAGES,
            'generations' => $recent,
        ]);
    }

    /**
     * Full history, optionally filtered by status.
     */
    public function index(Request $request): Response
    {
        $status = GenerationStatus::tryFrom((string) $request->query('status'));

        $generations = $request->user()
            ->generations()
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest()
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Generation $generation) => (new GenerationResource($generation))->resolve());

        return Inertia::render('generations/Index', [
            'generations' => $generations,
            'status' => $status?->value,
            'statuses' => array_column(GenerationStatus::cases(), 'value'),
        ]);
    }

    public function show(Request $request, Generation $generation): Response
    {
        abort_unless($generation->user_id === $request->user()->id, 404);

        return Inertia::render('generations/Show', [
            'generation' => (new GenerationResource($generation))->resolve(),
        ]);
    }

    public function store(StoreGenerationRequest $request, CreateGeneration $createGeneration): RedirectResponse
    {
        try {
            $createGeneration->handle(
                $request->user(),
                $request->validated('prompt'),
                $request->validated('size'),
                $request->validated('quality'),
                $request->validated('reference_images') ?? [],
            );
        } catch (InsufficientCreditsException) {
            throw ValidationException::withMessages([
                'credits' => 'You don\'t have enough credits for this generation. Buy more credits to continue.',
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Generation started.')]);

        return to_route('dashboard');
    }
}
