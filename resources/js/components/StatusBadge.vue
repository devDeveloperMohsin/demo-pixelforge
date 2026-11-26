<script setup lang="ts">
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Spinner } from '@/components/ui/spinner';
import type { GenerationStatus } from '@/types/generation';

const props = defineProps<{ status: GenerationStatus }>();

const config: Record<GenerationStatus, { label: string; classes: string }> = {
    submitting: {
        label: 'Submitting',
        classes:
            'bg-slate-100 text-slate-700 dark:bg-slate-500/20 dark:text-slate-300',
    },
    queued: {
        label: 'Queued',
        classes:
            'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300',
    },
    processing: {
        label: 'Processing',
        classes:
            'bg-blue-100 text-blue-800 dark:bg-blue-500/20 dark:text-blue-300',
    },
    succeeded: {
        label: 'Succeeded',
        classes:
            'bg-green-100 text-green-800 dark:bg-green-500/20 dark:text-green-300',
    },
    failed: {
        label: 'Failed',
        classes: 'bg-red-100 text-red-800 dark:bg-red-500/20 dark:text-red-300',
    },
};

const entry = computed(() => config[props.status]);
const inFlight = computed(
    () => props.status !== 'succeeded' && props.status !== 'failed',
);
</script>

<template>
    <Badge :class="['border-transparent', entry.classes]">
        <Spinner v-if="inFlight" class="size-3" />
        {{ entry.label }}
    </Badge>
</template>
