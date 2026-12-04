<script setup>
import { confirmDialog } from '@/lib/confirm';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Field from '@/Components/Field.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Toggle from '@/Components/Toggle.vue';
import LayoutDesigner from '@/Components/layout-editor/LayoutDesigner.vue';
import SampleControls from '@/Components/layout-editor/SampleControls.vue';
import ScaledSlide from '@/Components/studio/ScaledSlide.vue';
import { PRESETS, compileDesign, newDesign } from '@/lib/layout-design';
import { defaultOptions, fieldText, renderSlideHtml, usesBody, usesImage } from '@/lib/slide-engine';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Code2, MousePointer2 } from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';

const props = defineProps({ layout: Object, isNew: Boolean, sampleTitle: String, sampleBody: String, sampleBrand: String });

const form = useForm({
    name: props.layout?.name ?? '',
    slug: props.layout?.slug ?? '',
    description: props.layout?.description ?? '',
    template: props.layout?.template ?? '',
    design: props.layout?.design ?? null,
    grayscale: props.layout?.grayscale ?? true,
    active: props.layout?.active ?? true,
});

// Sample content for the live preview. Click the texts on the preview to change them.
const SAMPLE_PHOTO = 'https://images.unsplash.com/photo-1574629810360-7efbbe195018?w=1080&q=80';
const fresh = () => ({ title: props.sampleTitle, body: props.sampleBody, brand: props.sampleBrand, image_url: SAMPLE_PHOTO, options: defaultOptions() });
const sample = reactive(fresh());

// Drawn in the browser by the same engine the server uses, so it updates as you type.
const previewHtml = computed(() =>
    renderSlideHtml(form.template, {
        title: sample.title,
        body: sample.body,
        brand: sample.brand,
        image: sample.image_url,
        grayscale: form.grayscale,
        options: sample.options,
        editable: true,
    }),
);
const hasBody = computed(() => usesBody(form.template));
const hasImage = computed(() => usesImage(form.template));

function onFocusOut(event) {
    const el = event.target.closest?.('[data-field]');
    if (!el) return;
    sample[el.dataset.field] = fieldText(el);
}
function onKeyDown(event) {
    const el = event.target.closest?.('[data-field]');
    if (el && (event.key === 'Escape' || (event.key === 'Enter' && el.dataset.field === 'brand'))) {
        event.preventDefault();
        el.blur();
    }
}
function resetSample() {
    Object.assign(sample, fresh());
}

// Visual editor or HTML. New layouts start visual; HTML-only layouts open in code.
const mode = ref(form.design || props.isNew ? 'visual' : 'code');
const choosingPreset = ref(props.isNew && !form.design);

// The template is generated from the design while there is one.
watch(
    () => form.design && compileDesign(form.design),
    (template) => {
        if (template) form.template = template;
    },
    { immediate: true },
);

async function startDesign(key) {
    if (form.design) {
        const ok = await confirmDialog({
            title: 'Start over?',
            message: 'Your current design is replaced. Leave without saving to keep the saved version.',
            confirmLabel: 'Start over',
        });
        if (!ok) return;
    } else if (form.template.trim()) {
        const ok = await confirmDialog({
            title: 'Replace the HTML with a visual design?',
            message: 'The current HTML template is replaced by the new design when you save. Leave without saving to keep it.',
            confirmLabel: 'Start visual design',
            danger: false,
        });
        if (!ok) return;
    }
    form.design = newDesign(key);
    choosingPreset.value = false;
    mode.value = 'visual';
}

async function editHtml() {
    if (!form.design) return;
    const ok = await confirmDialog({
        title: 'Edit the HTML by hand?',
        message: 'This layout then becomes HTML-only: the visual editor can no longer open it. Duplicate the layout first if you want to keep the visual version.',
        confirmLabel: 'Edit HTML',
        danger: false,
    });
    if (ok) {
        form.design = null;
        requestAnimationFrame(() => textarea.value?.focus());
    }
}

const presetHtml = (preset) =>
    renderSlideHtml(compileDesign(preset.make()), { title: props.sampleTitle, body: props.sampleBody, brand: props.sampleBrand, image: SAMPLE_PHOTO, grayscale: false, number: 1 });

function submit() {
    if (props.isNew) {
        form.post(route('layouts.store'));
    } else {
        form.put(route('layouts.update', props.layout.id), { preserveScroll: true });
    }
}

