<script setup>
import { Send } from 'lucide-vue-next';

defineProps({ size: { type: String, default: 'md' } });
</script>

<template>
    <span
        class="flex shrink-0 items-center justify-center bg-zinc-900 shadow-sm"
        :class="size === 'sm' ? 'h-7 w-7 rounded-lg' : size === 'xs' ? 'h-6 w-6 rounded-md' : 'h-8 w-8 rounded-lg'"
    >
        <Send class="text-white" :class="size === 'md' ? 'h-4 w-4' : 'h-3.5 w-3.5'" aria-hidden="true" />
    </span>
</template>
