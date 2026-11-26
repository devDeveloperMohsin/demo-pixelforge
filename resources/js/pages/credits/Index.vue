<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Coins } from '@lucide/vue';
import { computed, ref } from 'vue';
import { store } from '@/actions/App/Http/Controllers/CreditController';
import GenerationPagination from '@/components/generation/GenerationPagination.vue';
import Heading from '@/components/Heading.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { dashboard } from '@/routes';
import { index } from '@/routes/credits';
import { show } from '@/routes/generations';
import type { Billing, Paginated } from '@/types/generation';
import { Link } from '@inertiajs/vue3';

type Transaction = {
    id: number;
    type: 'purchase' | 'generation_charge';
    description: string | null;
    amount_nano: string;
    balance_after_nano: string;
    generation_id: number | null;
    created_at: string;
};

defineProps<{
    summary: {
        bought_nano: string;
        consumed_nano: string;
        consumed_without_markup_nano: string;
    };
    packages: { dollars: number; nano: string }[];
    transactions: Paginated<Transaction>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Generate', href: dashboard() },
            { title: 'Credits', href: index() },
        ],
    },
});

const page = usePage();
const billing = computed(() => page.props.billing as Billing | null);

const buying = ref<number | null>(null);

const buy = (dollars: number) => {
    buying.value = dollars;
    router.post(
        store.url(),
        { package: dollars },
        {
            preserveScroll: true,
            onFinish: () => (buying.value = null),
        },
    );
};

const formatDate = (value: string) =>
    new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
</script>

<template>
    <Head title="Credits" />

    <div class="flex flex-col gap-6 p-4">
        <Card data-test="credits-summary">
            <CardHeader>
                <CardTitle>Summary</CardTitle>
                <CardDescription>
                    Lifetime totals across all your transactions.
                </CardDescription>
            </CardHeader>
            <CardContent class="grid gap-6 sm:grid-cols-3">
                <div class="space-y-1">
                    <p class="text-sm text-muted-foreground">Credits bought</p>
                    <p
                        class="text-3xl font-semibold tracking-tight text-green-600 dark:text-green-400"
                        data-test="credits-bought"
                    >
                        <MoneyAmount :nano="summary.bought_nano" />
                    </p>
                </div>
                <div class="space-y-1">
                    <p class="text-sm text-muted-foreground">
                        Credits consumed
                    </p>
                    <p
                        class="text-3xl font-semibold tracking-tight text-red-600 dark:text-red-400"
                        data-test="credits-consumed"
                    >
                        <MoneyAmount :nano="summary.consumed_nano" />
                    </p>
                    <p class="text-xs text-muted-foreground">
                        What you were charged, including the service markup
                    </p>
                </div>
                <div class="space-y-1">
                    <p class="text-sm text-muted-foreground">
                        Consumed without markup
                    </p>
                    <p
                        class="text-3xl font-semibold tracking-tight"
                        data-test="credits-consumed-without-markup"
                    >
                        <MoneyAmount
                            :nano="summary.consumed_without_markup_nano"
                        />
                    </p>
                    <p class="text-xs text-muted-foreground">
                        The actual Pixelforge cost for the same images
                    </p>
                </div>
            </CardContent>
        </Card>

        <div class="grid gap-6 md:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle>Balance</CardTitle>
                    <CardDescription>
                        Credits are US dollars. They are charged when an image
                        finishes.
                    </CardDescription>
                </CardHeader>
                <CardContent v-if="billing" class="space-y-1">
                    <p class="text-3xl font-semibold tracking-tight">
                        <MoneyAmount :nano="billing.balance_nano" />
                    </p>
                    <p class="text-sm text-muted-foreground">
                        <MoneyAmount :nano="billing.available_nano" /> available
                        after holding the maximum for images in progress
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Buy credits</CardTitle>
                    <CardDescription>
                        This is a demo: purchases are fake and no payment is
                        taken.
                    </CardDescription>
                </CardHeader>
                <CardContent class="flex flex-wrap gap-2">
                    <Button
                        v-for="pack in packages"
                        :key="pack.dollars"
                        :disabled="buying !== null"
                        :data-test="`buy-credits-${pack.dollars}`"
                        @click="buy(pack.dollars)"
                    >
                        <Spinner v-if="buying === pack.dollars" />
                        <Coins v-else class="size-4" />
                        Buy ${{ pack.dollars }}
                    </Button>
                </CardContent>
            </Card>
        </div>

        <section class="space-y-4">
            <Heading
                variant="small"
                title="Transactions"
                description="Every purchase and charge, newest first."
            />

            <div
                v-if="transactions.data.length === 0"
                class="rounded-xl border border-dashed py-12 text-center text-sm text-muted-foreground"
            >
                No transactions yet.
            </div>
            <template v-else>
                <div
                    class="overflow-x-auto rounded-xl border border-sidebar-border/70 dark:border-sidebar-border"
                >
                    <table class="w-full text-left text-sm">
                        <thead class="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th class="px-4 py-3 font-medium">Date</th>
                                <th class="px-4 py-3 font-medium">
                                    Description
                                </th>
                                <th class="px-4 py-3 text-right font-medium">
                                    Amount
                                </th>
                                <th class="px-4 py-3 text-right font-medium">
                                    Balance after
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="transaction in transactions.data"
                                :key="transaction.id"
                            >
                                <td
                                    class="px-4 py-3 whitespace-nowrap text-muted-foreground"
                                >
                                    {{ formatDate(transaction.created_at) }}
                                </td>
                                <td class="px-4 py-3">
                                    <Link
                                        v-if="transaction.generation_id"
                                        :href="show(transaction.generation_id)"
                                        class="hover:underline"
                                    >
                                        {{ transaction.description }}
                                    </Link>
                                    <template v-else>
                                        {{ transaction.description }}
                                    </template>
                                </td>
                                <td
                                    :class="[
                                        'px-4 py-3 text-right',
                                        transaction.amount_nano.startsWith('-')
                                            ? 'text-red-600 dark:text-red-400'
                                            : 'text-green-600 dark:text-green-400',
                                    ]"
                                >
                                    <template
                                        v-if="
                                            !transaction.amount_nano.startsWith(
                                                '-',
                                            )
                                        "
                                        >+</template
                                    >
                                    <MoneyAmount
                                        :nano="transaction.amount_nano"
                                    />
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <MoneyAmount
                                        :nano="transaction.balance_after_nano"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <GenerationPagination
                    :from="transactions.from"
                    :to="transactions.to"
                    :total="transactions.total"
                    :prev-url="transactions.prev_page_url"
                    :next-url="transactions.next_page_url"
                />
            </template>
        </section>
    </div>
</template>
