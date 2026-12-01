<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Pagination from '@/Components/Pagination.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, reactive, ref } from 'vue';

const props = defineProps({ posts: Object, status: String, counts: Object, layouts: Array });

const tabs = [
    { key: 'pending', label: 'Needs approval' },
    { key: 'queued', label: 'Queued' },
    { key: 'published', label: 'Published' },
    { key: 'failed', label: 'Failed' },
    { key: 'all', label: 'All' },
];

const drafts = reactive({});
const editing = ref(null);
const busy = ref(null);

function edit(post) {
    drafts[post.id] = {
        caption: post.caption,
        slide_title: post.slide_title ?? post.feed_item?.title ?? '',
        slide_body: post.slide_body ?? '',
    };
    editing.value = post.id;
}

const usesBody = (post) => props.layouts.find((l) => l.id === post.layout_id)?.uses_body ?? false;

function save(post) {
    const draft = drafts[post.id];
    busy.value = post.id;
    router.patch(route('posts.update', post.id), {
        caption: draft.caption,
        // Unchanged image text stays "automatic" (null), so later redraws keep following the item.
        slide_title: draft.slide_title === (post.slide_title ?? post.feed_item?.title ?? '') ? post.slide_title : draft.slide_title,
        slide_body: usesBody(post) ? (draft.slide_body === (post.slide_body ?? '') ? post.slide_body : draft.slide_body) : post.slide_body,
    }, {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
        onFinish: () => (busy.value = null),
    });
}

function act(name, post, data = {}) {
    busy.value = post.id;
    router.post(route(name, post.id), data, { preserveScroll: true, onFinish: () => (busy.value = null) });
}

function destroy(post) {
    const msg = post.status === 'published' ? 'Remove this post from the app? It stays on Instagram.' : 'Delete this post?';
    if (confirm(msg)) {
        router.delete(route('posts.destroy', post.id), { preserveScroll: true });
    }
}

const editable = (post) => ['pending', 'failed'].includes(post.status);

// Refresh while something is publishing, so statuses update by themselves.
let poll;
onMounted(() => {
    poll = setInterval(() => {
        if (props.posts.data.some((p) => ['queued', 'publishing'].includes(p.status)) && editing.value === null) {
            router.reload({ only: ['posts', 'counts'] });
        }
    }, 5000);
});
onBeforeUnmount(() => clearInterval(poll));
</script>

<template>
    <Head title="Posts" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader title="Post Queue" subtitle="Approve, edit and publish posts made from your feeds." />
        </template>

        <div>
            <div>
                <nav class="mb-6 flex flex-wrap items-center gap-2" aria-label="Post status">
                    <Link
                        v-for="tab in tabs"
                        :key="tab.key"
                        :href="route('posts.index', { status: tab.key })"
                        :class="status === tab.key ? 'pill-active' : 'pill'"
                        preserve-state
                    >
                        {{ tab.label }}
                        <span class="rounded px-1 tabular-nums" :class="status === tab.key ? 'bg-white/20' : 'bg-zinc-100 text-zinc-500'">{{ counts[tab.key] }}</span>
                    </Link>
                </nav>

                <p v-if="!posts.data.length" class="card p-10 text-center text-sm text-zinc-500">No posts with this status.</p>

                <div v-else class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
                    <article v-for="post in posts.data" :key="post.id" class="card flex flex-col overflow-hidden">
                        <a v-if="post.image_url" :href="post.image_url" target="_blank" rel="noopener">
                            <img :src="post.image_url" alt="Post image" loading="lazy" class="aspect-[4/5] w-full bg-zinc-100 object-cover" />
                        </a>
                        <div v-else class="flex aspect-[4/5] items-center justify-center bg-zinc-100 text-sm text-zinc-500">No image</div>

                        <div class="flex flex-1 flex-col gap-3 p-4">
                            <div class="flex items-center justify-between gap-2">
                                <span class="truncate text-xs text-zinc-500">
                                    {{ post.feed_item?.feed?.name }} → {{ post.instagram_account?.name }}
                                </span>
                                <StatusBadge :status="post.status" />
                            </div>

                            <a :href="post.feed_item?.url" target="_blank" rel="noopener" class="text-sm font-medium text-zinc-900 hover:underline">
                                {{ post.feed_item?.title }}
                            </a>

                            <p v-if="post.error" class="rounded bg-red-50 p-2 text-xs text-red-700">{{ post.error }}</p>

                            <div v-if="editing === post.id" class="space-y-3">
                                <label class="block">
                                    <span class="text-xs font-medium text-zinc-500">Text on image</span>
                                    <textarea v-model="drafts[post.id].slide_title" rows="2" class="input mt-1 text-sm" maxlength="500" />
                                </label>
                                <label v-if="usesBody(post)" class="block">
                                    <span class="text-xs font-medium text-zinc-500">Second text on image (empty: summary)</span>
                                    <textarea v-model="drafts[post.id].slide_body" rows="3" class="input mt-1 text-sm" maxlength="2000" />
                                </label>
                                <label class="block">
                                    <span class="text-xs font-medium text-zinc-500">Caption</span>
                                    <textarea v-model="drafts[post.id].caption" rows="8" class="input mt-1 text-sm" maxlength="2200" />
                                    <span class="mt-1 block text-right text-xs tabular-nums text-zinc-400">{{ drafts[post.id].caption.length }} / 2200</span>
                                </label>
                                <div class="flex gap-2">
                                    <button type="button" class="btn-primary" :disabled="busy === post.id" @click="save(post)">
                                        {{ busy === post.id ? 'Saving…' : 'Save' }}
                                    </button>
                                    <button type="button" class="btn-secondary" @click="editing = null">Cancel</button>
                                </div>
                            </div>
                            <p v-else class="line-clamp-6 whitespace-pre-line text-sm text-zinc-700">{{ post.caption }}</p>

                            <div class="mt-auto flex flex-wrap items-center gap-2 border-t border-zinc-100 pt-3">
                                <template v-if="editable(post) && editing !== post.id">
                                    <button type="button" class="btn-primary" :disabled="busy === post.id" @click="act('posts.publish', post)">
                                        {{ post.status === 'failed' ? 'Retry' : 'Publish' }}
                                    </button>
                                    <button type="button" class="btn-secondary" @click="edit(post)">Edit text</button>
                                    <select
                                        class="input w-auto py-1.5 text-xs"
                                        aria-label="Redraw with layout"
                                        :disabled="busy === post.id"
                                        @change="act('posts.regenerate', post, { layout_id: $event.target.value }); $event.target.value = ''"
                                    >
                                        <option value="">Redraw…</option>
                                        <option v-for="layout in layouts" :key="layout.id" :value="layout.id">{{ layout.name }}</option>
                                    </select>
                                </template>
                                <a v-if="post.permalink" :href="post.permalink" target="_blank" rel="noopener" class="btn-secondary">View on Instagram</a>
                                <button
                                    v-if="!['queued', 'publishing'].includes(post.status) && editing !== post.id"
                                    type="button"
                                    class="ms-auto text-sm text-red-600 hover:underline"
                                    @click="destroy(post)"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>
                    </article>
                </div>

                <Pagination :links="posts.links" />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
