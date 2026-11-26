<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';

defineProps<{
    from: number | null;
    to: number | null;
    total: number;
    prevUrl: string | null;
    nextUrl: string | null;
}>();
</script>

<template>
    <div v-if="prevUrl || nextUrl" class="flex items-center justify-between">
        <p class="text-sm text-muted-foreground">
            Showing {{ from }}–{{ to }} of {{ total }}
        </p>
        <div class="flex gap-2">
            <Button v-if="prevUrl" variant="outline" size="sm" as-child>
                <Link :href="prevUrl" preserve-scroll>Previous</Link>
            </Button>
            <Button v-if="nextUrl" variant="outline" size="sm" as-child>
                <Link :href="nextUrl" preserve-scroll>Next</Link>
            </Button>
        </div>
    </div>
</template>
