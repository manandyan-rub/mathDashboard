<script setup>
/**
 * Visual layout editor: place texts, the post photo, shapes and images on
 * the 468×585 slide, Canva-style. Moveable (MIT, github.com/daybrush/moveable)
 * gives drag, resize, rotate and snapping with guides. The canvas shows the
 * compiled template through slide-engine.js, so it looks exactly like the
 * posted image.
 */
import ColorField from '@/Components/layout-editor/ColorField.vue';
import { getJson, postForm } from '@/lib/http';
import { SHOW_OPTIONS, TEXT_FIELDS, cloneDesign, compileDesign, makeLayer, newId } from '@/lib/layout-design';
import { SLIDE_HEIGHT as H, SLIDE_WIDTH as W, renderSlideHtml } from '@/lib/slide-engine';
import Moveable from 'moveable';
import {
    AlignCenter,
    AlignCenterHorizontal,
    AlignCenterVertical,
    AlignEndHorizontal,
    AlignEndVertical,
    AlignLeft,
    AlignRight,
    AlignStartHorizontal,
    AlignStartVertical,
    ArrowDownToLine,
    ArrowUpToLine,
    ChevronDown,
    ChevronUp,
    Circle,
    Copy,
    Eye,
    EyeOff,
    FoldVertical,
    Grid3x3,
    Hash,
    Image as ImageIcon,
    ImagePlus,
    Lock,
    Magnet,
    Minus,
    Redo2,
    Square,
    SquareDashed,
    Tag,
    TextCursorInput,
    Trash2,
    Type,
    Undo2,
    Unlock,
} from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';

const design = defineModel('design', { type: Object, required: true });
const props = defineProps({
    sample: { type: Object, required: true }, // { title, body, brand, image_url, options }
    grayscale: Boolean,
});

const canvas = ref(null);
const selectedId = ref(null);
const present = ref(new Set()); // layer ids drawn in the current preview
const view = reactive({ snap: true, guides: true });

const layers = computed(() => design.value.layers);
const selected = computed(() => layers.value.find((l) => l.id === selectedId.value) ?? null);
const layersTopFirst = computed(() => [...layers.value].reverse());

const html = computed(() =>
    renderSlideHtml(compileDesign(design.value), {
        title: props.sample.title,
        body: props.sample.body,
        brand: props.sample.brand,
        image: props.sample.image_url,
        grayscale: props.grayscale,
        options: props.sample.options,
        editable: false,
        number: 1,
    }),
);

// ------------------------------------------------------------ add / remove

const ADD = [
    { kind: 'title', label: 'Title', icon: Type },
    { kind: 'body', label: 'Text', icon: AlignLeft },
    { kind: 'brand', label: 'Brand', icon: Tag },
    { kind: 'number', label: 'Number', icon: Hash },
    { kind: 'static', label: 'Fixed text', icon: TextCursorInput },
    { kind: 'image', label: 'Post photo', icon: ImageIcon },
    { kind: 'rect', label: 'Rectangle', icon: Square },
    { kind: 'ellipse', label: 'Circle', icon: Circle },
    { kind: 'line', label: 'Line', icon: Minus },
    { kind: 'shade', label: 'Shade', icon: FoldVertical },
    { kind: 'asset', label: 'Logo / image', icon: ImagePlus },
];

function add(kind) {
    const layer = makeLayer(kind);
    const list = design.value.layers;
    if (kind === 'image') {
        list.unshift(layer); // photos go to the back
    } else if (kind === 'shade') {
        const lastPhoto = list.map((l) => l.type).lastIndexOf('image');
        list.splice(lastPhoto + 1, 0, layer); // just above the photo
    } else {
        list.push(layer);
    }
    select(layer.id);
    if (kind === 'asset') loadAssets();
}

function remove(id = selectedId.value) {
    const i = layers.value.findIndex((l) => l.id === id);
    if (i < 0) return;
    design.value.layers.splice(i, 1);
    if (selectedId.value === id) select(null);
}

function duplicate(id = selectedId.value) {
    const i = layers.value.findIndex((l) => l.id === id);
    if (i < 0) return;
    const copy = { ...cloneDesign(layers.value[i]), id: newId(), name: `${layers.value[i].name} copy`, locked: false };
    copy.x += 12;
    copy.y += 12;
    design.value.layers.splice(i + 1, 0, copy);
    select(copy.id);
}

function move(id, step) {
    const list = design.value.layers;
    const i = list.findIndex((l) => l.id === id);
    const j = step === 'front' ? list.length - 1 : step === 'back' ? 0 : i + step;
    if (i < 0 || j < 0 || j >= list.length || i === j) return;
    const [layer] = list.splice(i, 1);
    list.splice(j, 0, layer);
}

