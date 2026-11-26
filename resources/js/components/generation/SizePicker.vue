<script setup lang="ts">
import type { GenerationSize } from '@/types/generation';

defineProps<{ sizes: GenerationSize[] }>();

const model = defineModel<GenerationSize>({ required: true });

const labels: Record<GenerationSize, string> = {
    '1024x1024': 'Square',
    '1536x1024': 'Landscape',
    '1024x1536': 'Portrait',
};

const shape: Record<GenerationSize, string> = {
    '1024x1024': 'h-8 w-8',
    '1536x1024': 'h-6 w-9',
    '1024x1536': 'h-9 w-6',
};
</script>

<template>
    <div class="grid grid-cols-3 gap-2" role="radiogroup" aria-label="Size">
        <button
            v-for="size in sizes"
            :key="size"
            type="button"
            role="radio"
            :aria-checked="model === size"
            :class="[
                'flex flex-col items-center gap-2 rounded-lg border p-3 text-sm transition-colors',
                model === size
                    ? 'border-primary bg-primary/5 ring-1 ring-primary'
                    : 'hover:bg-accent',
            ]"
            @click="model = size"
        >
            <span
                :class="[
                    'rounded-sm border-2',
                    shape[size],
                    model === size
                        ? 'border-primary'
                        : 'border-muted-foreground/50',
                ]"
            />
            <span class="font-medium">{{ labels[size] }}</span>
            <span class="text-xs text-muted-foreground">{{ size }}</span>
        </button>
    </div>
</template>
