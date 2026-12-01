<script setup>
import { computed } from 'vue';

const props = defineProps({ status: { type: String, required: true } });

const styles = {
    pending: 'border-amber-200 bg-amber-50 text-amber-800',
    preparing: 'border-violet-200 bg-violet-50 text-violet-700',
    queued: 'border-sky-200 bg-sky-50 text-sky-700',
    publishing: 'border-sky-200 bg-sky-50 text-sky-700',
    published: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    failed: 'border-rose-200 bg-rose-50 text-rose-700',
    active: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    off: 'border-zinc-200 bg-zinc-100 text-zinc-500',
};

const labels = { preparing: 'Downloading…', pending: 'Needs approval', queued: 'Queued', publishing: 'Publishing…', published: 'Published', failed: 'Failed', active: 'Active', off: 'Paused' };

const cls = computed(() => styles[props.status] ?? 'border-zinc-200 bg-zinc-100 text-zinc-700');
</script>

<template>
    <span class="inline-flex shrink-0 items-center gap-1.5 rounded-md border px-2 py-0.5 text-[11px] font-bold" :class="cls">
        <span v-if="status === 'publishing' || status === 'preparing'" class="h-1.5 w-1.5 animate-pulse rounded-full bg-current" />
        {{ labels[status] ?? status }}
    </span>
</template>