function alignTo(where) {
    const l = selected.value;
    if (!l) return;
    if (where === 'left') l.x = 0;
    if (where === 'center') l.x = Math.round((W - l.w) / 2);
    if (where === 'right') l.x = W - l.w;
    if (where === 'top') l.y = 0;
    if (where === 'middle') l.y = Math.round((H - l.h) / 2);
    if (where === 'bottom') l.y = H - l.h;
}

// ------------------------------------------------------------ selection + Moveable

let moveable = null;
let gesture = null;

function layerEl(id) {
    return id ? canvas.value?.querySelector(`[data-layer="${CSS.escape(id)}"]`) : null;
}

function select(id) {
    selectedId.value = id;
    nextTick(refreshTarget);
}

function refreshTarget() {
    if (!moveable || !canvas.value) return;
    const all = [...canvas.value.querySelectorAll('[data-layer]')];
    present.value = new Set(all.map((el) => el.dataset.layer));

    const layer = selected.value;
    const el = layer && !layer.hidden ? layerEl(layer.id) : null;
    const locked = Boolean(layer?.locked);

    // Only set what changed: every change re-renders Moveable, which would
    // cancel a drag that has just started.
    const set = (key, value) => {
        if (moveable[key] !== value) moveable[key] = value;
    };
    set('target', el);
    set('draggable', !locked);
    set('resizable', !locked);
    set('rotatable', !locked);
    set('snappable', view.snap);
    // Snap to other layers, except full-slide ones (photos, shades, backgrounds).
    const guides = all.filter((other) => other !== el && !(other.offsetWidth >= W - 1 && other.offsetHeight >= H - 1));
    const current = moveable.elementGuidelines ?? [];
    if (guides.length !== current.length || guides.some((g, i) => g !== current[i])) moveable.elementGuidelines = guides;
    if (el && !gesture) moveable.updateRect();
}

watch(html, () => nextTick(refreshTarget), { flush: 'post' });
watch(() => view.snap, refreshTarget);

function layerAt(event) {
    const point = event.touches?.[0] ?? event;
    for (const el of document.elementsFromPoint(point.clientX, point.clientY)) {
        const hit = el.closest?.('[data-layer]');
        if (!hit || !canvas.value.contains(hit)) continue;
        const layer = layers.value.find((l) => l.id === hit.dataset.layer);
        if (layer && !layer.locked) return layer;
    }
    return null;
}

function onPointerDown(event) {
    // mousedown/touchstart, not pointerdown: Moveable listens to those, and
    // the drag below must start from the same event it would have seen.
    if ((event.button ?? 0) !== 0 || event.target.closest('.moveable-control-box')) return;
    const layer = layerAt(event);
    if (!layer) {
        select(null);
        return;
    }
    if (layer.id === selectedId.value) return; // Moveable handles it
    // Selecting doesn't redraw the slide, so the element is already there:
    // point Moveable at it now and start dragging in the same gesture.
    selectedId.value = layer.id;
    if (!moveable || layer.locked) {
        nextTick(refreshTarget);
        return;
    }
    const waiting = moveable.waitToChangeTarget();
    refreshTarget();
    // Let Moveable finish re-rendering for the new target before the drag starts.
    waiting.then(() => requestAnimationFrame(() => moveable.dragStart(event)));
}

function commit(patch) {
    const layer = layers.value.find((l) => l.id === gesture?.id);
    if (!layer) return;
    for (const [key, value] of Object.entries(patch)) {
        if (value != null && Number.isFinite(value)) layer[key] = Math.round(value * 10) / 10;
    }
}

