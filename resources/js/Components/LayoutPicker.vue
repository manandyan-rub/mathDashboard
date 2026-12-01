<script setup>
import { Check, X } from 'lucide-vue-next';

const props = defineProps({
    open: Boolean,
    layouts: { type: Array, required: true },
    selected: { type: Number, default: null },
    title: { type: String, default: 'Choose a layout' },
});
const emit = defineEmits(['close', 'select']);

function onKeydown(event) {
    if (event.key === 'Escape') emit('close');
}
</script>

<template>
    <Transition enter-active-class="transition duration-150 ease-out" enter-from-class="opacity-0" leave-active-class="transition duration-100 ease-in" leave-to-class="opacity-0">
        <div v-if="open" class="fixed inset-0 z-[65] flex items-end justify-center bg-zinc-950/50 p-0 backdrop-blur-[2px] sm:items-center sm:p-4" @click.self="emit('close')" @keydown="onKeydown">
            <div class="flex max-h-[92vh] w-full max-w-4xl flex-col rounded-t-2xl border border-zinc-200 bg-white shadow-2xl sm:rounded-2xl" role="dialog" aria-modal="true" :aria-label="title">
                <div class="flex items-center justify-between border-b border-zinc-100 px-5 py-4">
                    <h3 class="font-display text-base font-bold text-zinc-950">{{ title }}</h3>
                    <button type="button" class="rounded-lg p-1.5 text-zinc-400 hover:bg-zinc-100 hover:text-zinc-900" aria-label="Close" @click="emit('close')">
                        <X class="h-5 w-5" />
                    </button>
                </div>
                <div class="grid min-h-0 auto-rows-max grid-cols-2 content-start gap-4 overflow-y-auto p-5 sm:grid-cols-3 lg:grid-cols-4">
                    <button
                        v-for="layout in props.layouts"
                        :key="layout.id"
                        type="button"
                        class="group relative overflow-hidden rounded-xl border-2 bg-white text-left transition-all"
                        :class="layout.id === selected ? 'border-zinc-900' : 'border-zinc-200 hover:border-zinc-400'"
                        :aria-pressed="layout.id === selected"
                        @click="emit('select', layout)"
                    >
                        <img :src="layout.thumbnail" :alt="`${layout.name} preview`" loading="lazy" class="aspect-[4/5] w-full bg-zinc-100 object-cover" />
                        <span v-if="layout.id === selected" class="absolute right-2 top-2 flex h-6 w-6 items-center justify-center rounded-full bg-zinc-900 text-white">
                            <Check class="h-3.5 w-3.5" />
                        </span>
                        <span class="block p-2.5">
                            <span class="block truncate text-xs font-bold text-zinc-900">{{ layout.name }}</span>
                            <span class="mt-0.5 line-clamp-2 text-[11px] leading-snug text-zinc-500">{{ layout.description }}</span>
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </Transition>
</template>
