<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PhotoPicker from '@/Components/studio/PhotoPicker.vue';
import ReelPanel from '@/Components/studio/ReelPanel.vue';
import PhonePreview from '@/Components/studio/PhonePreview.vue';
import PlatformIcon from '@/Components/PlatformIcon.vue';
import ScaledSlide from '@/Components/studio/ScaledSlide.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { confirmDialog } from '@/lib/confirm';
import {
    BODY_SIZES,
    TITLE_SIZES,
    ZOOM_MAX,
    ZOOM_MIN,
    defaultOptions,
    fieldText,
    parseObjectPosition,
    renderSlideHtml,
    usesBody,
    usesImage,
} from '@/lib/slide-engine';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlignLeft,
    ArrowLeft,
    BookOpen,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Contrast,
    Copy,
    Crosshair,
    Hash,
    Image as ImageIcon,
    Minus,
    Plus,
    Save,
    Send,
    Sparkles,
    Trash2,
    Type,
    X,
} from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';

const MAX_SLIDES = 10;

const props = defineProps({
    post: Object,
    layouts: Array,
    photos: Array,
    brand: String,
    aiAvailable: Boolean,
    editable: Boolean,
    reel: Object,
    voices: Object,
    geminiAvailable: Boolean,
    accounts: Array,
});

const layoutById = computed(() => Object.fromEntries(props.layouts.map((l) => [l.id, l])));
const platform = computed(() => props.post.instagram_account?.platform ?? 'instagram');
const username = computed(() => props.post.instagram_account?.username || props.post.instagram_account?.name || 'your_account');

// ---------------------------------------------------------------- state
let nextKey = 0;
const toEditor = (s) => ({
    key: nextKey++,
    layout_id: s.layout_id ?? props.layouts[0]?.id,
    title: s.title ?? '',
    body: s.body ?? '',
    image_url: s.image_url ?? null,
    options: { ...defaultOptions(), ...(s.options ?? {}) },
});

const slides = ref([]);
const caption = ref('');
const photos = ref([]);
const current = ref(0);
let saved = '';

function load() {
    const source = props.post.slides?.length
        ? props.post.slides
        : [{ layout_id: props.post.layout_id, title: props.post.display_title, body: null, image_url: props.post.feed_item?.image_url }];
    slides.value = source.map(toEditor);
    caption.value = props.post.caption ?? '';
    photos.value = [...props.photos];
    current.value = Math.min(current.value, slides.value.length - 1);
    saved = snapshot();
}

const payloadSlides = () =>
    slides.value.map(({ layout_id, title, body, image_url, options }) => ({
        layout_id,
        title,
        body: usesBody(layoutById.value[layout_id]?.template) && body ? body : null,
        image_url: image_url || null,
        options: Object.fromEntries(Object.entries(options).filter(([k, v]) => v !== null && JSON.stringify(v) !== JSON.stringify(defaultOptions()[k]))),
    }));
const snapshot = () => JSON.stringify([payloadSlides(), caption.value]);

load();
watch(() => props.post, load);

const dirty = computed(() => snapshot() !== saved);
const slide = computed(() => slides.value[current.value]);
const layout = computed(() => layoutById.value[slide.value?.layout_id] ?? props.layouts[0]);

// ---------------------------------------------------------------- rendering
function render(s, editable = false, template = null) {
    const l = template ?? layoutById.value[s.layout_id] ?? props.layouts[0];
    return renderSlideHtml(l?.template ?? '', {
        number: slides.value.indexOf(s) + 1,
        title: s.title,
        body: s.body,
        brand: props.brand,
        image: s.image_url,
        grayscale: l?.grayscale,
        options: s.options,
        editable,
    });
}

const rendered = computed(() => slides.value.map((s) => render(s)));
const editorHtml = computed(() => (slide.value ? render(slide.value, props.editable) : ''));

// ---------------------------------------------------------------- slides
function show(i) {
    current.value = Math.max(0, Math.min(slides.value.length - 1, i));
}

