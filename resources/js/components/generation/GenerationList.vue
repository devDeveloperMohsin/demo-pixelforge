<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import GenerationImage from '@/components/generation/GenerationImage.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { show } from '@/routes/generations';
import type { Generation } from '@/types/generation';

defineProps<{ generations: Generation[] }>();

const formatDate = (value: string) =>
    new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
</script>

<template>
    <div
        class="overflow-x-auto rounded-xl border border-sidebar-border/70 dark:border-sidebar-border"
    >
        <table class="w-full text-left text-sm">
            <thead class="bg-muted/50 text-muted-foreground">
                <tr>
                    <th class="px-4 py-3 font-medium">Image</th>
                    <th class="px-4 py-3 font-medium">Prompt</th>
                    <th class="px-4 py-3 font-medium">Status</th>
                    <th class="px-4 py-3 text-right font-medium">Estimated</th>
                    <th class="px-4 py-3 text-right font-medium">Actual</th>
                    <th class="px-4 py-3 font-medium">Created</th>
                </tr>
            </thead>
            <tbody
                class="divide-y divide-sidebar-border/70 dark:divide-sidebar-border"
            >
                <tr v-for="generation in generations" :key="generation.id">
                    <td class="px-4 py-3">
                        <GenerationImage
                            :generation="generation"
                            class="size-20"
                        />
                    </td>
                    <td class="max-w-md min-w-56 px-4 py-3">
                        <Link
                            :href="show(generation.id)"
                            class="line-clamp-3 hover:underline"
                            :title="generation.prompt"
                        >
                            {{ generation.prompt }}
                        </Link>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{ generation.size }} · {{ generation.quality }}
                            <template
                                v-if="generation.reference_images.length > 0"
                            >
                                ·
                                {{ generation.reference_images.length }}
                                reference
                                {{
                                    generation.reference_images.length === 1
                                        ? 'image'
                                        : 'images'
                                }}
                            </template>
                        </p>
                        <p
                            v-if="
                                generation.status === 'submitting' &&
                                !generation.error_message
                            "
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            {{
                                generation.submit_attempts > 1
                                    ? 'Pixelforge is busy, retrying…'
                                    : 'Sending to Pixelforge…'
                            }}
                        </p>
                        <p
                            v-if="generation.error_message"
                            class="mt-1 text-xs text-red-600 dark:text-red-400"
                        >
                            {{ generation.error_message }}
                        </p>
                    </td>
                    <td class="px-4 py-3">
                        <StatusBadge :status="generation.status" />
                    </td>
                    <td class="px-4 py-3 text-right">
                        <MoneyAmount :nano="generation.estimated_charge_nano" />
                    </td>
                    <td class="px-4 py-3 text-right">
                        <template v-if="generation.status === 'failed'">
                            <span class="text-muted-foreground">Free</span>
                        </template>
                        <MoneyAmount
                            v-else
                            :nano="generation.charged_nano"
                            placeholder="Pending"
                        />
                    </td>
                    <td
                        class="px-4 py-3 whitespace-nowrap text-muted-foreground"
                    >
                        {{ formatDate(generation.created_at) }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
