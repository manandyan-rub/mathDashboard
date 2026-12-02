<script setup>
import ScaledSlide from '@/Components/studio/ScaledSlide.vue';
import { Bookmark, Ellipsis, Heart, MessageCircle, Music2, Send, Share2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

/** Phone-style preview of the post on Instagram or TikTok, with live slides. */
const props = defineProps({
    platform: { type: String, default: 'instagram' },
    username: { type: String, default: 'your_account' },
    slides: { type: Array, required: true }, // rendered HTML strings
    caption: { type: String, default: '' },
    current: { type: Number, default: 0 },
});
const emit = defineEmits(['update:current']);

const track = ref(null);
const index = ref(props.current);
const expanded = ref(false);

watch(() => props.current, (i) => go(i, 'auto'));

function go(i, behavior = 'smooth') {
    if (!track.value) return;
    index.value = Math.max(0, Math.min(props.slides.length - 1, i));
    track.value.scrollTo({ left: track.value.clientWidth * index.value, behavior });
}

function onScroll() {
    if (!track.value) return;
    const i = Math.round(track.value.scrollLeft / track.value.clientWidth);
    if (i !== index.value) {
        index.value = i;
        emit('update:current', i);
    }
}

const captionBody = computed(() => props.caption.trim());
const short = computed(() => (captionBody.value.length > 125 && !expanded.value ? captionBody.value.slice(0, 125).trimEnd() + '…' : captionBody.value));
</script>

<template>
    <!-- Instagram -->
    <div v-if="platform !== 'tiktok'" class="mx-auto w-full max-w-[360px] overflow-hidden rounded-[28px] border-[6px] border-zinc-900 bg-white shadow-xl">
        <div class="flex items-center justify-between px-3 py-2.5">
            <div class="flex items-center gap-2.5">
                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-gradient-to-tr from-[#feda75] via-[#d62976] to-[#4f5bd5] p-[2px]">
                    <span class="flex h-full w-full items-center justify-center rounded-full bg-white text-[11px] font-bold uppercase text-zinc-900">{{ username.charAt(0) }}</span>
                </span>
                <span class="text-[13px] font-semibold text-zinc-900">{{ username }}</span>
            </div>
            <Ellipsis class="h-4 w-4 text-zinc-900" />
        </div>

        <div class="relative bg-black">
            <div ref="track" class="flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" @scroll.passive="onScroll">
                <div v-for="(html, i) in slides" :key="i" class="w-full shrink-0 snap-center">
                    <ScaledSlide><div class="h-full w-full" v-html="html" /></ScaledSlide>
                </div>
            </div>
            <span v-if="slides.length > 1" class="absolute right-2.5 top-2.5 rounded-full bg-black/60 px-2 py-0.5 text-[11px] font-semibold text-white">
                {{ index + 1 }}/{{ slides.length }}
            </span>
        </div>

        <div class="px-3 pb-3 pt-2">
            <div class="flex items-center justify-between text-zinc-900">
                <div class="flex items-center gap-3.5">
                    <Heart class="h-6 w-6" />
                    <MessageCircle class="h-6 w-6" />
                    <Send class="h-6 w-6" />
                </div>
                <div v-if="slides.length > 1" class="flex gap-1">
                    <button
                        v-for="(_, i) in slides"
                        :key="i"
                        type="button"
                        class="h-1.5 w-1.5 rounded-full"
                        :class="i === index ? 'bg-[#0095f6]' : 'bg-zinc-300'"
                        :aria-label="`Slide ${i + 1}`"
                        @click="go(i)"
                    />
                </div>
                <Bookmark class="h-6 w-6" />
            </div>
            <p class="mt-2 text-[13px] font-semibold text-zinc-900">1,234 likes</p>
            <p v-if="captionBody" class="mt-1 whitespace-pre-wrap break-words text-[13px] leading-[18px] text-zinc-900">
                <span class="font-semibold">{{ username }}</span>
                {{ short }}
                <button v-if="captionBody.length > 125" type="button" class="text-zinc-500" @click="expanded = !expanded">{{ expanded ? 'less' : 'more' }}</button>
            </p>
            <p class="mt-1.5 text-[10px] uppercase tracking-wide text-zinc-400">Just now</p>
        </div>
    </div>

    <!-- TikTok photo post -->
    <div v-else class="relative mx-auto aspect-[9/16] w-full max-w-[300px] overflow-hidden rounded-[28px] border-[6px] border-zinc-900 bg-black text-white shadow-xl">
        <div class="absolute inset-x-0 top-[14%]">
            <div ref="track" class="flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" @scroll.passive="onScroll">
                <div v-for="(html, i) in slides" :key="i" class="w-full shrink-0 snap-center">
                    <ScaledSlide><div class="h-full w-full" v-html="html" /></ScaledSlide>
                </div>
            </div>
            <div v-if="slides.length > 1" class="mt-2 flex justify-center gap-1">
                <button v-for="(_, i) in slides" :key="i" type="button" class="h-1 rounded-full transition-all" :class="i === index ? 'w-4 bg-white' : 'w-1 bg-white/40'" :aria-label="`Slide ${i + 1}`" @click="go(i)" />
            </div>
        </div>
        <div class="absolute right-2 top-[42%] flex flex-col items-center gap-4 text-[10px] font-semibold">
            <span class="flex h-9 w-9 items-center justify-center rounded-full border-2 border-white bg-zinc-700 text-xs font-bold uppercase">{{ username.charAt(0) }}</span>
            <span class="flex flex-col items-center gap-0.5"><Heart class="h-6 w-6 fill-white" />12K</span>
            <span class="flex flex-col items-center gap-0.5"><MessageCircle class="h-6 w-6" />321</span>
            <span class="flex flex-col items-center gap-0.5"><Bookmark class="h-6 w-6" />88</span>
            <span class="flex flex-col items-center gap-0.5"><Share2 class="h-6 w-6" />45</span>
        </div>
        <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/90 via-black/50 to-transparent px-3 pb-4 pt-10">
            <p class="text-[13px] font-semibold">@{{ username }}</p>
            <p v-if="captionBody" class="mt-1 line-clamp-3 whitespace-pre-wrap break-words text-[12px] leading-4 text-white/90">{{ captionBody }}</p>
            <p class="mt-2 flex items-center gap-1.5 text-[11px] text-white/80"><Music2 class="h-3.5 w-3.5" /> Recommended sound</p>
        </div>
    </div>
</template>
