<script setup>
import { closeConfirm, confirmState } from '@/lib/confirm';
import { AlertTriangle } from 'lucide-vue-next';
import { nextTick, ref, watch } from 'vue';

const cancelButton = ref(null);

// Focus "Cancel" by default so Enter never deletes by accident.
watch(
    () => confirmState.open,
    async (open) => {
        if (open) {
            await nextTick();
            cancelButton.value?.focus();
        }
    },
);

function onKeydown(event) {
    if (event.key === 'Escape') closeConfirm(false);
}
</script>

<template>
    <Transition enter-active-class="transition duration-150 ease-out" enter-from-class="opacity-0" leave-active-class="transition duration-100 ease-in" leave-to-class="opacity-0">
        <div
            v-if="confirmState.open"
            class="fixed inset-0 z-[70] flex items-center justify-center bg-zinc-950/50 p-4 backdrop-blur-[2px]"
            @click.self="closeConfirm(false)"
            @keydown="onKeydown"
        >
            <div class="w-full max-w-md rounded-2xl border border-zinc-200 bg-white p-6 shadow-2xl" role="alertdialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-message">
                <div class="flex items-start gap-3.5">
                    <span
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border"
                        :class="confirmState.danger ? 'border-rose-200 bg-rose-50 text-rose-600' : 'border-zinc-200 bg-zinc-50 text-zinc-700'"
                    >
                        <AlertTriangle class="h-5 w-5" />
                    </span>
                    <div class="min-w-0">
                        <h3 id="confirm-title" class="font-display text-base font-bold text-zinc-950">{{ confirmState.title }}</h3>
                        <p v-if="confirmState.message" id="confirm-message" class="mt-1 text-sm leading-relaxed text-zinc-600">{{ confirmState.message }}</p>
                    </div>
                </div>

                <label v-if="confirmState.option" class="mt-5 flex cursor-pointer items-start gap-3 rounded-xl border border-zinc-200 bg-zinc-50 p-3.5">
                    <input v-model="confirmState.option.checked" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-900" />
                    <span>
                        <span class="block text-sm font-semibold text-zinc-900">{{ confirmState.option.label }}</span>
                        <span v-if="confirmState.option.hint" class="mt-0.5 block text-xs text-zinc-500">{{ confirmState.option.hint }}</span>
                    </span>
                </label>

                <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <button ref="cancelButton" type="button" class="btn-secondary" @click="closeConfirm(false)">Cancel</button>
                    <button
                        type="button"
                        :class="confirmState.danger ? 'inline-flex items-center justify-center rounded-xl bg-rose-600 px-4 py-2.5 text-xs font-bold text-white transition-colors hover:bg-rose-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 focus-visible:ring-offset-2' : 'btn-dark'"
                        @click="closeConfirm(true)"
                    >
                        {{ confirmState.confirmLabel }}
                    </button>
                </div>
            </div>
        </div>
    </Transition>
</template>
