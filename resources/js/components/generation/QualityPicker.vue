<script setup lang="ts">
import type { GenerationQuality } from '@/types/generation';

defineProps<{ qualities: GenerationQuality[] }>();

const model = defineModel<GenerationQuality>({ required: true });

const hints: Record<GenerationQuality, string> = {
    low: 'Fastest, cheapest',
    medium: 'Balanced',
    high: 'Most detail',
};
</script>

<template>
    <div
        class="grid grid-cols-3 gap-1 rounded-lg bg-muted p-1"
        role="radiogroup"
        aria-label="Quality"
    >
        <button
            v-for="quality in qualities"
            :key="quality"
            type="button"
            role="radio"
            :aria-checked="model === quality"
            :class="[
                'rounded-md px-3 py-2 text-sm transition-colors',
                model === quality
                    ? 'bg-background font-medium shadow-sm'
                    : 'text-muted-foreground hover:text-foreground',
            ]"
            @click="model = quality"
        >
            <span class="block capitalize">{{ quality }}</span>
            <span class="block text-xs font-normal text-muted-foreground">
                {{ hints[quality] }}
            </span>
        </button>
    </div>
</template>
