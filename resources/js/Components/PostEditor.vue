<script setup>
import LayoutPicker from '@/Components/LayoutPicker.vue';
import { router } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, ImageOff, Plus, Trash2, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const MAX_SLIDES = 10;

const props = defineProps({
    post: { type: Object, default: null },
    layouts: { type: Array, required: true },
});
const emit = defineEmits(['close']);

const caption = ref('');
const slides = ref([]);
const errors = ref({});
const saving = ref(false);
const pickerFor = ref(null);

const isVideo = computed(() => props.post?.media_type === 'video');

const layoutById = computed(() => Object.fromEntries(props.layouts.map((l) => [l.id, l])));

// Photos to choose from: the article photo plus any photo a slide already uses.
const photos = computed(() => {
    const urls = [props.post?.feed_item?.image_url, ...(props.post?.slides ?? []).map((s) => s.image_url)].filter(Boolean);
    return [...new Set(urls)];
});

watch(
    () => props.post,
    (post) => {
        if (!post) return;
        caption.value = post.caption ?? '';
        slides.value = (post.slides?.length ? post.slides : [{ layout_id: post.layout_id, title: post.feed_item?.title ?? '', body: null, image_url: post.feed_item?.image_url ?? null }]).map((s) => ({
            layout_id: s.layout_id ?? props.layouts[0]?.id,
            title: s.title ?? '',
            body: s.body ?? '',
            image_url: s.image_url ?? '',
        }));
        errors.value = {};
    },
    { immediate: true },
);

function addSlide() {
    const last = slides.value[slides.value.length - 1];
    slides.value.push({ layout_id: last?.layout_id ?? props.layouts[0]?.id, title: '', body: '', image_url: last?.image_url ?? '' });
}

function move(i, delta) {
    const j = i + delta;
    const copy = [...slides.value];
    [copy[i], copy[j]] = [copy[j], copy[i]];
    slides.value = copy;
}

function remove(i) {
    slides.value = slides.value.filter((_, k) => k !== i);
}

function pickLayout(layout) {
    slides.value[pickerFor.value].layout_id = layout.id;
    pickerFor.value = null;
}

function save() {
    saving.value = true;
    router.patch(
        route('posts.update', props.post.id),
        isVideo.value ? { caption: caption.value } : {
            caption: caption.value,
            slides: slides.value.map((s) => ({
                layout_id: s.layout_id,
                title: s.title,
                body: layoutById.value[s.layout_id]?.uses_body && s.body ? s.body : null,
                image_url: s.image_url || null,
            })),
        },
        {
            preserveScroll: true,
            onSuccess: () => emit('close'),
            onError: (e) => (errors.value = e),
            onFinish: () => (saving.value = false),
        },
    );
}

function onKeydown(event) {
    if (event.key === 'Escape' && pickerFor.value === null) emit('close');
}
</script>

