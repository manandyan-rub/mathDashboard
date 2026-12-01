<script setup>
import { usePage } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck, X } from 'lucide-vue-next';
import { ref, watch } from 'vue';

const page = usePage();
const toasts = ref([]);
let nextId = 0;

function push(type, message) {
    const id = nextId++;
    toasts.value.push({ id, type, message });
    // Errors stay longer: they usually need reading.
    setTimeout(() => dismiss(id), type === 'error' ? 9000 : 3600);
}

function dismiss(id) {
    toasts.value = toasts.value.filter((t) => t.id !== id);
}

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) push('success', flash.success);
        if (flash?.error) push('error', flash.error);
    },
    { immediate: true },
);
</script>

<template>
    <div class="pointer-events-none fixed bottom-5 right-5 z-[60] flex w-[calc(100%-2.5rem)] max-w-sm flex-col gap-3" aria-live="polite">
        <TransitionGroup
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="translate-y-2 opacity-0"
            leave-active-class="transition duration-200 ease-in"
            leave-to-class="translate-y-2 opacity-0"
        >
            <div
                v-for="toast in toasts"
                :key="toast.id"
                class="pointer-events-auto flex items-start gap-2.5 rounded-xl border px-4 py-3 text-sm shadow-xl"
                :class="toast.type === 'error' ? 'border-rose-900 bg-rose-950 text-rose-50' : 'border-zinc-800 bg-zinc-900 text-white'"
                :role="toast.type === 'error' ? 'alert' : 'status'"
            >
                <CircleAlert v-if="toast.type === 'error'" class="mt-0.5 h-4 w-4 shrink-0 text-rose-300" aria-hidden="true" />
                <CircleCheck v-else class="mt-0.5 h-4 w-4 shrink-0 text-emerald-400" aria-hidden="true" />
                <span class="flex-1 break-words font-medium">{{ toast.message }}</span>
                <button type="button" class="shrink-0 text-white/50 hover:text-white" aria-label="Dismiss" @click="dismiss(toast.id)">
                    <X class="h-4 w-4" />
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>