onMounted(() => {
    moveable = new Moveable(canvas.value, {
        target: null,
        draggable: true,
        resizable: true,
        rotatable: true,
        snappable: true,
        origin: false,
        throttleResize: 1,
        throttleRotate: 1,
        renderDirections: ['nw', 'n', 'ne', 'w', 'e', 'sw', 's', 'se'],
        rotationPosition: 'top',
        snapContainer: canvas.value,
        snapThreshold: 6,
        isDisplaySnapDigit: true,
        snapGap: true,
        snapDirections: { top: true, left: true, bottom: true, right: true, center: true, middle: true },
        elementSnapDirections: { top: true, left: true, bottom: true, right: true, center: true, middle: true },
        verticalGuidelines: [0, W / 2, W],
        horizontalGuidelines: [0, H / 2, H],
        snapRotationDegrees: [0, 45, 90, 135, 180, 225, 270, 315],
        snapRotationThreshold: 4,
    });

    moveable
        .on('dragStart', () => (gesture = { id: selectedId.value }))
        .on('drag', (e) => {
            e.target.style.left = `${e.left}px`;
            e.target.style.top = `${e.top}px`;
            Object.assign(gesture, { x: e.left, y: e.top });
        })
        .on('dragEnd', () => {
            commit({ x: gesture?.x, y: gesture?.y });
            gesture = null;
        })
        .on('resizeStart', (e) => {
            gesture = { id: selectedId.value };
            e.setOrigin(['%', '%']);
        })
        .on('resize', (e) => {
            const s = e.target.style;
            s.width = `${e.width}px`;
            s.height = `${e.height}px`;
            s.left = `${e.drag.left}px`;
            s.top = `${e.drag.top}px`;
            Object.assign(gesture, { w: e.width, h: e.height, x: e.drag.left, y: e.drag.top });
        })
        .on('resizeEnd', () => {
            commit({ w: gesture?.w, h: gesture?.h, x: gesture?.x, y: gesture?.y });
            gesture = null;
        })
        .on('rotateStart', () => (gesture = { id: selectedId.value }))
        .on('rotate', (e) => {
            e.target.style.transform = `rotate(${e.rotation}deg)`;
            gesture.rotate = ((e.rotation % 360) + 540) % 360 - 180;
        })
        .on('rotateEnd', () => {
            commit({ rotate: gesture?.rotate });
            gesture = null;
        });

    window.addEventListener('keydown', onKey);
    window.addEventListener('keyup', onKeyUp);
    refreshTarget();
});

onBeforeUnmount(() => {
    moveable?.destroy();
    window.removeEventListener('keydown', onKey);
    window.removeEventListener('keyup', onKeyUp);
});

// ------------------------------------------------------------ history

const past = ref([JSON.stringify(design.value)]);
const future = ref([]);
let pending = null;

function record(now) {
    pending = null;
    if (past.value.at(-1) === now) return;
    past.value.push(now);
    if (past.value.length > 100) past.value.shift();
    future.value = [];
}

watch(
    () => JSON.stringify(design.value),
    (now) => {
        clearTimeout(pending?.timer);
        pending = { now, timer: setTimeout(() => record(now), 300) };
    },
);

function flush() {
    if (pending) {
        clearTimeout(pending.timer);
        record(pending.now);
    }
}

function restore(snapshot) {
    design.value = JSON.parse(snapshot);
    if (!design.value.layers.some((l) => l.id === selectedId.value)) selectedId.value = null;
    nextTick(refreshTarget);
}

function undo() {
    flush();
    if (past.value.length < 2) return;
    future.value.push(past.value.pop());
    restore(past.value.at(-1));
}

function redo() {
    flush();
    const next = future.value.pop();
    if (!next) return;
    past.value.push(next);
    restore(next);
}

// ------------------------------------------------------------ keyboard

function typing(event) {
    const el = event.target;
    return el?.closest?.('input, textarea, select, [contenteditable="true"], [contenteditable="plaintext-only"]');
}

function onKey(event) {
    if (typing(event)) return;
    const mod = event.metaKey || event.ctrlKey;
    const key = event.key.toLowerCase();

    if (mod && key === 'z') {
        event.preventDefault();
        event.shiftKey ? redo() : undo();
        return;
    }
    if (mod && key === 'y') {
        event.preventDefault();
        redo();
        return;
    }
    if (event.key === 'Shift' && moveable) moveable.keepRatio = true;

    const layer = selected.value;
    if (!layer) return;

    if (mod && key === 'd') {
        event.preventDefault();
        duplicate();
    } else if (event.key === 'Delete' || event.key === 'Backspace') {
        event.preventDefault();
        remove();
    } else if (event.key === 'Escape') {
        select(null);
    } else if (event.key.startsWith('Arrow') && !layer.locked) {
        event.preventDefault();
        const step = event.shiftKey ? 10 : 1;
        if (event.key === 'ArrowLeft') layer.x -= step;
        if (event.key === 'ArrowRight') layer.x += step;
        if (event.key === 'ArrowUp') layer.y -= step;
        if (event.key === 'ArrowDown') layer.y += step;
    } else if (key === ']') {
        move(layer.id, mod ? 'front' : 1);
    } else if (key === '[') {
        move(layer.id, mod ? 'back' : -1);
    }
}

function onKeyUp(event) {
    if (event.key === 'Shift' && moveable) moveable.keepRatio = false;
}

// ------------------------------------------------------------ uploaded images

const assets = ref(null);
const uploading = ref(false);
const assetError = ref('');

async function loadAssets() {
    if (assets.value) return;
    try {
        assets.value = (await getJson(route('layouts.assets.index'))).assets;
    } catch (e) {
        assetError.value = e.message;
    }
}

