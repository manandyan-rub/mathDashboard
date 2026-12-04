<script setup>
const model = defineModel({ type: Boolean, default: false });
defineProps({ label: { type: String, required: true }, hint: { type: String, default: null } });
</script>

<template>
    <label class="flex cursor-pointer items-start justify-between gap-4">
        <span>
            <span class="block text-sm font-semibold text-zinc-900">{{ label }}</span>
            <span v-if="hint" class="mt-0.5 block text-xs text-zinc-500">{{ hint }}</span>
        </span>
        <span class="relative mt-0.5 inline-flex shrink-0 items-center">
            <input v-model="model" type="checkbox" class="peer sr-only" role="switch" />
            <span
                class="h-5 w-10 rounded-full bg-zinc-300 transition-colors after:absolute after:left-[2px] after:top-[2px] after:h-4 after:w-4 after:rounded-full after:bg-zinc-600 after:transition-all peer-checked:bg-brand-500 peer-checked:after:translate-x-5 peer-checked:after:bg-zinc-950 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 peer-focus-visible:ring-offset-2"
            />
        </span>
    </label>
</template>
