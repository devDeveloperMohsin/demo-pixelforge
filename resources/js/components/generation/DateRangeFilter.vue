<script setup lang="ts">
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const props = defineProps<{
    start: string;
    end: string;
}>();

const emit = defineEmits<{
    apply: [range: { start_date: string; end_date: string }];
}>();

const start = ref(props.start);
const end = ref(props.end);
</script>

<template>
    <form
        class="flex flex-wrap items-end gap-3"
        @submit.prevent="emit('apply', { start_date: start, end_date: end })"
    >
        <div class="grid gap-1">
            <Label for="start_date">From (UTC)</Label>
            <Input id="start_date" v-model="start" type="date" required />
        </div>
        <div class="grid gap-1">
            <Label for="end_date">To (UTC)</Label>
            <Input id="end_date" v-model="end" type="date" required />
        </div>
        <Button type="submit">Apply</Button>
    </form>
</template>
