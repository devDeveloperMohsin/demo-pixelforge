<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import GenerationList from '@/components/generation/GenerationList.vue';
import GenerationPagination from '@/components/generation/GenerationPagination.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { useGenerationPolling } from '@/composables/useGenerationPolling';
import { dashboard } from '@/routes';
import { index } from '@/routes/generations';
import type {
    Generation,
    GenerationStatus,
    Paginated,
} from '@/types/generation';

const props = defineProps<{
    generations: Paginated<Generation>;
    status: GenerationStatus | null;
    statuses: GenerationStatus[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Generate', href: dashboard() },
            { title: 'History', href: index() },
        ],
    },
});

useGenerationPolling(() => props.generations.data, ['generations']);

const labels: Record<GenerationStatus, string> = {
    submitting: 'Submitting',
    queued: 'Queued',
    processing: 'Processing',
    succeeded: 'Succeeded',
    failed: 'Failed',
};
</script>

<template>
    <Head title="History" />

    <div class="flex flex-col gap-4 p-4">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <Heading
                variant="small"
                title="History"
                :description="`${generations.total} generation${generations.total === 1 ? '' : 's'}${status ? ` · ${labels[status]}` : ''}`"
            />

            <div class="flex flex-wrap gap-2">
                <Button
                    :variant="status === null ? 'default' : 'outline'"
                    size="sm"
                    as-child
                >
                    <Link :href="index()">All</Link>
                </Button>
                <Button
                    v-for="value in statuses"
                    :key="value"
                    :variant="status === value ? 'default' : 'outline'"
                    size="sm"
                    as-child
                >
                    <Link :href="index({ query: { status: value } })">
                        {{ labels[value] }}
                    </Link>
                </Button>
            </div>
        </div>

        <div
            v-if="generations.data.length === 0"
            class="rounded-xl border border-dashed py-16 text-center text-sm text-muted-foreground"
        >
            No generations
            {{ status ? `with status “${labels[status]}”` : 'yet' }}.
        </div>
        <template v-else>
            <GenerationList :generations="generations.data" />
            <GenerationPagination
                :from="generations.from"
                :to="generations.to"
                :total="generations.total"
                :prev-url="generations.prev_page_url"
                :next-url="generations.next_page_url"
            />
        </template>
    </div>
</template>