function addSlide() {
    if (slides.value.length >= MAX_SLIDES) return;
    const base = slide.value;
    slides.value.splice(current.value + 1, 0, toEditor({ layout_id: base?.layout_id, title: 'New slide', body: '', image_url: base?.image_url }));
    show(current.value + 1);
}

function duplicate(i) {
    if (slides.value.length >= MAX_SLIDES) return;
    const s = slides.value[i];
    slides.value.splice(i + 1, 0, toEditor(JSON.parse(JSON.stringify({ ...s, key: undefined }))));
    show(i + 1);
}

async function remove(i) {
    if (slides.value.length === 1) return;
    slides.value.splice(i, 1);
    show(Math.min(i, slides.value.length - 1));
}

// Drag to reorder in the filmstrip.
const dragFrom = ref(null);
function onDrop(to) {
    const from = dragFrom.value;
    dragFrom.value = null;
    if (from === null || from === to) return;
    const selected = slides.value[current.value];
    const [moved] = slides.value.splice(from, 1);
    slides.value.splice(to, 0, moved);
    current.value = slides.value.indexOf(selected);
}

// ---------------------------------------------------------------- inline text + photo panning
const canvas = ref(null);
const canvasFrame = ref(null);

// Click any text on the slide to edit it; the change is kept when you click away.
function onFocusOut(event) {
    const el = event.target.closest?.('[data-field]');
    if (!el || !slide.value) return;
    if (el.dataset.field === 'brand') {
        const brand = fieldText(el);
        slide.value.options.brand = brand && brand !== props.brand ? brand : null;
        return;
    }
    const text = fieldText(el);
    slide.value[el.dataset.field] = text;
}

// Enter finishes editing the brand; Escape leaves any field.
function onKeyDownInSlide(event) {
    const el = event.target.closest?.('[data-field]');
    if (!el) return;
    if (event.key === 'Escape' || (event.key === 'Enter' && el.dataset.field === 'brand')) {
        event.preventDefault();
        el.blur();
    }
}

let pan = null;
function onPointerDown(event) {
    const img = event.target.closest?.('[data-slide-image]');
    if (!img || !props.editable || !slide.value) return;
    event.preventDefault();
    const frame = img.parentElement.getBoundingClientRect();
    const [x, y] = parseObjectPosition(img.style.objectPosition);
    pan = { img, startX: event.clientX, startY: event.clientY, x, y, w: frame.width, h: frame.height };
    img.style.cursor = 'grabbing';
    window.addEventListener('pointermove', onPointerMove);
    window.addEventListener('pointerup', onPointerUp, { once: true });
}
function onPointerMove(event) {
    if (!pan) return;
    const zoom = (slide.value.options.image_zoom || 100) / 100;
    const nx = Math.max(0, Math.min(100, pan.x - ((event.clientX - pan.startX) / pan.w) * 100 / zoom));
    const ny = Math.max(0, Math.min(100, pan.y - ((event.clientY - pan.startY) / pan.h) * 100 / zoom));
    pan.nx = nx;
    pan.ny = ny;
    pan.img.style.objectPosition = `${nx}% ${ny}%`;
    pan.img.style.transformOrigin = `${nx}% ${ny}%`;
}
function onPointerUp(event) {
    window.removeEventListener('pointermove', onPointerMove);
    const moved = pan && Math.hypot(event.clientX - pan.startX, event.clientY - pan.startY) > 4;
    if (moved && pan.nx !== undefined) {
        slide.value.options.image_x = Math.round(pan.nx);
        slide.value.options.image_y = Math.round(pan.ny);
    } else if (pan) {
        // A click (not a drag) on the photo: choose another photo.
        pan.img.style.cursor = '';
        photoPickerOpen.value = true;
    }
    pan = null;
}

