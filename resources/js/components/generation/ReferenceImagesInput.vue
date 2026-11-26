<script setup lang="ts">
import { Plus } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import ReferenceImageRow from '@/components/generation/ReferenceImageRow.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    max: number;
    errors: Record<string, string>;
}>();

const model = defineModel<string[]>({ required: true });

const add = () => {
    if (model.value.length < props.max) {
        model.value = [...model.value, ''];
    }
};

const update = (index: number, value: string) => {
    model.value = model.value.map((url, i) => (i === index ? value : url));
};

const remove = (index: number) => {
    model.value = model.value.filter((_, i) => i !== index);
};
</script>

<template>
    <div class="space-y-2">
        <ReferenceImageRow
            v-for="(url, index) in model"
            :key="index"
            :model-value="url"
            :position="index + 1"
            :error="errors[`reference_images.${index}`]"
            @update:model-value="update(index, $event)"
            @remove="remove(index)"
        />

        <InputError :message="errors.reference_images" />

        <div class="flex items-center gap-3">
            <Button
                type="button"
                variant="outline"
                size="sm"
                :disabled="model.length >= max"
                @click="add"
            >
                <Plus class="size-4" />
                Add reference image
            </Button>
            <span class="text-xs text-muted-foreground">
                {{ model.length }} / {{ max }} · each adds 765 input tokens
            </span>
        </div>
    </div>
</template>
