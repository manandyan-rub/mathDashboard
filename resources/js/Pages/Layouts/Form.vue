<script setup>
import { confirmDialog } from '@/lib/confirm';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Field from '@/Components/Field.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Toggle from '@/Components/Toggle.vue';
import { postForBlob } from '@/lib/http';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { onBeforeUnmount, reactive, ref, watch } from 'vue';

const props = defineProps({ layout: Object, isNew: Boolean, sampleTitle: String, sampleBody: String });

const form = useForm({
    name: props.layout?.name ?? '',
    slug: props.layout?.slug ?? '',
    description: props.layout?.description ?? '',
    template: props.layout?.template ?? '',
    grayscale: props.layout?.grayscale ?? true,
    active: props.layout?.active ?? true,
});

const sample = reactive({ title: '', body: '', image_url: '', brand: '' });

const preview = reactive({ src: null, loading: false, error: null });
let timer;
let controller;

async function renderPreview() {
    if (!form.template.trim()) {
        preview.src = null;
        return;
    }
    controller?.abort();
    controller = new AbortController();
    preview.loading = true;
    try {
        const blob = await postForBlob(
            route('layouts.preview'),
            {
                template: form.template,
                grayscale: form.grayscale,
                title: sample.title || null,
                body: sample.body || null,
                image_url: sample.image_url || null,
                brand: sample.brand || null,
            },
            controller.signal,
        );
        if (preview.src) URL.revokeObjectURL(preview.src);
        preview.src = URL.createObjectURL(blob);
        preview.error = null;
    } catch (e) {
        if (e.name !== 'AbortError') preview.error = e.message;
    } finally {
        preview.loading = false;
    }
}

watch(
    () => [form.template, form.grayscale, sample.title, sample.body, sample.image_url, sample.brand],
    () => {
        clearTimeout(timer);
        timer = setTimeout(renderPreview, 600);
    },
    { immediate: true },
);
onBeforeUnmount(() => preview.src && URL.revokeObjectURL(preview.src));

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

                <aside class="space-y-4 lg:col-span-2">
                    <div class="lg:sticky lg:top-6">
                        <div class="relative overflow-hidden rounded-lg bg-zinc-200 shadow-sm">
                            <img v-if="preview.src" :src="preview.src" alt="Layout preview" class="aspect-[4/5] w-full object-cover" />
                            <div v-else class="flex aspect-[4/5] items-center justify-center p-6 text-center text-sm text-zinc-500">
                                {{ preview.error || 'The preview appears here.' }}
                            </div>
                            <div v-if="preview.loading" class="absolute right-2 top-2 rounded bg-black/60 px-2 py-1 text-xs text-white">Drawing…</div>
                        </div>
                        <p v-if="preview.error && preview.src" class="mt-2 text-sm text-red-600">{{ preview.error }}</p>

                        <fieldset class="mt-4 space-y-2">
                            <legend class="text-xs font-medium text-zinc-500">Try it with your own content</legend>
                            <input v-model.lazy="sample.title" type="text" class="input" :placeholder="sampleTitle" aria-label="Sample title" />
                            <textarea v-model.lazy="sample.body" rows="2" class="input" :placeholder="sampleBody" aria-label="Sample body" />
                            <div class="grid grid-cols-3 gap-2">
                                <input v-model.lazy="sample.image_url" type="url" class="input col-span-2" placeholder="Photo URL" aria-label="Sample photo URL" />
                                <input v-model.lazy="sample.brand" type="text" class="input" placeholder="Sport.am" aria-label="Sample brand" />
                            </div>
                        </fieldset>
                    </div>
                </aside>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