// ---------------------------------------------------------------- toolbar
const hasBody = computed(() => usesBody(layout.value?.template));
const hasImage = computed(() => usesImage(layout.value?.template));
const bw = computed(() => slide.value?.options.overlay ?? Boolean(layout.value?.grayscale));

function toggle(key) {
    if (key === 'overlay') slide.value.options.overlay = !bw.value;
    else slide.value.options[key] = !slide.value.options[key];
}

/** Current font size of a field as drawn (the layout's own size until changed). */
function fieldSize(field) {
    const own = slide.value?.options[`${field}_size`];
    if (own) return own;
    const el = canvas.value?.querySelector(`[data-field="${field}"]`);
    return el ? Math.round(parseFloat(getComputedStyle(el).fontSize)) : null;
}
const sizes = reactive({ title: null, body: null });
async function measure() {
    await nextTick();
    sizes.title = fieldSize('title');
    sizes.body = fieldSize('body');
}
watch(editorHtml, measure);
onMounted(measure);

function stepSize(field, dir) {
    const list = field === 'title' ? TITLE_SIZES : BODY_SIZES;
    const now = sizes[field] ?? list[Math.floor(list.length / 2)];
    const next = dir > 0 ? list.find((s) => s > now) : [...list].reverse().find((s) => s < now);
    if (next) slide.value.options[`${field}_size`] = next;
}

function stepZoom(dir) {
    const z = slide.value.options.image_zoom || 100;
    slide.value.options.image_zoom = Math.max(ZOOM_MIN, Math.min(ZOOM_MAX, z + dir * 15));
}

function resetPhoto() {
    Object.assign(slide.value.options, { image_x: null, image_y: null, image_zoom: 100 });
}

// ---------------------------------------------------------------- layouts
const showAllLayouts = ref(false);
const orderedLayouts = computed(() => {
    const selected = props.layouts.find((l) => l.id === slide.value?.layout_id);
    const rest = props.layouts.filter((l) => l !== selected);
    return selected ? [selected, ...rest] : rest;
});
const visibleLayouts = computed(() => (showAllLayouts.value ? orderedLayouts.value : orderedLayouts.value.slice(0, 6)));

function pickLayout(l) {
    slide.value.layout_id = l.id;
}

// ---------------------------------------------------------------- photos
const photoPickerOpen = ref(false);
function pickPhoto(url) {
    slide.value.image_url = url;
    if (url) resetPhoto();
    photoPickerOpen.value = false;
}
function addPhoto(url) {
    if (url && !photos.value.includes(url)) photos.value.unshift(url);
}

