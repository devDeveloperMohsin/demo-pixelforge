<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import GenerationImage from '@/components/generation/GenerationImage.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useGenerationPolling } from '@/composables/useGenerationPolling';
import { formatUsd, tokenCost, toNano } from '@/lib/money';
import { dashboard } from '@/routes';
import { index } from '@/routes/generations';
import type { Generation, RateKey } from '@/types/generation';

const props = defineProps<{ generation: Generation }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Generate', href: dashboard() },
            { title: 'History', href: index() },
            { title: 'Generation', href: index() },
        ],
    },
});

useGenerationPolling(() => [props.generation], ['generation']);

const rows: { key: RateKey; label: string }[] = [
    { key: 'input_text_tokens', label: 'Prompt text' },
    { key: 'input_image_tokens', label: 'Reference images' },
    { key: 'output_tokens', label: 'Image output' },
    { key: 'reasoning_tokens', label: 'Reasoning' },
];

const usageRows = computed(() => {
    const { usage, rates } = props.generation;

    if (!usage || !rates) {
        return [];
    }

    return rows.map(({ key, label }) => ({
        label,
        tokens: usage[key],
        rate: rates[key],
        cost: tokenCost(usage[key], rates[key]),
    }));
});

const fee = computed(
    () =>
        toNano(props.generation.charged_nano) -
        toNano(props.generation.provider_cost_nano),
);

const format = (value: string | null) =>
    value
        ? new Intl.DateTimeFormat(undefined, {
              dateStyle: 'medium',
              timeStyle: 'medium',
          }).format(new Date(value))
        : null;

const timeline = computed(() =>
    [
        { label: 'Created', at: format(props.generation.created_at) },
        {
            label: 'Started processing',
            at: format(props.generation.started_at),
        },
        {
            label:
                props.generation.status === 'failed' ? 'Failed' : 'Completed',
            at: format(props.generation.completed_at),
        },
    ].filter((entry) => entry.at !== null),
);
</script>

<template>
    <Head :title="`Generation #${generation.id}`" />

    <div class="grid items-start gap-6 p-4 lg:grid-cols-[minmax(0,1fr)_24rem]">
        <div class="space-y-6">
            <GenerationImage
                :generation="generation"
                :class="[
                    'w-full max-w-xl',
                    generation.size === '1536x1024'
                        ? 'aspect-[3/2]'
                        : generation.size === '1024x1536'
                          ? 'aspect-[2/3] max-w-sm'
                          : 'aspect-square',
                ]"
            />

            <Alert v-if="generation.status === 'failed'" variant="destructive">
                <AlertTitle>
                    Generation failed — you were not charged
                </AlertTitle>
                <AlertDescription>
                    {{ generation.error_message ?? 'Something went wrong.' }}
                    <span v-if="generation.error_code" class="block text-xs">
                        Code: {{ generation.error_code }}
                    </span>
                </AlertDescription>
            </Alert>

            <Card>
                <CardHeader>
                    <CardTitle class="flex items-center gap-3">
                        Prompt
                        <StatusBadge :status="generation.status" />
                    </CardTitle>
                    <CardDescription>
                        {{ generation.size }} · {{ generation.quality }}
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <p class="text-sm whitespace-pre-wrap">
                        {{ generation.prompt }}
                    </p>
                    <div v-if="generation.reference_images.length > 0">
                        <p class="mb-1 text-sm font-medium">Reference images</p>
                        <ul class="space-y-1 text-sm">
                            <li
                                v-for="url in generation.reference_images"
                                :key="url"
                            >
                                <a
                                    :href="url"
                                    target="_blank"
                                    rel="noopener"
                                    class="break-all text-muted-foreground underline"
                                >
                                    {{ url }}
                                </a>
                            </li>
                        </ul>
                    </div>
                </CardContent>
            </Card>
        </div>

        <div class="space-y-6">
            <Card>
                <CardHeader>
                    <CardTitle>Cost</CardTitle>
                    <CardDescription v-if="generation.status === 'succeeded'">
                        Final price for this generation.
                    </CardDescription>
                    <CardDescription v-else-if="generation.status === 'failed'">
                        Failed generations are free.
                    </CardDescription>
                    <CardDescription v-else>
                        Final price is set when the image is finished.
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-4 text-sm">
                    <dl class="space-y-2">
                        <div class="flex justify-between">
                            <dt class="text-muted-foreground">Estimated</dt>
                            <dd>
                                <MoneyAmount
                                    :nano="generation.estimated_charge_nano"
                                />
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-muted-foreground">Maximum</dt>
                            <dd>
                                <MoneyAmount
                                    :nano="generation.max_charge_nano"
                                />
                            </dd>
                        </div>
                        <div class="flex justify-between font-medium">
                            <dt>Charged</dt>
                            <dd>
                                <template v-if="generation.status === 'failed'">
                                    {{ formatUsd(0) }}
                                </template>
                                <MoneyAmount
                                    v-else
                                    :nano="generation.charged_nano"
                                    placeholder="Pending"
                                />
                            </dd>
                        </div>
                    </dl>

                    <table
                        v-if="usageRows.length > 0"
                        class="w-full text-left text-xs"
                    >
                        <thead class="text-muted-foreground">
                            <tr>
                                <th class="py-1 font-medium">Usage</th>
                                <th class="py-1 text-right font-medium">
                                    Tokens
                                </th>
                                <th class="py-1 text-right font-medium">
                                    $/1M
                                </th>
                                <th class="py-1 text-right font-medium">
                                    Cost
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="row in usageRows" :key="row.label">
                                <td class="py-1.5">{{ row.label }}</td>
                                <td class="py-1.5 text-right tabular-nums">
                                    {{ row.tokens.toLocaleString() }}
                                </td>
                                <td class="py-1.5 text-right tabular-nums">
                                    {{ row.rate }}
                                </td>
                                <td class="py-1.5 text-right">
                                    <MoneyAmount :nano="row.cost" />
                                </td>
                            </tr>
                        </tbody>
                        <tfoot class="border-t">
                            <tr>
                                <td colspan="3" class="py-1.5">
                                    Pixelforge cost
                                </td>
                                <td class="py-1.5 text-right">
                                    <MoneyAmount
                                        :nano="generation.provider_cost_nano"
                                    />
                                </td>
                            </tr>
                            <tr>
                                <td colspan="3" class="py-1.5">
                                    Service fee ({{
                                        generation.markup_bps / 100
                                    }}%)
                                </td>
                                <td class="py-1.5 text-right">
                                    <MoneyAmount :nano="fee" />
                                </td>
                            </tr>
                            <tr class="font-medium">
                                <td colspan="3" class="py-1.5">Total</td>
                                <td class="py-1.5 text-right">
                                    <MoneyAmount
                                        :nano="generation.charged_nano"
                                    />
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Timeline</CardTitle>
                </CardHeader>
                <CardContent>
                    <ol class="space-y-2 text-sm">
                        <li
                            v-for="entry in timeline"
                            :key="entry.label"
                            class="flex justify-between gap-4"
                        >
                            <span class="text-muted-foreground">
                                {{ entry.label }}
                            </span>
                            <span>{{ entry.at }}</span>
                        </li>
                    </ol>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
