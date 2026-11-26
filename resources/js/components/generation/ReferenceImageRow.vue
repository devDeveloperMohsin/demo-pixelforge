<script setup lang="ts">
import { X } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

defineProps<{
    position: number;
    error?: string;
}>();

const url = defineModel<string>({ required: true });

defineEmits<{ remove: [] }>();
</script>

<template>
    <div class="space-y-1">
        <div class="flex gap-2">
            <Input
                v-model="url"
                type="url"
                placeholder="https://example.com/style.png"
                :aria-label="`Reference image ${position}`"
            />
            <Button
                type="button"
                variant="ghost"
                size="icon"
                :aria-label="`Remove reference image ${position}`"
                @click="$emit('remove')"
            >
                <X class="size-4" />
            </Button>
        </div>
        <InputError :message="error" />
    </div>
</template>
