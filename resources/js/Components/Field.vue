<script setup>
import InputError from '@/Components/InputError.vue';

defineProps({
    label: { type: String, required: true },
    id: { type: String, default: null },
    error: { type: String, default: null },
    hint: { type: String, default: null },
});
</script>

<template>
    <div>
        <label :for="id" class="mb-1.5 block text-xs font-semibold text-zinc-700">{{ label }}</label>
        <slot />
        <p v-if="hint" class="mt-1.5 text-[11px] text-zinc-500">{{ hint }}</p>
        <InputError class="mt-1.5" :message="error" />
    </div>
</template>
