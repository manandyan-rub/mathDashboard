<script setup>
import { confirmDialog } from '@/lib/confirm';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Field from '@/Components/Field.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Toggle from '@/Components/Toggle.vue';
import ScaledSlide from '@/Components/studio/ScaledSlide.vue';
import { defaultOptions, fieldText, renderSlideHtml, usesBody, usesImage } from '@/lib/slide-engine';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlignLeft, Contrast, Image as ImageIcon, ImageOff, RotateCcw, Type } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';

const props = defineProps({ layout: Object, isNew: Boolean, sampleTitle: String, sampleBody: String, sampleBrand: String });

const form = useForm({
    name: props.layout?.name ?? '',
    slug: props.layout?.slug ?? '',
    description: props.layout?.description ?? '',
    template: props.layout?.template ?? '',
    grayscale: props.layout?.grayscale ?? true,
    active: props.layout?.active ?? true,
});

// Sample content for the live preview. Click the texts on the preview to change them.
const SAMPLE_PHOTO = 'https://images.unsplash.com/photo-1574629810360-7efbbe195018?w=1080&q=80';
const fresh = () => ({ title: props.sampleTitle, body: props.sampleBody, brand: props.sampleBrand, image_url: SAMPLE_PHOTO, options: defaultOptions() });
const sample = reactive(fresh());
const photoInput = ref('');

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
const bw = computed(() => sample.options.overlay ?? form.grayscale);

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
function usePhoto() {
    if (/^https?:\/\//i.test(photoInput.value.trim())) sample.image_url = photoInput.value.trim();
    photoInput.value = '';
}
function resetSample() {
    Object.assign(sample, fresh());
}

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

        <div>
            <div class="grid gap-6 lg:grid-cols-5">
                <form class="card space-y-5 p-6 lg:col-span-3" @submit.prevent="submit">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <Field label="Name" id="name" :error="form.errors.name">
                            <input id="name" v-model="form.name" type="text" class="input" required />
                        </Field>
                        <Field label="Slug" id="slug" :error="form.errors.slug" hint="Made from the name if empty.">
                            <input id="slug" v-model="form.slug" type="text" class="input font-mono" />
                        </Field>
                    </div>

                    <Field label="When to use it" id="description" :error="form.errors.description">
                        <textarea id="description" v-model="form.description" rows="2" class="input" />
                    </Field>

                    <Field label="HTML template" id="template" :error="form.errors.template" hint="Designed for a 468×585 box. Inline styles only; fonts: 'Google Sans' (Latin + Armenian).">
                        <div class="mb-2 flex flex-wrap gap-1">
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
                            rows="22"
                            spellcheck="false"
                            class="input font-mono text-xs leading-relaxed"
                            required
                        />
                    </Field>

                    <div class="space-y-3 rounded-xl border border-zinc-200/80 bg-zinc-50 p-4">
                        <Toggle v-model="form.grayscale" label="Black-and-white photo" hint="Uses the {{overlay}} version of the photo when the template has one." />
                        <Toggle v-model="form.active" label="Active" hint="Inactive layouts can't be picked for rules or posts." />
                    </div>

                    <div class="flex flex-wrap items-center gap-3 border-t border-zinc-100 pt-5">
                        <button type="submit" class="btn-primary" :disabled="form.processing">{{ isNew ? 'Create layout' : 'Save' }}</button>
                        <button v-if="!isNew" type="button" class="btn-danger ms-auto" @click="destroy">Delete</button>
                    </div>
                </form>

                <aside class="space-y-3 lg:col-span-2">
                    <div class="space-y-3 lg:sticky lg:top-6">
                        <div class="flex items-center justify-between">
                            <p class="eyebrow">Live preview</p>
                            <button type="button" class="inline-flex items-center gap-1 text-xs font-semibold text-zinc-500 hover:text-zinc-900" @click="resetSample">
                                <RotateCcw class="h-3.5 w-3.5" /> Reset sample
                            </button>
                        </div>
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

                        <div class="grid grid-cols-4 gap-2">
                            <button
                                type="button"
                                class="flex flex-col items-center gap-1 rounded-xl border px-2 py-2 text-[11px] font-semibold transition disabled:opacity-40"
                                :class="sample.image_url ? 'border-zinc-900 bg-zinc-900 text-white' : 'border-zinc-200 bg-white text-zinc-700'"
                                :disabled="!hasImage"
                                @click="sample.image_url = sample.image_url ? null : SAMPLE_PHOTO"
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
                        <form class="flex gap-2" @submit.prevent="usePhoto">
                            <input v-model="photoInput" type="url" class="input py-2 text-xs" placeholder="Try another photo address (https://…)" aria-label="Sample photo address" />
                            <button type="submit" class="btn-secondary py-2" :disabled="!photoInput">Use</button>
                        </form>
                    </div>
                </aside>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
