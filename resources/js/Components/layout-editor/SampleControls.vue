<script setup>
import { AlignLeft, Contrast, Image as ImageIcon, ImageOff, RotateCcw, Type } from 'lucide-vue-next';
import { computed, ref } from 'vue';

/** Switches for the sample content a layout is previewed with: photo, black-and-white, title, text. */
const props = defineProps({
    sample: { type: Object, required: true },
    samplePhoto: { type: String, required: true },
    grayscale: Boolean,
    hasImage: { type: Boolean, default: true },
    hasBody: { type: Boolean, default: true },
    editableTexts: Boolean,
});
const emit = defineEmits(['reset']);

const photoInput = ref('');
const bw = computed(() => props.sample.options.overlay ?? props.grayscale);

function usePhoto() {
    if (/^https?:\/\//i.test(photoInput.value.trim())) props.sample.image_url = photoInput.value.trim();
    photoInput.value = '';
}
</script>

<template>
    <div class="space-y-3">
        <div class="flex items-center justify-between">
            <p class="eyebrow">Preview with</p>
            <button type="button" class="inline-flex items-center gap-1 text-xs font-semibold text-zinc-500 hover:text-zinc-900" @click="emit('reset')">
                <RotateCcw class="h-3.5 w-3.5" /> Reset sample
            </button>
        </div>
        <div class="grid grid-cols-4 gap-2">
            <button
                type="button"
                class="flex flex-col items-center gap-1 rounded-xl border px-2 py-2 text-[11px] font-semibold transition disabled:opacity-40"
                :class="sample.image_url ? 'border-zinc-900 bg-zinc-900 text-white' : 'border-zinc-200 bg-white text-zinc-700'"
                :disabled="!hasImage"
                @click="sample.image_url = sample.image_url ? null : samplePhoto"
            >
                <component :is="sample.image_url ? ImageIcon : ImageOff" class="h-4 w-4" /> Photo
            </button>
            <button
                type="button"
                class="flex flex-col items-center gap-1 rounded-xl border px-2 py-2 text-[11px] font-semibold transition disabled:opacity-40"
                :class="bw ? 'border-zinc-900 bg-zinc-900 text-white' : 'border-zinc-200 bg-white text-zinc-700'"
                :disabled="!sample.image_url"
                @click="sample.options.overlay = !bw"
            >
                <Contrast class="h-4 w-4" /> B&amp;W
            </button>
            <button
                type="button"
                class="flex flex-col items-center gap-1 rounded-xl border px-2 py-2 text-[11px] font-semibold transition"
                :class="sample.options.show_title ? 'border-zinc-900 bg-zinc-900 text-white' : 'border-zinc-200 bg-white text-zinc-700'"
                @click="sample.options.show_title = !sample.options.show_title"
            >
                <Type class="h-4 w-4" /> Title
            </button>
            <button
                type="button"
                class="flex flex-col items-center gap-1 rounded-xl border px-2 py-2 text-[11px] font-semibold transition disabled:opacity-40"
                :class="hasBody && sample.options.show_body ? 'border-zinc-900 bg-zinc-900 text-white' : 'border-zinc-200 bg-white text-zinc-700'"
                :disabled="!hasBody"
                @click="sample.options.show_body = !sample.options.show_body"
            >
                <AlignLeft class="h-4 w-4" /> Text
            </button>
        </div>
        <template v-if="editableTexts">
            <textarea v-model="sample.title" rows="2" class="input py-2 text-xs" placeholder="Sample title" aria-label="Sample title" />
            <textarea v-model="sample.body" rows="2" class="input py-2 text-xs" placeholder="Sample text" aria-label="Sample text" />
        </template>
        <form class="flex gap-2" @submit.prevent="usePhoto">
            <input v-model="photoInput" type="url" class="input py-2 text-xs" placeholder="Try another photo address (https://…)" aria-label="Sample photo address" />
            <button type="submit" class="btn-secondary py-2" :disabled="!photoInput">Use</button>
        </form>
    </div>
</template>
