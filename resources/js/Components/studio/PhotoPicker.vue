<script setup>
import { Check, ImageOff, Link2, Upload, X } from 'lucide-vue-next';
import { ref } from 'vue';

const props = defineProps({
    open: Boolean,
    photos: { type: Array, required: true },
    selected: { type: String, default: null },
    uploadUrl: { type: String, required: true },
});
const emit = defineEmits(['close', 'select', 'uploaded']);

const pasted = ref('');
const uploading = ref(false);
const error = ref(null);

function xsrf() {
    const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

async function upload(event) {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (!file) return;
    uploading.value = true;
    error.value = null;
    try {
        const body = new FormData();
        body.append('photo', file);
        const res = await fetch(props.uploadUrl, {
            method: 'POST',
            body,
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.errors?.photo?.[0] || data.message || 'Upload failed');
        emit('uploaded', data.url);
        emit('select', data.url);
    } catch (e) {
        error.value = e.message;
    } finally {
        uploading.value = false;
    }
}

function usePasted() {
    const url = pasted.value.trim();
    if (!/^https?:\/\//i.test(url)) {
        error.value = 'Paste a full image address starting with https://';
        return;
    }
    error.value = null;
    pasted.value = '';
    emit('uploaded', url);
    emit('select', url);
}

const tile = 'relative flex aspect-square flex-col items-center justify-center gap-1 overflow-hidden rounded-xl border bg-white text-[11px] font-medium text-zinc-500 transition hover:border-zinc-400';
</script>

<template>
    <Transition enter-active-class="transition duration-150 ease-out" enter-from-class="opacity-0" leave-active-class="transition duration-100 ease-in" leave-to-class="opacity-0">
        <div v-if="open" class="fixed inset-0 z-[65] flex items-end justify-center bg-zinc-950/50 backdrop-blur-[2px] sm:items-center sm:p-4" @click.self="emit('close')" @keydown.esc="emit('close')">
            <div class="flex max-h-[90vh] w-full max-w-2xl flex-col rounded-t-2xl border border-zinc-200 bg-white shadow-2xl sm:rounded-2xl" role="dialog" aria-modal="true" aria-label="Choose a photo">
                <div class="flex items-center justify-between border-b border-zinc-100 px-5 py-4">
                    <h3 class="font-display text-base font-bold text-zinc-950">Photo for this slide</h3>
                    <button type="button" class="rounded-lg p-1.5 text-zinc-400 hover:bg-zinc-100 hover:text-zinc-900" aria-label="Close" @click="emit('close')"><X class="h-5 w-5" /></button>
                </div>

                <div class="grid auto-rows-max grid-cols-3 gap-3 overflow-y-auto p-5 sm:grid-cols-4">
                    <button type="button" :class="[tile, !selected && 'border-zinc-900 text-zinc-900 ring-2 ring-zinc-900/10']" @click="emit('select', null)">
                        <ImageOff class="h-5 w-5" /> No photo
                    </button>
                    <label :class="[tile, 'cursor-pointer border-dashed', uploading && 'pointer-events-none opacity-60']">
                        <Upload class="h-5 w-5" />
                        {{ uploading ? 'Uploading…' : 'Upload photo' }}
                        <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="upload" />
                    </label>
                    <button
                        v-for="(photo, i) in photos"
                        :key="photo"
                        type="button"
                        :class="[tile, selected === photo ? 'border-zinc-900 ring-2 ring-zinc-900/10' : 'border-zinc-200']"
                        @click="emit('select', photo)"
                    >
                        <img :src="photo" :alt="`Photo ${i + 1}`" referrerpolicy="no-referrer" class="h-full w-full object-cover" />
                        <span v-if="selected === photo" class="absolute right-1.5 top-1.5 flex h-5 w-5 items-center justify-center rounded-full bg-zinc-900 text-white shadow">
                            <Check class="h-3 w-3" />
                        </span>
                    </button>
                </div>

                <form class="flex items-center gap-2 border-t border-zinc-100 px-5 py-4" @submit.prevent="usePasted">
                    <Link2 class="h-4 w-4 shrink-0 text-zinc-400" />
                    <input v-model="pasted" type="url" class="input py-2 text-xs" placeholder="…or paste an image address (https://…)" aria-label="Image address" />
                    <button type="submit" class="btn-secondary py-2" :disabled="!pasted">Use</button>
                </form>
                <p v-if="error" class="-mt-2 px-5 pb-4 text-xs text-rose-600">{{ error }}</p>
            </div>
        </div>
    </Transition>
</template>
