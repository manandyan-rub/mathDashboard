<script setup>
import { AtSign, Cloud, Facebook, Instagram, Send, Twitter } from 'lucide-vue-next';

defineProps({ platform: { type: String, default: 'instagram' } });

const ICONS = { instagram: Instagram, facebook: Facebook, threads: AtSign, telegram: Send, bluesky: Cloud, x: Twitter };
</script>

<template>
    <svg v-if="platform === 'tiktok'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5" />
        <path d="M14 3c.4 2.6 2.4 4.6 5 5" />
    </svg>
    <component :is="ICONS[platform] ?? Instagram" v-else aria-hidden="true" />
</template>
