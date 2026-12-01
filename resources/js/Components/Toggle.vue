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
                class="h-5 w-10 rounded-full bg-zinc-200 transition-colors after:absolute after:left-[2px] after:top-[2px] after:h-4 after:w-4 after:rounded-full after:bg-white after:transition-all peer-checked:bg-zinc-900 peer-checked:after:translate-x-5 peer-focus-visible:ring-2 peer-focus-visible:ring-zinc-900 peer-focus-visible:ring-offset-2"
            />
        </span>
    </label>
</template>
