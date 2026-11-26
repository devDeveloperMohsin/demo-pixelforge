<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Sparkles, Wallet } from '@lucide/vue';
import { computed } from 'vue';
import { store } from '@/actions/App/Http/Controllers/GenerationController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import CostEstimate from '@/components/generation/CostEstimate.vue';
import GenerationList from '@/components/generation/GenerationList.vue';
import QualityPicker from '@/components/generation/QualityPicker.vue';
import ReferenceImagesInput from '@/components/generation/ReferenceImagesInput.vue';
import SizePicker from '@/components/generation/SizePicker.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useGenerationPolling } from '@/composables/useGenerationPolling';
import { estimate as buildEstimate } from '@/lib/estimate';
import { toNano } from '@/lib/money';
import { dashboard } from '@/routes';
import { index as creditsIndex } from '@/routes/credits';
import { index as historyIndex } from '@/routes/generations';
import type {
    Billing,
    Generation,
    GenerationQuality,
    GenerationSize,
    Pricing,
} from '@/types/generation';

const props = defineProps<{
    pricing: Pricing;
    markup_bps: number;
    sizes: GenerationSize[];
    qualities: GenerationQuality[];
    max_reference_images: number;
    generations: Generation[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Generate', href: dashboard() }],
    },
});

const MAX_PROMPT_LENGTH = 4000;

const page = usePage();
const billing = computed(() => page.props.billing as Billing | null);

const form = useForm<{
    prompt: string;
    size: GenerationSize;
    quality: GenerationQuality;
    reference_images: string[];
}>({
    prompt: '',
    size: '1024x1024',
    quality: 'medium',
    reference_images: [],
});

const referenceCount = computed(
    () => form.reference_images.filter((url) => url.trim() !== '').length,
);

const estimate = computed(() =>
    buildEstimate(
        form.prompt,
        form.size,
        form.quality,
        referenceCount.value,
        props.pricing,
        props.markup_bps,
    ),
);

const available = computed(() => toNano(billing.value?.available_nano));
const canAfford = computed(() => available.value >= estimate.value.chargeMax);

const canSubmit = computed(
    () => !form.processing && form.prompt.trim().length > 0 && canAfford.value,
);

const submit = () => {
    form.transform((data) => ({
        ...data,
        reference_images: data.reference_images
            .map((url) => url.trim())
            .filter((url) => url !== ''),
    })).post(store.url(), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
};

const errors = computed(() => form.errors as Record<string, string>);

useGenerationPolling(() => props.generations, ['generations', 'billing']);
</script>

<template>
    <Head title="Generate" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <form
            class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]"
            @submit.prevent="submit"
        >
            <Card>
                <CardHeader>
                    <CardTitle>Generate an image</CardTitle>
                    <CardDescription>
                        Describe what you want, pick a size and quality, and
                        optionally add reference images to guide the style.
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-6">
                    <div class="grid gap-2">
                        <Label for="prompt">Prompt</Label>
                        <Textarea
                            id="prompt"
                            v-model="form.prompt"
                            rows="5"
                            :maxlength="MAX_PROMPT_LENGTH"
                            placeholder="A lighthouse on a cliff at dawn, oil painting…"
                        />
                        <div class="flex items-start justify-between gap-4">
                            <InputError :message="errors.prompt" />
                            <span
                                class="ml-auto text-xs text-muted-foreground tabular-nums"
                            >
                                {{ form.prompt.length }} /
                                {{ MAX_PROMPT_LENGTH }}
                            </span>
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label>Size</Label>
                        <SizePicker v-model="form.size" :sizes="sizes" />
                        <InputError :message="errors.size" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Quality</Label>
                        <QualityPicker
                            v-model="form.quality"
                            :qualities="qualities"
                        />
                        <InputError :message="errors.quality" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Reference images (optional)</Label>
                        <ReferenceImagesInput
                            v-model="form.reference_images"
                            :max="max_reference_images"
                            :errors="errors"
                        />
                    </div>
                </CardContent>
            </Card>

            <Card class="lg:sticky lg:top-4">
                <CardHeader>
                    <CardTitle>Cost</CardTitle>
                    <CardDescription
                        v-if="billing"
                        class="flex items-center gap-1"
                    >
                        <Wallet class="size-4" />
                        Available credits:
                        <MoneyAmount
                            :nano="billing.available_nano"
                            class="font-medium text-foreground"
                        />
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <CostEstimate
                        :estimate="estimate"
                        :markup-bps="markup_bps"
                    />

                    <Alert
                        v-if="!canAfford || errors.credits"
                        variant="destructive"
                    >
                        <AlertTitle>Not enough credits</AlertTitle>
                        <AlertDescription>
                            <p>
                                {{
                                    errors.credits ??
                                    "Your available credits don't cover the maximum this generation could cost."
                                }}
                            </p>
                            <Link
                                :href="creditsIndex()"
                                class="mt-1 inline-block font-medium underline"
                            >
                                Buy credits
                            </Link>
                        </AlertDescription>
                    </Alert>

                    <Button
                        type="submit"
                        class="w-full"
                        :disabled="!canSubmit"
                        data-test="generate-image-button"
                    >
                        <Spinner v-if="form.processing" />
                        <Sparkles v-else class="size-4" />
                        Generate
                    </Button>
                </CardContent>
            </Card>
        </form>

        <section class="space-y-4">
            <div class="flex items-end justify-between">
                <Heading
                    variant="small"
                    title="Recent generations"
                    description="Status updates automatically while images are being made."
                />
                <Link
                    v-if="generations.length > 0"
                    :href="historyIndex()"
                    class="text-sm underline"
                >
                    View all
                </Link>
            </div>

            <div
                v-if="generations.length === 0"
                class="rounded-xl border border-dashed py-12 text-center text-sm text-muted-foreground"
            >
                Images you generate will show up here.
            </div>
            <GenerationList v-else :generations="generations" />
        </section>
    </div>
</template>
