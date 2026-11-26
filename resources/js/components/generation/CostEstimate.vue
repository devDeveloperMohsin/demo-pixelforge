<script setup lang="ts">
import MoneyAmount from '@/components/MoneyAmount.vue';
import type { Estimate } from '@/lib/estimate';

defineProps<{
    estimate: Estimate;
    markupBps: number;
}>();

const fmt = (n: number) => new Intl.NumberFormat().format(n);
</script>

<template>
    <div class="space-y-4 text-sm">
        <div>
            <p class="text-muted-foreground">Estimated price</p>
            <p class="text-3xl font-semibold tracking-tight">
                <MoneyAmount :nano="estimate.charge" />
            </p>
            <p class="text-muted-foreground">
                Up to
                <MoneyAmount
                    :nano="estimate.chargeMax"
                    class="text-foreground"
                />
                at most
            </p>
        </div>

        <ul
            class="divide-y rounded-lg border text-sm"
            aria-label="Cost breakdown"
        >
            <li
                v-for="line in estimate.lines"
                :key="line.key"
                class="flex items-start justify-between gap-3 px-3 py-2"
            >
                <div>
                    <p>{{ line.label }}</p>
                    <p class="text-xs text-muted-foreground">
                        <template v-if="line.exact">
                            {{ fmt(line.tokens) }} tokens
                        </template>
                        <template v-else>
                            ~{{ fmt(line.tokens) }} tokens (up to
                            {{ fmt(line.tokensMax) }})
                        </template>
                    </p>
                </div>
                <MoneyAmount :nano="line.cost" class="text-muted-foreground" />
            </li>
        </ul>

        <p class="text-xs text-muted-foreground">
            Includes a {{ markupBps / 100 }}% service fee. Prompt and reasoning
            token counts are only known once the image is finished, so the final
            price may differ from this estimate. Failed generations are free.
        </p>
    </div>
</template>
