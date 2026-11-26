<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Coins } from '@lucide/vue';
import { computed } from 'vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { index } from '@/routes/credits';
import type { Billing } from '@/types/generation';

const page = usePage();
const billing = computed(
    () => page.props.billing as Billing | null | undefined,
);
</script>

<template>
    <Link
        v-if="billing"
        :href="index()"
        class="ml-auto inline-flex items-center gap-2 rounded-full border px-3 py-1 text-sm hover:bg-accent"
        title="Your credit balance"
    >
        <Coins class="size-4 text-muted-foreground" />
        <MoneyAmount :nano="billing.balance_nano" />
    </Link>
</template>