<template>
    <Transition enter-active-class="transition duration-150 ease-out" enter-from-class="opacity-0" leave-active-class="transition duration-100 ease-in" leave-to-class="opacity-0">
        <div v-if="post" class="fixed inset-0 z-[60] flex items-end justify-center bg-zinc-950/50 backdrop-blur-[2px] sm:items-center sm:p-4" @click.self="emit('close')" @keydown="onKeydown">
            <form class="flex max-h-[94vh] w-full max-w-3xl flex-col rounded-t-2xl border border-zinc-200 bg-white shadow-2xl sm:rounded-2xl" role="dialog" aria-modal="true" aria-label="Edit post" @submit.prevent="save">
                <div class="flex items-center justify-between border-b border-zinc-100 px-5 py-4">
                    <div class="min-w-0">
                        <h3 class="font-display text-base font-bold text-zinc-950">Edit post</h3>
                        <p class="truncate text-xs text-zinc-500">{{ post.display_title }}</p>
                    </div>
                    <button type="button" class="rounded-lg p-1.5 text-zinc-400 hover:bg-zinc-100 hover:text-zinc-900" aria-label="Close" @click="emit('close')">
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <div class="space-y-4 overflow-y-auto p-5">
                    <template v-if="!isVideo">
                    <div class="flex items-center justify-between">
                        <p class="eyebrow">{{ slides.length === 1 ? 'Single image' : `Carousel · ${slides.length} slides` }}</p>
                        <button type="button" class="btn-secondary py-1.5" :disabled="slides.length >= MAX_SLIDES" @click="addSlide">
                            <Plus class="h-3.5 w-3.5" /> Add slide
                        </button>
                    </div>

                    <div v-for="(slide, i) in slides" :key="i" class="flex gap-4 rounded-xl border border-zinc-200 bg-zinc-50/60 p-3.5">
                        <button
                            type="button"
                            class="group relative w-24 shrink-0 overflow-hidden rounded-lg border border-zinc-200 bg-white sm:w-28"
                            :title="`Layout: ${layoutById[slide.layout_id]?.name ?? 'none'} — click to change`"
                            @click="pickerFor = i"
                        >
                            <img v-if="layoutById[slide.layout_id]" :src="layoutById[slide.layout_id].thumbnail" alt="" class="aspect-[4/5] w-full object-cover" />
                            <span class="absolute inset-x-0 bottom-0 bg-zinc-900/80 px-1.5 py-1 text-center text-[10px] font-bold text-white">Change layout</span>
                        </button>

                        <div class="min-w-0 flex-1 space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="truncate text-xs font-bold text-zinc-900">
                                    {{ i + 1 }}. {{ layoutById[slide.layout_id]?.name ?? 'Choose a layout' }}
                                </span>
                                <span class="flex shrink-0 items-center gap-0.5">
                                    <button type="button" class="rounded p-1 text-zinc-400 hover:bg-zinc-200 hover:text-zinc-900 disabled:opacity-30" :disabled="i === 0" aria-label="Move up" @click="move(i, -1)"><ArrowUp class="h-3.5 w-3.5" /></button>
                                    <button type="button" class="rounded p-1 text-zinc-400 hover:bg-zinc-200 hover:text-zinc-900 disabled:opacity-30" :disabled="i === slides.length - 1" aria-label="Move down" @click="move(i, 1)"><ArrowDown class="h-3.5 w-3.5" /></button>
                                    <button type="button" class="rounded p-1 text-zinc-400 hover:bg-rose-50 hover:text-rose-600 disabled:opacity-30" :disabled="slides.length === 1" aria-label="Remove slide" @click="remove(i)"><Trash2 class="h-3.5 w-3.5" /></button>
                                </span>
                            </div>
                            <label class="block">
                                <span class="sr-only">Title</span>
                                <textarea v-model="slide.title" rows="2" class="input py-2 text-sm" maxlength="500" placeholder="Title on the image" />
                            </label>
                            <label v-if="layoutById[slide.layout_id]?.uses_body" class="block">
                                <span class="sr-only">Body</span>
                                <textarea v-model="slide.body" rows="2" class="input py-2 text-sm" maxlength="2000" placeholder="Second text (optional)" />
                            </label>
                            <div v-if="layoutById[slide.layout_id]?.uses_image !== false" class="flex flex-wrap items-center gap-2">
                                <button
                                    v-for="url in photos"
                                    :key="url"
                                    type="button"
                                    class="h-10 w-10 overflow-hidden rounded-md border-2"
                                    :class="slide.image_url === url ? 'border-zinc-900' : 'border-transparent opacity-70 hover:opacity-100'"
                                    :aria-pressed="slide.image_url === url"
                                    aria-label="Use this photo"
                                    @click="slide.image_url = url"
                                >
                                    <img :src="url" alt="" class="h-full w-full object-cover" referrerpolicy="no-referrer" />
                                </button>
                                <button
                                    type="button"
                                    class="flex h-10 w-10 items-center justify-center rounded-md border-2 bg-white text-zinc-400"
                                    :class="!slide.image_url ? 'border-zinc-900 text-zinc-900' : 'border-zinc-200 hover:text-zinc-700'"
                                    :aria-pressed="!slide.image_url"
                                    title="No photo"
                                    @click="slide.image_url = ''"
                                >
                                    <ImageOff class="h-4 w-4" />
                                </button>
                            </div>
                            <p v-if="errors[`slides.${i}.title`]" class="text-xs text-rose-600">{{ errors[`slides.${i}.title`] }}</p>
                        </div>
                    </div>

                    </template>
                    <video v-else-if="post.video_url" :src="post.video_url" :poster="post.image_url" controls playsinline class="mx-auto max-h-72 rounded-xl bg-black" />

                    <label class="block">
                        <span class="mb-1.5 block text-xs font-semibold text-zinc-700">Caption</span>
                        <textarea v-model="caption" rows="7" class="input text-sm" maxlength="2200" />
                        <span class="mt-1 block text-right text-[11px] tabular-nums text-zinc-400">{{ caption.length }} / 2200</span>
                        <span v-if="errors.caption" class="block text-xs text-rose-600">{{ errors.caption }}</span>
                    </label>
                </div>

                <div class="flex justify-end gap-2 border-t border-zinc-100 px-5 py-4">
                    <button type="button" class="btn-secondary" @click="emit('close')">Cancel</button>
                    <button type="submit" class="btn-dark" :disabled="saving">{{ saving ? 'Saving…' : isVideo ? 'Save caption' : 'Save and redraw' }}</button>
                </div>
            </form>

            <LayoutPicker
                :open="pickerFor !== null"
                :layouts="layouts"
                :selected="pickerFor !== null ? slides[pickerFor]?.layout_id : null"
                :title="`Layout for slide ${pickerFor + 1}`"
                @close="pickerFor = null"
                @select="pickLayout"
            />
        </div>
    </Transition>
</template>