async function upload(event) {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (!file || !selected.value) return;
    uploading.value = true;
    assetError.value = '';
    try {
        const data = new FormData();
        data.append('file', file);
        const asset = await postForm(route('layouts.assets.store'), data);
        assets.value = [asset, ...(assets.value ?? [])];
        useAsset(asset);
    } catch (e) {
        assetError.value = e.message;
    } finally {
        uploading.value = false;
    }
}

function useAsset(asset) {
    const layer = selected.value;
    if (!layer || layer.type !== 'asset') return;
    layer.src = asset.src;
    // Keep the box's width, match the image's proportions.
    if (asset.width && asset.height) layer.h = Math.max(8, Math.round((layer.w * asset.height) / asset.width));
}

watch(
    () => selected.value?.type,
    (type) => type === 'asset' && loadAssets(),
);

// ------------------------------------------------------------ panel helpers

const weights = [300, 400, 500, 600, 700, 800, 900];
const fieldOptions = Object.entries(TEXT_FIELDS).map(([value, f]) => ({ value, label: f.label }));

function layerLabel(layer) {
    if (layer.type === 'text') return TEXT_FIELDS[layer.field]?.label ?? 'Text';
    return { image: 'Post photo', shape: layer.shape === 'ellipse' ? 'Circle' : 'Shape', asset: 'Image' }[layer.type];
}

function iconFor(layer) {
    if (layer.type === 'text') return { title: Type, body: AlignLeft, brand: Tag, number: Hash, static: TextCursorInput }[layer.field] ?? Type;
    if (layer.type === 'image') return ImageIcon;
    if (layer.type === 'asset') return ImagePlus;
    return layer.shape === 'ellipse' ? Circle : Square;
}

function setFillType(type) {
    const fill = selected.value?.fill ?? design.value.background;
    setFill(fill, type);
}

function setFill(fill, type) {
    if (fill.type === type) return;
    if (type === 'gradient') {
        Object.assign(fill, { type, from: fill.color ?? '#000000', to: 'rgba(0,0,0,0)', angle: fill.angle ?? 180, fromStop: 0, toStop: 100 });
    } else {
        Object.assign(fill, { type, color: fill.from ?? fill.color ?? '#000000' });
    }
}

function changeField(field) {
    const layer = selected.value;
    layer.field = field;
    layer.name = TEXT_FIELDS[field].label;
    if (field === 'static' && !layer.text) layer.text = 'Your text';
}

const hiddenInPreview = (layer) => !layer.hidden && !present.value.has(layer.id);
const previewHint = (layer) => {
    if (layer.type === 'image' || layer.show === 'image') return 'Shown only when the post has a photo — turn the sample photo on.';
    if (layer.show === 'no-image') return 'Shown only when the post has no photo — turn the sample photo off.';
    if (layer.field === 'body') return 'Shown only when the post has a text — turn the sample text on.';
    return 'Not shown in this preview.';
};

defineExpose({ undo, redo });
</script>