async function destroy() {
    const ok = await confirmDialog({ title: `Delete ${props.layout.name}?`, message: 'Posts already drawn with it keep their image.', confirmLabel: 'Delete layout' });
    if (ok) router.delete(route('layouts.destroy', props.layout.id));
}

const textarea = ref(null);
const snippets = [':title', ':body', ':brand', 'src=":image"', '{{image}}…{{/image}}', '{{no-image}}…{{/no-image}}', '{{body}}…{{/body}}', '{{overlay}}…{{/overlay}}', '{{no-overlay}}…{{/no-overlay}}'];
function insert(snippet) {
    if (form.design) return;
    const el = textarea.value;
    const start = el?.selectionStart ?? form.template.length;
    const end = el?.selectionEnd ?? start;
    const text = snippet.includes('…') ? snippet.replace('…', form.template.slice(start, end)) : snippet;
    form.template = form.template.slice(0, start) + text + form.template.slice(end);
    requestAnimationFrame(() => el?.focus());
}
</script>

<template>
    <Head :title="isNew ? 'New layout' : layout.name" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader :title="isNew ? 'New layout' : layout.name">
                <Link v-if="!isNew" :href="route('layouts.create', { copy: layout.id })" class="btn-secondary">Duplicate</Link>
            </PageHeader>
        </template>

        <div class="space-y-6">
            <!-- Settings -->
            <form class="card space-y-4 p-5" @submit.prevent="submit">
                <div class="grid gap-4 md:grid-cols-[1fr_1fr_2fr]">
                    <Field label="Name" id="name" :error="form.errors.name">
                        <input id="name" v-model="form.name" type="text" class="input" required />
                    </Field>
                    <Field label="Slug" id="slug" :error="form.errors.slug" hint="Made from the name if empty.">
                        <input id="slug" v-model="form.slug" type="text" class="input font-mono" />
                    </Field>
                    <Field label="When to use it" id="description" :error="form.errors.description" hint="The AI reads this to pick a layout for each slide.">
                        <textarea id="description" v-model="form.description" rows="2" class="input" />
                    </Field>
                </div>

                <div class="flex flex-wrap items-center gap-x-8 gap-y-3 border-t border-zinc-100 pt-4">
                    <div class="inline-flex overflow-hidden rounded-xl border border-zinc-300 bg-white text-xs font-semibold">
                        <button type="button" class="inline-flex items-center gap-1.5 px-3 py-2 transition" :class="mode === 'visual' ? 'bg-zinc-900 text-white' : 'text-zinc-600 hover:bg-zinc-50'" @click="mode = 'visual'">
                            <MousePointer2 class="h-3.5 w-3.5" /> Visual editor
                        </button>
                        <button type="button" class="inline-flex items-center gap-1.5 border-l border-zinc-300 px-3 py-2 transition" :class="mode === 'code' ? 'bg-zinc-900 text-white' : 'text-zinc-600 hover:bg-zinc-50'" @click="mode = 'code'">
                            <Code2 class="h-3.5 w-3.5" /> HTML
                        </button>
                    </div>
                    <div class="min-w-[220px] flex-1"><Toggle v-model="form.grayscale" label="Black-and-white photo" hint="Default for posts; each post can switch it." /></div>
                    <div class="min-w-[220px] flex-1"><Toggle v-model="form.active" label="Active" hint="Inactive layouts can't be picked for rules or posts." /></div>
                    <div class="flex items-center gap-3">
                        <button v-if="!isNew" type="button" class="btn-danger" @click="destroy">Delete</button>
                        <button type="submit" class="btn-primary" :disabled="form.processing || !form.template.trim()">{{ isNew ? 'Create layout' : 'Save' }}</button>
                    </div>
                </div>
                <p v-if="form.errors.template || form.errors.design" class="text-xs text-red-600">{{ form.errors.template || form.errors.design }}</p>
            </form>

            <!-- Visual: pick a starting point -->
            <div v-if="mode === 'visual' && (choosingPreset || !form.design)" class="card p-5">
                <div class="mb-4 flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <p class="text-sm font-bold text-zinc-900">{{ form.design ? 'Start over from' : 'Start from' }}</p>
                        <p class="text-xs text-zinc-500">
                            <template v-if="!isNew && !form.design">This layout was written in HTML, so the visual editor can't open it. Pick a starting point to redesign it visually, or keep using the HTML tab.</template>
                            <template v-else>Pick a starting point. Everything can be changed afterwards.</template>
                        </p>
                    </div>
                    <button v-if="form.design" type="button" class="btn-secondary" @click="choosingPreset = false">Back to my design</button>
                </div>
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
                    <button v-for="preset in PRESETS" :key="preset.key" type="button" class="group flex flex-col text-left" @click="startDesign(preset.key)">
                        <ScaledSlide class="pointer-events-none rounded-xl bg-zinc-200 ring-1 ring-black/5 transition group-hover:ring-2 group-hover:ring-zinc-900">
                            <div class="h-full w-full" v-html="presetHtml(preset)" />
                        </ScaledSlide>
                        <p class="mt-2 text-xs font-semibold text-zinc-900">{{ preset.name }}</p>
                        <p class="text-[11px] leading-snug text-zinc-500">{{ preset.description }}</p>
                    </button>
                </div>
            </div>

            <!-- Visual editor -->
            <template v-if="mode === 'visual' && form.design && !choosingPreset">
                <LayoutDesigner v-model:design="form.design" :sample="sample" :grayscale="form.grayscale">
                    <template #below-canvas>
                        <div class="mx-auto max-w-[468px] space-y-2">
                            <SampleControls :sample="sample" :sample-photo="SAMPLE_PHOTO" :grayscale="form.grayscale" editable-texts @reset="resetSample" />
                            <button type="button" class="w-full text-center text-[11px] font-semibold text-zinc-400 hover:text-zinc-900" @click="choosingPreset = true">Start over from a template…</button>
                        </div>
                    </template>
                </LayoutDesigner>
            </template>

            <!-- HTML -->
            <div v-if="mode === 'code'" class="grid gap-6 lg:grid-cols-5">
                <div class="card space-y-3 p-6 lg:col-span-3">
                    <Field label="HTML template" id="template" :error="form.errors.template" hint="Designed for a 468×585 box. Inline styles only; fonts: 'Google Sans' (Latin + Armenian).">
                        <div v-if="form.design" class="mb-2 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-violet-50 px-3 py-2 text-xs text-violet-800">
                            <span>Made in the visual editor — this HTML is generated from the design.</span>
                            <button type="button" class="font-semibold underline hover:no-underline" @click="editHtml">Edit the HTML by hand</button>
                        </div>
                        <div v-else class="mb-2 flex flex-wrap gap-1">
                            <button
                                v-for="s in snippets"
                                :key="s"
                                type="button"
                                class="rounded border border-zinc-300 bg-zinc-50 px-2 py-0.5 font-mono text-xs text-zinc-700 hover:bg-zinc-100"
                                @click="insert(s)"
                            >
                                {{ s }}
                            </button>
                        </div>
                        <textarea
                            id="template"
                            ref="textarea"
                            v-model="form.template"
                            rows="24"
                            spellcheck="false"
                            class="input font-mono text-xs leading-relaxed"
                            :readonly="Boolean(form.design)"
                            required
                        />
                    </Field>
                </div>

                <aside class="space-y-3 lg:col-span-2">
                    <div class="space-y-3 lg:sticky lg:top-6">
                        <div class="overflow-hidden rounded-2xl bg-zinc-200 shadow-lg ring-1 ring-black/5">
                            <ScaledSlide :max-scale="1">
                                <div
                                    v-if="form.template.trim()"
                                    class="h-full w-full [&_[data-field]:focus]:ring-2 [&_[data-field]:focus]:ring-brand-400 [&_[data-field]:hover]:ring-1 [&_[data-field]:hover]:ring-white/60"
                                    @focusout="onFocusOut"
                                    @keydown="onKeyDown"
                                    v-html="previewHtml"
                                />
                                <div v-else class="flex h-full items-center justify-center p-8 text-center text-sm text-zinc-500">Write the HTML template to see it here.</div>
                            </ScaledSlide>
                        </div>
                        <p class="text-center text-[11px] text-zinc-500">Click the title, text or brand on the preview to try your own words.</p>
                        <SampleControls :sample="sample" :sample-photo="SAMPLE_PHOTO" :grayscale="form.grayscale" :has-image="hasImage" :has-body="hasBody" @reset="resetSample" />
                    </div>
                </aside>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