// ---------------------------------------------------------------- caption + hashtags
const captionLimit = computed(() => (platform.value === 'tiktok' ? 4000 : 2200));
const hashtags = computed(() => [...new Set((caption.value.match(/#[\p{L}\p{N}_]+/gu) ?? []).map((t) => t.slice(1)))]);
const newTag = ref('');

function addTag() {
    const tags = newTag.value
        .split(/[\s,]+/)
        .map((t) => t.replace(/^#+/, '').replace(/[^\p{L}\p{N}_]/gu, ''))
        .filter((t) => t && !hashtags.value.includes(t));
    newTag.value = '';
    if (!tags.length) return;
    const lines = caption.value.trimEnd().split('\n');
    const last = lines[lines.length - 1] ?? '';
    const add = tags.map((t) => `#${t}`).join(' ');
    if (/^\s*(#[\p{L}\p{N}_]+\s*)+$/u.test(last)) lines[lines.length - 1] = `${last.trimEnd()} ${add}`;
    else lines.push('', add);
    caption.value = lines.join('\n');
}

function removeTag(tag) {
    caption.value = caption.value
        .replace(new RegExp(`\\s?#${tag}(?![\\p{L}\\p{N}_])`, 'gu'), '')
        .replace(/\n{3,}/g, '\n\n')
        .trimEnd();
}

const showArticle = ref(false);

// ---------------------------------------------------------------- actions
const busy = ref('');
const errors = ref({});

function save(publish = false) {
    busy.value = publish ? 'publish' : 'save';
    errors.value = {};
    router.patch(
        route('posts.update', props.post.id),
        { caption: caption.value, slides: payloadSlides(), publish },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                saved = snapshot();
                if (publish) router.visit(route('posts.index', { status: 'queued' }));
            },
            onError: (e) => (errors.value = e),
            onFinish: () => (busy.value = ''),
        },
    );
}

async function generateWithAi(format = 'carousel') {
    if (dirty.value) {
        const ok = await confirmDialog({
            title: 'Replace your changes?',
            message: 'AI designs the post from the article again: slides and caption are replaced.',
            confirmLabel: 'Generate',
            danger: false,
        });
        if (!ok) return;
    }
    busy.value = 'ai';
    current.value = 0;
    router.post(route('posts.ai', props.post.id), { format }, { preserveScroll: true, onFinish: () => (busy.value = '') });
}

// Warn before leaving with unsaved changes.
const removeGuard = router.on('before', (event) => {
    const visit = event.detail.visit;
    if (!dirty.value || busy.value || visit.method !== 'get' || visit.only?.length) return;
    return window.confirm('You have unsaved changes. Leave the studio anyway?');
});
function beforeUnload(e) {
    if (dirty.value) {
        e.preventDefault();
        e.returnValue = '';
    }
}

// ← → switch slides when not typing.
function onKey(e) {
    if (e.target.closest?.('input, textarea, [contenteditable]')) return;
    if (e.key === 'ArrowLeft') show(current.value - 1);
    if (e.key === 'ArrowRight') show(current.value + 1);
}

onMounted(() => {
    window.addEventListener('beforeunload', beforeUnload);
    window.addEventListener('keydown', onKey);
});
onBeforeUnmount(() => {
    removeGuard();
    window.removeEventListener('beforeunload', beforeUnload);
    window.removeEventListener('keydown', onKey);
});

const firstError = computed(() => Object.values(errors.value)[0] ?? null);
const toolBtn = 'flex min-w-[4.25rem] flex-1 flex-col items-center justify-center gap-1 rounded-xl border px-2 py-2 text-[11px] font-semibold transition disabled:cursor-not-allowed disabled:opacity-40';
const toolOn = 'border-zinc-900 bg-zinc-900 text-white';
const toolOff = 'border-zinc-200 bg-white text-zinc-700 hover:border-zinc-400';
</script>

<template>
    <Head :title="`Studio · ${post.display_title}`" />

    <AuthenticatedLayout>
        <!-- Top bar -->
        <div class="sticky top-0 z-20 -mx-4 -mt-4 mb-6 border-b border-zinc-200 bg-canvas/90 px-4 py-3 backdrop-blur-md sm:-mx-6 sm:-mt-6 sm:px-6 lg:-mx-8 lg:-mt-8 lg:px-8">
            <div class="flex flex-wrap items-center gap-3">
                <Link :href="route('posts.index')" class="rounded-lg p-2 text-zinc-500 hover:bg-zinc-200/60 hover:text-zinc-900" aria-label="Back to the post queue">
                    <ArrowLeft class="h-5 w-5" />
                </Link>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <h1 class="truncate font-display text-lg font-extrabold text-zinc-950">{{ post.display_title }}</h1>
                        <StatusBadge :status="post.status" />
                        <span v-if="dirty" class="rounded-md bg-amber-100 px-1.5 py-0.5 text-[11px] font-bold text-amber-800">Unsaved</span>
                    </div>
                    <p class="flex items-center gap-1.5 text-xs text-zinc-500">
                        <PlatformIcon :platform="platform" class="h-3.5 w-3.5" />
                        {{ post.instagram_account?.name }} · {{ slides.length === 1 ? 'Single photo' : `Carousel · ${slides.length} slides` }}
                    </p>
                </div>
                <div v-if="editable" class="flex flex-wrap items-center gap-2">
                    <div v-if="aiAvailable" class="inline-flex overflow-hidden rounded-xl shadow-sm">
                        <button
                            type="button"
                            class="inline-flex items-center gap-2 bg-gradient-to-r from-violet-600 to-brand-500 px-4 py-2.5 text-xs font-bold text-white transition hover:opacity-90 disabled:opacity-50"
                            :disabled="!!busy"
                            title="AI turns the article into a 3–8 slide carousel"
                            @click="generateWithAi('carousel')"
                        >
                            <Sparkles class="h-4 w-4" /> {{ busy === 'ai' ? 'AI is designing…' : 'AI carousel' }}
                        </button>
                        <button
                            type="button"
                            class="border-l border-white/30 bg-brand-500 px-3 py-2.5 text-xs font-bold text-white transition hover:opacity-90 disabled:opacity-50"
                            :disabled="!!busy"
                            title="AI decides: one photo or a carousel"
                            @click="generateWithAi('auto')"
                        >
                            AI decides
                        </button>
                    </div>
                    <button type="button" class="btn-secondary" :disabled="!!busy" @click="save(false)">
                        <Save class="h-4 w-4" /> {{ busy === 'save' ? 'Saving…' : 'Save' }}
                    </button>
                    <button type="button" class="btn-primary" :disabled="!!busy" @click="save(true)">
                        <Send class="h-4 w-4" /> {{ busy === 'publish' ? 'Saving…' : post.status === 'failed' ? 'Save & retry' : 'Save & publish' }}
                    </button>
                </div>
            </div>
            <p v-if="firstError" class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-700">{{ firstError }}</p>
            <p v-else-if="post.error" class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-700">{{ post.error }}</p>
        </div>

        <div class="grid gap-6 xl:grid-cols-12">
            <!-- ===================== Editor ===================== -->
            <section class="min-w-0 space-y-4 xl:col-span-8">
                <!-- Filmstrip -->
                <div class="card flex items-stretch gap-2 p-2">
                    <div class="flex min-w-0 flex-1 gap-2 overflow-x-auto p-1">
                        <div
                            v-for="(s, i) in slides"
                            :key="s.key"
                            class="group relative w-16 shrink-0 sm:w-[4.5rem]"
                            :draggable="editable"
                            @dragstart="dragFrom = i"
                            @dragover.prevent
                            @drop="onDrop(i)"
                        >
                            <button
                                type="button"
                                class="block w-full overflow-hidden rounded-lg bg-zinc-100 transition"
                                :class="[i === current ? 'ring-2 ring-zinc-900 ring-offset-2' : 'opacity-80 hover:opacity-100', editable && 'cursor-grab active:cursor-grabbing']"
                                :aria-label="`Slide ${i + 1}`"
                                :aria-current="i === current"
                                @click="show(i)"
                            >
                                <ScaledSlide class="pointer-events-none"><div class="h-full w-full" v-html="rendered[i]" /></ScaledSlide>
                            </button>
                            <span class="absolute left-1 top-1 rounded bg-black/60 px-1 text-[10px] font-bold text-white">{{ i + 1 }}</span>
                            <div v-if="editable && i === current" class="absolute -right-1 -top-1 flex gap-0.5">
                                <button type="button" class="rounded-full bg-white p-1 text-zinc-700 shadow ring-1 ring-zinc-200 hover:text-zinc-900" title="Duplicate slide" :disabled="slides.length >= MAX_SLIDES" @click="duplicate(i)"><Copy class="h-3 w-3" /></button>
                                <button v-if="slides.length > 1" type="button" class="rounded-full bg-white p-1 text-rose-600 shadow ring-1 ring-zinc-200 hover:bg-rose-50" title="Delete slide" @click="remove(i)"><Trash2 class="h-3 w-3" /></button>
                            </div>
                        </div>
                    </div>
                    <button
                        v-if="editable"
                        type="button"
                        class="flex w-16 shrink-0 flex-col items-center justify-center gap-0.5 rounded-xl border border-dashed border-zinc-300 bg-white text-xs font-semibold text-zinc-700 transition hover:border-zinc-500 disabled:opacity-40 sm:w-[4.5rem]"
                        :disabled="slides.length >= MAX_SLIDES"
                        @click="addSlide"
                    >
                        <Plus class="h-4 w-4" /> Add
                        <span class="text-[10px] font-medium tabular-nums text-zinc-400">{{ slides.length }}/{{ MAX_SLIDES }}</span>
                    </button>
                </div>

                <div class="grid gap-5 lg:grid-cols-[minmax(0,468px)_minmax(0,1fr)]">
                    <!-- Big live slide -->
                    <div class="mx-auto w-full max-w-[468px] space-y-3">
                        <div ref="canvasFrame" class="relative overflow-hidden rounded-2xl bg-zinc-200 shadow-lg ring-1 ring-black/5">
                            <ScaledSlide :max-scale="1">
                                <div
                                    ref="canvas"
                                    class="h-full w-full [&_[data-field]:focus]:ring-2 [&_[data-field]:focus]:ring-brand-400 [&_[data-field]:hover]:ring-1 [&_[data-field]:hover]:ring-white/60"
                                    @focusout="onFocusOut"
                                    @keydown="onKeyDownInSlide"
                                    @pointerdown="onPointerDown"
                                    v-html="editorHtml"
                                />
                            </ScaledSlide>
                            <button
                                v-if="current > 0"
                                type="button"
                                class="absolute left-2 top-1/2 -translate-y-1/2 rounded-full bg-white/90 p-1.5 shadow-md hover:bg-white"
                                aria-label="Previous slide"
                                @click="show(current - 1)"
                            >
                                <ChevronLeft class="h-4 w-4" />
                            </button>
                            <button
                                v-if="current < slides.length - 1"
                                type="button"
                                class="absolute right-2 top-1/2 -translate-y-1/2 rounded-full bg-white/90 p-1.5 shadow-md hover:bg-white"
                                aria-label="Next slide"
                                @click="show(current + 1)"
                            >
                                <ChevronRight class="h-4 w-4" />
                            </button>
                        </div>
                        <p v-if="editable" class="text-center text-[11px] text-zinc-500">
                            Click any text to edit it · click the photo to change it, drag it to move it · ← → switch slides
                        </p>

                        <!-- Slide toolbar -->
                        <div v-if="editable && slide" class="flex flex-wrap gap-2">
                            <button type="button" :class="[toolBtn, hasImage && slide.image_url ? toolOn : toolOff]" :disabled="!hasImage" @click="photoPickerOpen = true">
                                <ImageIcon class="h-4 w-4" /> Photo
                            </button>
                            <button type="button" :class="[toolBtn, bw ? toolOn : toolOff]" :disabled="!slide.image_url" title="Black-and-white photo" @click="toggle('overlay')">
                                <Contrast class="h-4 w-4" /> B&amp;W
                            </button>
                            <button type="button" :class="[toolBtn, slide.options.show_title ? toolOn : toolOff]" @click="toggle('show_title')">
                                <Type class="h-4 w-4" /> Title
                            </button>
                            <button type="button" :class="[toolBtn, hasBody && slide.options.show_body ? toolOn : toolOff]" :disabled="!hasBody" :title="hasBody ? '' : 'This layout has no second text'" @click="toggle('show_body')">
                                <AlignLeft class="h-4 w-4" /> Text
                            </button>

                            <div class="flex w-full flex-wrap gap-2">
                                <div v-for="f in ['title', 'body']" :key="f" class="flex min-w-[8.5rem] flex-1 items-center justify-between rounded-xl border border-zinc-200 bg-white px-1">
                                    <button type="button" class="rounded-lg p-2 text-zinc-500 hover:bg-zinc-100 disabled:opacity-30" :disabled="f === 'body' && !hasBody" :aria-label="`Smaller ${f}`" @click="stepSize(f, -1)"><Minus class="h-3.5 w-3.5" /></button>
                                    <span class="text-center text-[11px] font-semibold text-zinc-700">
                                        {{ f === 'title' ? 'Title' : 'Text' }} <span class="tabular-nums text-zinc-400">{{ sizes[f] ?? '–' }}px</span>
                                    </span>
                                    <button type="button" class="rounded-lg p-2 text-zinc-500 hover:bg-zinc-100 disabled:opacity-30" :disabled="f === 'body' && !hasBody" :aria-label="`Bigger ${f}`" @click="stepSize(f, 1)"><Plus class="h-3.5 w-3.5" /></button>
                                </div>
                                <div class="flex min-w-[8.5rem] flex-1 items-center justify-between rounded-xl border border-zinc-200 bg-white px-1">
                                    <button type="button" class="rounded-lg p-2 text-zinc-500 hover:bg-zinc-100 disabled:opacity-30" :disabled="!slide.image_url || slide.options.image_zoom <= ZOOM_MIN" aria-label="Zoom out" @click="stepZoom(-1)"><Minus class="h-3.5 w-3.5" /></button>
                                    <span class="text-[11px] font-semibold text-zinc-700">Zoom <span class="tabular-nums text-zinc-400">{{ slide.options.image_zoom }}%</span></span>
                                    <button type="button" class="rounded-lg p-2 text-zinc-500 hover:bg-zinc-100 disabled:opacity-30" :disabled="!slide.image_url || slide.options.image_zoom >= ZOOM_MAX" aria-label="Zoom in" @click="stepZoom(1)"><Plus class="h-3.5 w-3.5" /></button>
                                </div>
                                <button type="button" class="rounded-xl border border-zinc-200 bg-white px-3 text-[11px] font-semibold text-zinc-600 hover:border-zinc-400 disabled:opacity-40" :disabled="!slide.image_url" title="Center the photo again" @click="resetPhoto">
                                    <Crosshair class="mx-auto h-3.5 w-3.5" /> Reset
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Layout gallery (drawn with this slide's content) -->
                    <div v-if="editable" class="min-w-0">
                        <div class="mb-2 flex items-center justify-between">
                            <p class="eyebrow">Layout for slide {{ current + 1 }}</p>
                            <span class="truncate text-xs font-semibold text-zinc-700">{{ layout?.name }}</span>
                        </div>
                        <div class="grid grid-cols-3 gap-2.5 sm:grid-cols-4 lg:grid-cols-2 2xl:grid-cols-3">
                            <button
                                v-for="l in visibleLayouts"
                                :key="l.id"
                                type="button"
                                class="group min-w-0 rounded-xl border-2 bg-white p-1 text-left transition"
                                :class="l.id === slide?.layout_id ? 'border-zinc-900' : 'border-transparent hover:border-zinc-300'"
                                :title="l.description"
                                @click="pickLayout(l)"
                            >
                                <ScaledSlide class="pointer-events-none rounded-lg"><div class="h-full w-full" v-html="render(slide, false, l)" /></ScaledSlide>
                                <span class="mt-1 block truncate px-0.5 text-[11px] font-semibold text-zinc-700">{{ l.name }}</span>
                            </button>
                        </div>
                        <button v-if="layouts.length > 6" type="button" class="mt-2 flex w-full items-center justify-center gap-1 rounded-xl py-2 text-xs font-semibold text-zinc-600 hover:bg-zinc-100" @click="showAllLayouts = !showAllLayouts">
                            {{ showAllLayouts ? 'Show fewer layouts' : `Show all ${layouts.length} layouts` }}
                            <ChevronDown class="h-3.5 w-3.5 transition" :class="showAllLayouts && 'rotate-180'" />
                        </button>
                        <p v-if="layout?.description" class="mt-3 rounded-xl bg-zinc-100 p-3 text-[11px] leading-relaxed text-zinc-600">{{ layout.description }}</p>
                    </div>
                </div>
            </section>

            <!-- ===================== Caption + preview ===================== -->
            <aside class="min-w-0 space-y-4 xl:col-span-4">
                <div class="card space-y-3 p-4">
                    <div class="flex items-center justify-between">
                        <label for="caption" class="text-xs font-semibold text-zinc-700">Caption</label>
                        <span class="text-[11px] tabular-nums" :class="caption.length > captionLimit ? 'font-bold text-rose-600' : 'text-zinc-400'">{{ caption.length }} / {{ captionLimit }}</span>
                    </div>
                    <textarea id="caption" v-model="caption" rows="7" class="input text-sm leading-relaxed" :readonly="!editable" />

                    <div>
                        <p class="mb-1.5 flex items-center gap-1 text-xs font-semibold text-zinc-700"><Hash class="h-3.5 w-3.5" /> Hashtags <span class="font-normal text-zinc-400">({{ hashtags.length }}/30)</span></p>
                        <div class="flex flex-wrap gap-1.5">
                            <span v-for="tag in hashtags" :key="tag" class="inline-flex items-center gap-1 rounded-lg bg-sky-50 py-1 pl-2 pr-1 text-xs font-semibold text-sky-700">
                                #{{ tag }}
                                <button v-if="editable" type="button" class="rounded p-0.5 hover:bg-sky-100" :aria-label="`Remove #${tag}`" @click="removeTag(tag)"><X class="h-3 w-3" /></button>
                            </span>
                            <form v-if="editable" class="flex min-w-[8rem] flex-1" @submit.prevent="addTag">
                                <input v-model="newTag" type="text" class="input py-1 text-xs" placeholder="Add hashtag…" aria-label="Add hashtag" @blur="addTag" />
                            </form>
                        </div>
                    </div>

                    <div v-if="post.feed_item" class="border-t border-zinc-100 pt-3">
                        <button type="button" class="flex w-full items-center justify-between text-xs font-semibold text-zinc-600 hover:text-zinc-900" @click="showArticle = !showArticle">
                            <span class="flex items-center gap-1.5"><BookOpen class="h-3.5 w-3.5" /> Source article</span>
                            <ChevronDown class="h-3.5 w-3.5 transition" :class="showArticle && 'rotate-180'" />
                        </button>
                        <div v-if="showArticle" class="mt-2 max-h-56 overflow-y-auto rounded-xl bg-zinc-50 p-3 text-xs leading-relaxed text-zinc-600">
                            <p class="font-semibold text-zinc-900">{{ post.feed_item.title }}</p>
                            <p v-if="post.feed_item.summary" class="mt-1 whitespace-pre-line">{{ post.feed_item.summary }}</p>
                            <a :href="post.feed_item.url" target="_blank" rel="noopener" class="mt-2 inline-block font-semibold text-brand-600 hover:underline">Open the original →</a>
                        </div>
                    </div>
                </div>

                <ReelPanel :post="post" :reel="reel" :voices="voices" :accounts="accounts" :gemini-available="geminiAvailable" :dirty="dirty" />

                <div class="xl:sticky xl:top-24">
                    <p class="eyebrow mb-2 flex items-center gap-1.5">
                        <PlatformIcon :platform="platform" class="h-3 w-3" /> How it looks on {{ platform === 'tiktok' ? 'TikTok' : 'Instagram' }}
                    </p>
                    <PhonePreview :platform="platform" :username="username" :slides="rendered" :caption="caption" :current="current" @update:current="show" />
                </div>
            </aside>
        </div>

        <PhotoPicker
            :open="photoPickerOpen"
            :photos="photos"
            :selected="slide?.image_url"
            :upload-url="route('posts.photos.store', post.id)"
            @close="photoPickerOpen = false"
            @select="pickPhoto"
            @uploaded="addPhoto"
        />
    </AuthenticatedLayout>
</template>
