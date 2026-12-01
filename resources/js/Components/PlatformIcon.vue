<script setup>
import { Instagram } from 'lucide-vue-next';

defineProps({ platform: { type: String, default: 'instagram' } });
</script>

<template>
    <svg v-if="platform === 'tiktok'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5" />
        <path d="M14 3c.4 2.6 2.4 4.6 5 5" />
    </svg>
    <Instagram v-else aria-hidden="true" />
</template>
