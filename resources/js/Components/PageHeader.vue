<script setup>
defineProps({ title: { type: String, required: true }, subtitle: { type: String, default: null } });
</script>

<template>
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div class="min-w-0">
            <h1 class="font-display text-2xl font-extrabold tracking-tight text-zinc-950 sm:text-3xl">{{ title }}</h1>
            <p v-if="subtitle" class="mt-1 text-xs text-zinc-500 sm:text-sm">{{ subtitle }}</p>
        </div>
        <div v-if="$slots.default" class="flex flex-wrap items-center gap-2">
            <slot />
        </div>
    </div>
</template>
