<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { ImageIcon, ImageOff, TriangleAlert } from '@lucide/vue';
import { Spinner } from '@/components/ui/spinner';
import type { Generation } from '@/types/generation';

defineProps<{
    generation: Pick<
        Generation,
        'status' | 'image_url' | 'image_expired' | 'prompt'
    >;
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <a
        v-if="generation.image_url"
        :href="generation.image_url"
        target="_blank"
        rel="noopener"
        :class="['block shrink-0', $props.class]"
    >
        <img
            :src="generation.image_url"
            :alt="generation.prompt"
            loading="lazy"
            class="size-full rounded-md border object-cover"
        />
    </a>
    <div
        v-else
        :class="[
            'flex shrink-0 flex-col items-center justify-center gap-1 rounded-md border border-dashed bg-muted/40 p-1 text-center text-[10px] leading-tight text-muted-foreground',
            $props.class,
        ]"
    >
        <Spinner
            v-if="
                generation.status === 'submitting' ||
                generation.status === 'queued' ||
                generation.status === 'processing'
            "
        />
        <template v-else-if="generation.status === 'failed'">
            <TriangleAlert class="size-4" />
        </template>
        <template v-else-if="generation.image_expired">
            <ImageOff class="size-4" />
            <span>Link expired</span>
        </template>
        <ImageIcon v-else class="size-4" />
    </div>
</template>