<template>
    <div class="grid gap-4 xl:grid-cols-[220px_auto_300px]">
        <!-- Left: add + layers -->
        <div class="space-y-4">
            <div class="card p-3">
                <p class="eyebrow mb-2">Add</p>
                <div class="grid grid-cols-3 gap-1.5 xl:grid-cols-2">
                    <button
                        v-for="item in ADD"
                        :key="item.kind"
                        type="button"
                        class="flex items-center gap-1.5 rounded-lg border border-zinc-200 bg-white px-2 py-1.5 text-left text-[11px] font-semibold text-zinc-700 transition hover:border-zinc-900 hover:text-zinc-900"
                        @click="add(item.kind)"
                    >
                        <component :is="item.icon" class="h-3.5 w-3.5 shrink-0" /> {{ item.label }}
                    </button>
                </div>
            </div>

            <div class="card p-3">
                <p class="eyebrow mb-2">Layers <span class="font-normal normal-case tracking-normal text-zinc-400">— top first</span></p>
                <p v-if="!layers.length" class="py-4 text-center text-xs text-zinc-400">Nothing yet. Add a title to start.</p>
                <ul class="space-y-0.5">
                    <li
                        v-for="layer in layersTopFirst"
                        :key="layer.id"
                        class="group flex cursor-pointer items-center gap-1.5 rounded-lg px-2 py-1.5 text-xs"
                        :class="layer.id === selectedId ? 'bg-zinc-900 text-white' : 'text-zinc-700 hover:bg-zinc-100'"
                        @click="select(layer.id)"
                    >
                        <component :is="iconFor(layer)" class="h-3.5 w-3.5 shrink-0 opacity-70" />
                        <span class="min-w-0 flex-1 truncate" :class="{ 'opacity-40': layer.hidden || hiddenInPreview(layer) }" :title="hiddenInPreview(layer) ? previewHint(layer) : null">
                            {{ layer.name }}
                        </span>
                        <button type="button" class="opacity-50 hover:opacity-100" :title="layer.locked ? 'Unlock' : 'Lock'" @click.stop="layer.locked = !layer.locked; nextTick(refreshTarget)">
                            <component :is="layer.locked ? Lock : Unlock" class="h-3 w-3" :class="{ 'opacity-0 group-hover:opacity-100': !layer.locked }" />
                        </button>
                        <button type="button" class="opacity-50 hover:opacity-100" :title="layer.hidden ? 'Show' : 'Hide'" @click.stop="layer.hidden = !layer.hidden">
                            <component :is="layer.hidden ? EyeOff : Eye" class="h-3 w-3" :class="{ 'opacity-0 group-hover:opacity-100': !layer.hidden }" />
                        </button>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Center: canvas -->
        <div class="space-y-3">
            <div class="flex items-center gap-1">
                <button type="button" class="tool-btn" title="Undo (Ctrl+Z)" :disabled="past.length < 2" @click="undo"><Undo2 class="h-4 w-4" /></button>
                <button type="button" class="tool-btn" title="Redo (Ctrl+Shift+Z)" :disabled="!future.length" @click="redo"><Redo2 class="h-4 w-4" /></button>
                <span class="mx-1 h-5 w-px bg-zinc-200" />
                <button type="button" class="tool-btn" :class="{ 'tool-btn-on': view.snap }" title="Snap to edges, center and other layers" @click="view.snap = !view.snap"><Magnet class="h-4 w-4" /></button>
                <button type="button" class="tool-btn" :class="{ 'tool-btn-on': view.guides }" title="Show margins and the profile-grid crop" @click="view.guides = !view.guides"><Grid3x3 class="h-4 w-4" /></button>
                <span class="ms-auto text-[11px] text-zinc-400">468 × 585 · posted at 1080 × 1350</span>
            </div>

            <div class="relative mx-auto w-fit rounded-sm bg-zinc-200 shadow-lg ring-1 ring-black/10">
                <div
                    ref="canvas"
                    class="relative select-none overflow-visible"
                    :style="{ width: `${W}px`, height: `${H}px`, fontFamily: `'Google Sans', 'Noto Sans', Inter, sans-serif` }"
                    @mousedown="onPointerDown"
                    @touchstart="onPointerDown"
                >
                    <div class="absolute inset-0 overflow-hidden" v-html="html" />
                    <div v-if="view.guides" class="pointer-events-none absolute inset-0">
                        <div class="absolute inset-[24px] border border-dashed border-sky-400/50" title="24px margin" />
                        <!-- Instagram's profile grid shows posts cut to 3:4 -->
                        <div class="absolute inset-y-0 left-0 w-[14.6px] bg-sky-500/15" />
                        <div class="absolute inset-y-0 right-0 w-[14.6px] bg-sky-500/15" />
                    </div>
                </div>
            </div>
            <p class="text-center text-[11px] text-zinc-500">
                Drag to move · handles to resize and rotate · <kbd>Shift</kbd> keeps proportions · arrows nudge · <kbd>Ctrl</kbd>+<kbd>D</kbd> duplicate · <kbd>Del</kbd> remove
                <template v-if="view.guides"><br />Blue side strips: cut off in the Instagram profile grid (3:4). Dashed line: 24px safe margin.</template>
            </p>

            <slot name="below-canvas" />
        </div>

        <!-- Right: properties -->
        <div class="space-y-4">
            <div v-if="!selected" class="card space-y-4 p-4">
                <div>
                    <p class="eyebrow">Background</p>
                    <p class="mt-1 text-[11px] text-zinc-500">Click a layer on the slide or in the list to edit it.</p>
                </div>
                <div class="seg">
                    <button type="button" :class="{ on: design.background.type !== 'gradient' }" @click="setFill(design.background, 'solid')">Color</button>
                    <button type="button" :class="{ on: design.background.type === 'gradient' }" @click="setFill(design.background, 'gradient')">Gradient</button>
                </div>
                <ColorField v-if="design.background.type !== 'gradient'" v-model="design.background.color" label="Color" />
                <template v-else>
                    <ColorField v-model="design.background.from" label="From" />
                    <ColorField v-model="design.background.to" label="To" />
                    <label class="prop">Angle <input v-model.number="design.background.angle" type="number" step="15" class="num" /></label>
                </template>
            </div>

            <div v-else class="card space-y-4 p-4">
                <div class="flex items-center gap-2">
                    <input v-model="selected.name" type="text" class="input min-w-0 flex-1 py-1.5 text-sm font-semibold" aria-label="Layer name" />
                    <button type="button" class="tool-btn" title="Duplicate (Ctrl+D)" @click="duplicate()"><Copy class="h-4 w-4" /></button>
                    <button type="button" class="tool-btn text-red-600" title="Delete (Del)" @click="remove()"><Trash2 class="h-4 w-4" /></button>
                </div>
                <p class="-mt-2 text-[11px] text-zinc-500">
                    {{ layerLabel(selected) }}<template v-if="selected.type === 'text'"> — {{ TEXT_FIELDS[selected.field]?.hint }}</template>
                    <template v-if="hiddenInPreview(selected)"><br /><span class="text-amber-600">{{ previewHint(selected) }}</span></template>
                </p>

                <!-- Position -->
                <div class="grid grid-cols-4 gap-1.5">
                    <label class="prop-sm">X <input v-model.number="selected.x" type="number" class="num" /></label>
                    <label class="prop-sm">Y <input v-model.number="selected.y" type="number" class="num" /></label>
                    <label class="prop-sm">W <input v-model.number="selected.w" type="number" min="1" class="num" /></label>
                    <label class="prop-sm">H <input v-model.number="selected.h" type="number" min="1" class="num" /></label>
                    <label class="prop-sm">° <input v-model.number="selected.rotate" type="number" step="1" class="num" /></label>
                    <label class="prop-sm col-span-3">Opacity
                        <input v-model.number="selected.opacity" type="range" min="0" max="1" step="0.05" class="mt-2 w-full accent-zinc-900" />
                    </label>
                </div>
                <div class="flex flex-wrap items-center gap-1">
                    <button type="button" class="tool-btn" title="Align left" @click="alignTo('left')"><AlignStartVertical class="h-4 w-4" /></button>
                    <button type="button" class="tool-btn" title="Center horizontally" @click="alignTo('center')"><AlignCenterVertical class="h-4 w-4" /></button>
                    <button type="button" class="tool-btn" title="Align right" @click="alignTo('right')"><AlignEndVertical class="h-4 w-4" /></button>
                    <button type="button" class="tool-btn" title="Align top" @click="alignTo('top')"><AlignStartHorizontal class="h-4 w-4" /></button>
                    <button type="button" class="tool-btn" title="Center vertically" @click="alignTo('middle')"><AlignCenterHorizontal class="h-4 w-4" /></button>
                    <button type="button" class="tool-btn" title="Align bottom" @click="alignTo('bottom')"><AlignEndHorizontal class="h-4 w-4" /></button>
                    <span class="mx-0.5 h-5 w-px bg-zinc-200" />
                    <button type="button" class="tool-btn" title="Bring forward ( ] )" @click="move(selected.id, 1)"><ChevronUp class="h-4 w-4" /></button>
                    <button type="button" class="tool-btn" title="Send backward ( [ )" @click="move(selected.id, -1)"><ChevronDown class="h-4 w-4" /></button>
                    <button type="button" class="tool-btn" title="Bring to front (Ctrl+])" @click="move(selected.id, 'front')"><ArrowUpToLine class="h-4 w-4" /></button>
                    <button type="button" class="tool-btn" title="Send to back (Ctrl+[)" @click="move(selected.id, 'back')"><ArrowDownToLine class="h-4 w-4" /></button>
                </div>

                <label v-if="selected.type !== 'image'" class="prop">
                    Show
                    <select v-model="selected.show" class="sel">
                        <option v-for="o in SHOW_OPTIONS" :key="o.value" :value="o.value">{{ o.label }}</option>
                    </select>
                </label>

                <!-- Text -->
                <template v-if="selected.type === 'text'">
                    <div class="border-t border-zinc-100 pt-3" />
                    <label class="prop">
                        Content
                        <select :value="selected.field" class="sel" @change="changeField($event.target.value)">
                            <option v-for="o in fieldOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                        </select>
                    </label>
                    <textarea v-if="selected.field === 'static'" v-model="selected.text" rows="2" class="input py-1.5 text-sm" placeholder="Text" />
                    <div class="grid grid-cols-2 gap-1.5">
                        <label class="prop-sm">Size <input v-model.number="selected.fontSize" type="number" min="4" max="300" class="num" /></label>
                        <label class="prop-sm">
                            Weight
                            <select v-model.number="selected.fontWeight" class="sel">
                                <option v-for="w in weights" :key="w" :value="w">{{ w }}</option>
                            </select>
                        </label>
                        <label class="prop-sm">Line height <input v-model.number="selected.lineHeight" type="number" step="0.05" min="0.6" max="3" class="num" /></label>
                        <label class="prop-sm">Spacing <input v-model.number="selected.letterSpacing" type="number" step="0.01" min="-0.2" max="1" class="num" /></label>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <div class="seg">
                            <button v-for="a in [['left', AlignLeft], ['center', AlignCenter], ['right', AlignRight]]" :key="a[0]" type="button" :class="{ on: selected.align === a[0] }" :title="`Align ${a[0]}`" @click="selected.align = a[0]">
                                <component :is="a[1]" class="h-3.5 w-3.5" />
                            </button>
                        </div>
                        <div class="seg">
                            <button v-for="v in [['top', 'Top'], ['middle', 'Mid'], ['bottom', 'Bottom']]" :key="v[0]" type="button" :class="{ on: selected.valign === v[0] }" :title="`Text sits at the ${v[0]} of the box; long titles grow away from it`" @click="selected.valign = v[0]">
                                {{ v[1] }}
                            </button>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <button type="button" class="chip" :class="{ on: selected.uppercase }" @click="selected.uppercase = !selected.uppercase">AA</button>
                        <button type="button" class="chip italic" :class="{ on: selected.italic }" @click="selected.italic = !selected.italic">Italic</button>
                        <button type="button" class="chip" :class="{ on: selected.shadow }" @click="selected.shadow = !selected.shadow">Shadow</button>
                    </div>
                    <ColorField v-model="selected.color" label="Text color" />
                    <ColorField v-model="selected.highlight" label="Highlight behind the lines" allow-none />
                    <ColorField v-model="selected.bg" label="Box background" allow-none />
                    <div v-if="selected.bg" class="grid grid-cols-2 gap-1.5">
                        <label class="prop-sm">Padding <input v-model.number="selected.padding" type="number" min="0" class="num" /></label>
                        <label class="prop-sm">Corners <input v-model.number="selected.radius" type="number" min="0" class="num" /></label>
                    </div>
                </template>

                <!-- Post photo -->
                <template v-else-if="selected.type === 'image'">
                    <div class="border-t border-zinc-100 pt-3" />
                    <p class="text-[11px] text-zinc-500">The article's photo goes here. Posts can still be panned and zoomed in the Studio.</p>
                    <div class="grid grid-cols-2 gap-1.5">
                        <label class="prop-sm">Focus X % <input v-model.number="selected.posX" type="number" min="0" max="100" class="num" /></label>
                        <label class="prop-sm">Focus Y % <input v-model.number="selected.posY" type="number" min="0" max="100" class="num" /></label>
                        <label class="prop-sm">Corners <input v-model.number="selected.radius" type="number" min="0" class="num" /></label>
                        <label class="prop-sm">B&amp;W contrast <input v-model.number="selected.contrast" type="number" step="0.05" min="0.5" max="2" class="num" /></label>
                    </div>
                    <ColorField v-model="selected.fallback" label="Fill when the post has no photo" allow-none />
                </template>

                <!-- Shape -->
                <template v-else-if="selected.type === 'shape'">
                    <div class="border-t border-zinc-100 pt-3" />
                    <div class="seg">
                        <button type="button" :class="{ on: selected.shape !== 'ellipse' }" @click="selected.shape = 'rect'">Rectangle</button>
                        <button type="button" :class="{ on: selected.shape === 'ellipse' }" @click="selected.shape = 'ellipse'">Circle</button>
                    </div>
                    <div class="seg">
                        <button type="button" :class="{ on: selected.fill.type !== 'gradient' }" @click="setFillType('solid')">Color</button>
                        <button type="button" :class="{ on: selected.fill.type === 'gradient' }" @click="setFillType('gradient')">Gradient</button>
                    </div>
                    <ColorField v-if="selected.fill.type !== 'gradient'" v-model="selected.fill.color" label="Fill" />
                    <template v-else>
                        <ColorField v-model="selected.fill.from" label="From" />
                        <ColorField v-model="selected.fill.to" label="To" />
                        <div class="grid grid-cols-3 gap-1.5">
                            <label class="prop-sm">Angle <input v-model.number="selected.fill.angle" type="number" step="15" class="num" /></label>
                            <label class="prop-sm">From % <input v-model.number="selected.fill.fromStop" type="number" min="0" max="100" class="num" /></label>
                            <label class="prop-sm">To % <input v-model.number="selected.fill.toStop" type="number" min="0" max="100" class="num" /></label>
                        </div>
                        <p class="text-[11px] text-zinc-500">0° goes from the bottom up, 180° from the top down.</p>
                    </template>
                    <div class="grid grid-cols-2 gap-1.5">
                        <label v-if="selected.shape !== 'ellipse'" class="prop-sm">Corners <input v-model.number="selected.radius" type="number" min="0" class="num" /></label>
                        <label class="prop-sm">Border <input v-model.number="selected.borderWidth" type="number" min="0" class="num" /></label>
                    </div>
                    <ColorField v-if="selected.borderWidth > 0" v-model="selected.borderColor" label="Border color" />
                </template>

                <!-- Uploaded image -->
                <template v-else-if="selected.type === 'asset'">
                    <div class="border-t border-zinc-100 pt-3" />
                    <label class="btn-secondary w-full cursor-pointer" :class="{ 'pointer-events-none opacity-50': uploading }">
                        <ImagePlus class="h-4 w-4" /> {{ uploading ? 'Uploading…' : 'Upload PNG, JPG or WebP' }}
                        <input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="upload" />
                    </label>
                    <p v-if="assetError" class="text-xs text-red-600">{{ assetError }}</p>
                    <div v-if="assets?.length" class="grid max-h-48 grid-cols-4 gap-1.5 overflow-y-auto">
                        <button
                            v-for="a in assets"
                            :key="a.src"
                            type="button"
                            class="aspect-square overflow-hidden rounded-lg border bg-[repeating-conic-gradient(#e4e4e7_0_25%,#fff_0_50%)] bg-[length:10px_10px]"
                            :class="selected.src === a.src ? 'border-zinc-900 ring-2 ring-zinc-900' : 'border-zinc-200'"
                            @click="useAsset(a)"
                        >
                            <img :src="a.url" alt="" class="h-full w-full object-contain" />
                        </button>
                    </div>
                    <p v-else-if="!selected.src" class="text-[11px] text-zinc-500">Upload a logo, a sticker or a background picture. It appears on every post with this layout.</p>
                    <div class="seg">
                        <button type="button" :class="{ on: selected.fit !== 'cover' }" @click="selected.fit = 'contain'">Fit</button>
                        <button type="button" :class="{ on: selected.fit === 'cover' }" @click="selected.fit = 'cover'">Fill</button>
                    </div>
                    <div class="grid grid-cols-2 items-end gap-1.5">
                        <label class="prop-sm">Corners <input v-model.number="selected.radius" type="number" min="0" class="num" /></label>
                        <button type="button" class="chip" :class="{ on: selected.grayscale }" @click="selected.grayscale = !selected.grayscale">Black &amp; white</button>
                    </div>
                </template>

                <label class="flex items-center gap-2 border-t border-zinc-100 pt-3 text-xs text-zinc-600">
                    <input v-model="selected.locked" type="checkbox" class="rounded border-zinc-300" @change="nextTick(refreshTarget)" />
                    <SquareDashed class="h-3.5 w-3.5" /> Locked (can't be moved on the slide)
                </label>
            </div>
        </div>
    </div>
</template>

<style scoped>
.tool-btn {
    @apply inline-flex h-8 w-8 items-center justify-center rounded-lg border border-zinc-200 bg-white text-zinc-700 transition hover:border-zinc-900 hover:text-zinc-900 disabled:pointer-events-none disabled:opacity-40;
}
.tool-btn-on {
    @apply border-zinc-900 bg-zinc-900 text-white hover:text-white;
}
.prop {
    @apply flex items-center justify-between gap-3 text-[11px] font-semibold text-zinc-600;
}
.prop > .sel,
.prop > .num {
    @apply w-auto min-w-0 max-w-[60%];
}
.prop-sm {
    @apply flex flex-col gap-0.5 text-[10px] font-semibold uppercase tracking-wide text-zinc-500;
}
.num,
.sel {
    @apply w-full rounded-lg border border-zinc-300 bg-white px-2 py-1 text-xs font-normal normal-case tracking-normal text-zinc-900 focus:border-zinc-900 focus:ring-0;
}
.seg {
    @apply inline-flex overflow-hidden rounded-lg border border-zinc-300 bg-white;
}
.seg > button {
    @apply px-2.5 py-1 text-[11px] font-semibold text-zinc-600 transition hover:bg-zinc-50;
}
.seg > button + button {
    @apply border-l border-zinc-300;
}
.seg > button.on {
    @apply bg-zinc-900 text-white;
}
.chip {
    @apply rounded-lg border border-zinc-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-zinc-700 transition hover:border-zinc-900;
}
.chip.on {
    @apply border-zinc-900 bg-zinc-900 text-white;
}
kbd {
    @apply rounded border border-zinc-300 bg-zinc-50 px-1 font-mono text-[10px];
}
</style>
