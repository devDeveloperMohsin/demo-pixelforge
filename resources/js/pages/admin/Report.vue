<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CircleCheck, CircleAlert } from '@lucide/vue';
import { computed } from 'vue';
import DateRangeFilter from '@/components/generation/DateRangeFilter.vue';
import Heading from '@/components/Heading.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { dashboard } from '@/routes';
import { report } from '@/routes/admin';

type Totals = {
    generations: number;
    charged_nano: string;
    provider_cost_nano: string;
    profit_nano: string;
};

type Day = Omit<Totals, never> & {
    date: string;
    pixelforge: {
        generations: number;
        cost_nano: string;
        matches: boolean;
    } | null;
};

type UserRow = Totals & { user_id: number; name: string; email: string };
type BreakdownRow = Totals & { date: string; user_id: number; name: string };

const props = defineProps<{
    start_date: string;
    end_date: string;
    totals: Totals;
    days: Day[];
    users: UserRow[];
    breakdown: BreakdownRow[];
    reconciliation_available: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Generate', href: dashboard() },
            { title: 'Report', href: report() },
        ],
    },
});

const apply = (range: { start_date: string; end_date: string }) => {
    router.get(report({ query: range }), {}, { preserveScroll: true });
};

const mismatches = computed(() =>
    props.days.filter((day) => day.pixelforge && !day.pixelforge.matches),
);

const profitClass = (nano: string) =>
    nano.startsWith('-')
        ? 'text-red-600 dark:text-red-400'
        : 'text-green-600 dark:text-green-400';
</script>

