<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import ScaledSlide from '@/Components/studio/ScaledSlide.vue';
import { renderSlideHtml } from '@/lib/slide-engine';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({ layouts: Array, sampleTitle: String, sampleBody: String, sampleBrand: String });

// Drawn live in the browser with sample content — no waiting for thumbnails.
const SAMPLE_PHOTO = 'https://images.unsplash.com/photo-1574629810360-7efbbe195018?w=1080&q=80';
const html = (layout) =>
    renderSlideHtml(layout.template, { title: props.sampleTitle, body: props.sampleBody, brand: props.sampleBrand, image: SAMPLE_PHOTO, grayscale: layout.grayscale });

const importing = ref(false);
function importChess() {
    importing.value = true;
    router.post(route('layouts.import-chess'), {}, { onFinish: () => (importing.value = false) });
}

function importSport() {
    importing.value = true;
    router.post(route('layouts.import-sport'), {}, { onFinish: () => (importing.value = false) });
}
</script>

<template>
    <Head title="Layouts" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader title="Layouts" subtitle="Slide designs for posts. Make them in the visual editor or write HTML (the cmsfly-postable format). Drawn at 468×585 and saved as 1080×1350.">
                <button type="button" class="btn-secondary" :disabled="importing" @click="importSport">
                    {{ importing ? 'Importing…' : 'Import sport layouts' }}
                </button>
                <button type="button" class="btn-secondary" :disabled="importing" @click="importChess">
                    Import chess layouts
                </button>
                <Link :href="route('layouts.create')" class="btn-primary">New layout</Link>
            </PageHeader>
        </template>

        <div>
            <div>
                <div v-if="!layouts.length" class="card p-10 text-center">
                    <p class="text-zinc-600">No layouts yet.</p>
                    <button type="button" class="mt-3 text-brand-600 hover:underline" @click="importSport">Import the 14 sport layouts</button>
                </div>

                <div v-else class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-4">
                    <Link
                        v-for="layout in layouts"
                        :key="layout.id"
                        :href="route('layouts.edit', layout.id)"
                        class="card group overflow-hidden transition hover:shadow"
                        :class="{ 'opacity-60': !layout.active }"
                    >
                        <ScaledSlide class="pointer-events-none bg-zinc-200" :aria-label="`${layout.name} preview`">
                            <div class="h-full w-full" v-html="html(layout)" />
                        </ScaledSlide>
                        <div class="p-3">
                            <div class="flex items-center justify-between gap-2">
                                <span class="truncate font-medium text-zinc-900">{{ layout.name }}</span>
                                <span class="flex shrink-0 items-center gap-1">
                                    <span v-if="layout.is_visual" class="rounded bg-violet-50 px-1.5 py-0.5 text-[10px] font-bold text-violet-700" title="Made in the visual editor">Visual</span>
                                    <span v-if="!layout.active" class="text-xs text-zinc-500">Off</span>
                                </span>
                            </div>
                            <p class="mt-1 line-clamp-2 text-xs text-zinc-500">{{ layout.description }}</p>
                            <div class="mt-1 text-xs text-zinc-400">Used by {{ layout.rules_count }} rule{{ layout.rules_count === 1 ? '' : 's' }}</div>
                        </div>
                    </Link>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
