<script setup lang="ts">
import { computed } from 'vue';
import { formatUsd } from '@/lib/money';

const props = defineProps<{
    /** Integer nanodollars. */
    nano: string | number | bigint | null | undefined;
    /** Shown when there is no value. */
    placeholder?: string;
}>();

const text = computed(() =>
    props.nano === null || props.nano === undefined
        ? (props.placeholder ?? '—')
        : formatUsd(props.nano),
);
</script>

<template>
    <span class="tabular-nums">{{ text }}</span>
</template>