<template>
    <Head title="Report" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <Heading
                variant="small"
                title="Revenue report"
                description="Succeeded generations, grouped by the UTC day they completed."
            />
            <DateRangeFilter
                :start="start_date"
                :end="end_date"
                @apply="apply"
            />
        </div>

        <div class="grid gap-4 md:grid-cols-4">
            <Card>
                <CardHeader>
                    <CardDescription>Generations</CardDescription>
                    <CardTitle class="text-2xl">
                        {{ totals.generations.toLocaleString() }}
                    </CardTitle>
                </CardHeader>
            </Card>
            <Card>
                <CardHeader>
                    <CardDescription>Charged to users</CardDescription>
                    <CardTitle class="text-2xl">
                        <MoneyAmount :nano="totals.charged_nano" />
                    </CardTitle>
                </CardHeader>
            </Card>
            <Card>
                <CardHeader>
                    <CardDescription>Provider cost</CardDescription>
                    <CardTitle class="text-2xl">
                        <MoneyAmount :nano="totals.provider_cost_nano" />
                    </CardTitle>
                </CardHeader>
            </Card>
            <Card>
                <CardHeader>
                    <CardDescription>Profit</CardDescription>
                    <CardTitle
                        :class="['text-2xl', profitClass(totals.profit_nano)]"
                    >
                        <MoneyAmount :nano="totals.profit_nano" />
                    </CardTitle>
                </CardHeader>
            </Card>
        </div>

        <Alert v-if="!reconciliation_available">
            <CircleAlert class="size-4" />
            <AlertTitle>Reconciliation unavailable</AlertTitle>
            <AlertDescription>
                Couldn't load Pixelforge's usage report. Check that
                PIXELFORGE_API_KEY is set. Our own numbers are shown below.
            </AlertDescription>
        </Alert>
        <Alert v-else-if="mismatches.length > 0" variant="destructive">
            <CircleAlert class="size-4" />
            <AlertTitle>
                {{ mismatches.length }} day{{
                    mismatches.length === 1 ? '' : 's'
                }}
                differ from Pixelforge's usage report
            </AlertTitle>
            <AlertDescription>
                {{ mismatches.map((day) => day.date).join(', ') }}
            </AlertDescription>
        </Alert>
        <Alert v-else>
            <CircleCheck class="size-4" />
            <AlertTitle>Matches Pixelforge</AlertTitle>
            <AlertDescription>
                Our provider costs equal Pixelforge's usage report for every day
                in this range.
            </AlertDescription>
        </Alert>

        <section class="space-y-3">
            <Heading variant="small" title="By day" />
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">Date (UTC)</th>
                            <th class="px-4 py-3 text-right font-medium">
                                Generations
                            </th>
                            <th class="px-4 py-3 text-right font-medium">
                                Charged
                            </th>
                            <th class="px-4 py-3 text-right font-medium">
                                Provider cost
                            </th>
                            <th class="px-4 py-3 text-right font-medium">
                                Profit
                            </th>
                            <th
                                v-if="reconciliation_available"
                                class="px-4 py-3 text-right font-medium"
                            >
                                Pixelforge reports
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="day in [...days].reverse()"
                            :key="day.date"
                            :class="
                                day.pixelforge && !day.pixelforge.matches
                                    ? 'bg-red-50 dark:bg-red-950/30'
                                    : ''
                            "
                        >
                            <td class="px-4 py-2.5">{{ day.date }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums">
                                {{ day.generations }}
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                <MoneyAmount :nano="day.charged_nano" />
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                <MoneyAmount :nano="day.provider_cost_nano" />
                            </td>
                            <td
                                :class="[
                                    'px-4 py-2.5 text-right',
                                    profitClass(day.profit_nano),
                                ]"
                            >
                                <MoneyAmount :nano="day.profit_nano" />
                            </td>
                            <td
                                v-if="reconciliation_available"
                                class="px-4 py-2.5 text-right"
                            >
                                <template v-if="day.pixelforge">
                                    <MoneyAmount
                                        :nano="day.pixelforge.cost_nano"
                                    />
                                    <span
                                        class="ml-1 text-xs text-muted-foreground"
                                    >
                                        ({{ day.pixelforge.generations }})
                                    </span>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="space-y-3">
            <Heading variant="small" title="By user" />
            <div
                v-if="users.length === 0"
                class="rounded-xl border border-dashed py-8 text-center text-sm text-muted-foreground"
            >
                No completed generations in this range.
            </div>
            <div v-else class="overflow-x-auto rounded-xl border">
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">User</th>
                            <th class="px-4 py-3 text-right font-medium">
                                Generations
                            </th>
                            <th class="px-4 py-3 text-right font-medium">
                                Charged
                            </th>
                            <th class="px-4 py-3 text-right font-medium">
                                Provider cost
                            </th>
                            <th class="px-4 py-3 text-right font-medium">
                                Profit
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="user in users" :key="user.user_id">
                            <td class="px-4 py-2.5">
                                {{ user.name }}
                                <span class="text-xs text-muted-foreground">
                                    {{ user.email }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5 text-right tabular-nums">
                                {{ user.generations }}
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                <MoneyAmount :nano="user.charged_nano" />
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                <MoneyAmount :nano="user.provider_cost_nano" />
                            </td>
                            <td
                                :class="[
                                    'px-4 py-2.5 text-right',
                                    profitClass(user.profit_nano),
                                ]"
                            >
                                <MoneyAmount :nano="user.profit_nano" />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section v-if="breakdown.length > 0" class="space-y-3">
            <Heading
                variant="small"
                title="By day and user"
                description="Each user's spend on each day."
            />
            <div class="overflow-x-auto rounded-xl border">
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/50 text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">Date (UTC)</th>
                            <th class="px-4 py-3 font-medium">User</th>
                            <th class="px-4 py-3 text-right font-medium">
                                Generations
                            </th>
                            <th class="px-4 py-3 text-right font-medium">
                                Charged
                            </th>
                            <th class="px-4 py-3 text-right font-medium">
                                Provider cost
                            </th>
                            <th class="px-4 py-3 text-right font-medium">
                                Profit
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr
                            v-for="row in breakdown"
                            :key="`${row.date}-${row.user_id}`"
                        >
                            <td class="px-4 py-2.5">{{ row.date }}</td>
                            <td class="px-4 py-2.5">{{ row.name }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums">
                                {{ row.generations }}
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                <MoneyAmount :nano="row.charged_nano" />
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                <MoneyAmount :nano="row.provider_cost_nano" />
                            </td>
                            <td
                                :class="[
                                    'px-4 py-2.5 text-right',
                                    profitClass(row.profit_nano),
                                ]"
                            >
                                <MoneyAmount :nano="row.profit_nano" />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
