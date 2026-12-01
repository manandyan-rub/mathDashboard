<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({ links: { type: Array, required: true } });
</script>

<template>
    <nav v-if="links.length > 3" class="mt-6 flex flex-wrap gap-1.5" aria-label="Pagination">
        <template v-for="(link, i) in links" :key="i">
            <Link v-if="link.url" :href="link.url" preserve-scroll :class="link.active ? 'pill-active' : 'pill'" v-html="link.label" />
            <span v-else class="pill pointer-events-none opacity-40" v-html="link.label" />
        </template>
    </nav>
</template>
