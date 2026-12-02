<script setup>
defineProps({ size: { type: String, default: 'md' } });
</script>

<template>
    <img
        src="/brand/armsport-icon.svg"
        alt=""
        aria-hidden="true"
        class="shrink-0 shadow-sm"
        :class="size === 'sm' ? 'h-7 w-7 rounded-lg' : size === 'xs' ? 'h-6 w-6 rounded-md' : 'h-8 w-8 rounded-lg'"
    />
</template>
