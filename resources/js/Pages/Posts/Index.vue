<script setup>
import { platform as platformMeta, platformLabel } from '@/lib/platforms';
import { confirmDialog } from '@/lib/confirm';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import LayoutPicker from '@/Components/LayoutPicker.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Pagination from '@/Components/Pagination.vue';
import PlatformIcon from '@/Components/PlatformIcon.vue';
import PostEditor from '@/Components/PostEditor.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import TikTokPublishDialog from '@/Components/TikTokPublishDialog.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Clapperboard, Download, ExternalLink, Layers, LayoutTemplate, Pencil, Send, Sparkles, Trash2 } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';

const props = defineProps({ posts: Object, status: String, counts: Object, layouts: Array, aiAvailable: Boolean });

const tabs = [
    { key: 'pending', label: 'Needs approval' },
    { key: 'queued', label: 'Queued' },
    { key: 'published', label: 'Published' },
    { key: 'failed', label: 'Failed' },
    { key: 'all', label: 'All' },
];

const layoutById = computed(() => Object.fromEntries(props.layouts.map((l) => [l.id, l])));

// Current slide shown on each card.
const current = reactive({});
const slideIndex = (post) => Math.min(current[post.id] ?? 0, Math.max(0, (post.image_urls?.length ?? 1) - 1));
function step(post, delta) {
    const count = post.image_urls?.length ?? 1;
    current[post.id] = (slideIndex(post) + delta + count) % count;
}
function slideLayout(post) {
    const slide = post.slides?.[slideIndex(post)];
    return layoutById.value[slide?.layout_id ?? post.layout_id]?.name ?? post.layout?.name ?? null;
}

const busy = ref(null);
const busyLabel = ref('');
function act(name, post, data = {}, label = 'Working…') {
    busy.value = post.id;
    busyLabel.value = label;
    router.post(route(name, post.id), data, { preserveScroll: true, onFinish: () => (busy.value = null) });
}

// Layout picker: redraw every slide with one layout.
const pickerPost = ref(null);
function redrawWith(layout) {
    const post = pickerPost.value;
    pickerPost.value = null;
    current[post.id] = 0;
    act('posts.regenerate', post, { layout_id: layout.id }, 'Drawing…');
}

function askAi(post) {
    current[post.id] = 0;
    act('posts.ai', post, {}, 'AI is designing…');
}

const editing = ref(null);

// TikTok posts go through the TikTok publish dialog (privacy, interactions, disclosure).
const tiktokPost = ref(null);
function publish(post) {
    if (post.instagram_account?.platform === 'tiktok') tiktokPost.value = post;
    else act('posts.publish', post, {}, 'Queuing…');
}

async function destroy(post) {
    const published = post.status === 'published';
    const network = platformLabel(post.instagram_account?.platform);
    const canDelete = platformMeta(post.instagram_account?.platform).delete;
    const ok = await confirmDialog({
        title: published ? 'Delete this published post?' : 'Delete this post?',
        message: published
            ? canDelete
                ? `It is removed from this app. Tick the box to remove it from ${network} as well.`
                : `It is removed from this app only: ${network} does not let apps delete posts, so delete it in the ${network} app.`
            : 'The post and its images are removed from this app.',
        confirmLabel: 'Delete post',
        option: published && post.ig_media_id && canDelete ? { label: `Also delete it from ${network}`, hint: `From ${post.instagram_account?.name ?? 'the account'}. This can't be undone.` } : null,
    });
    if (!ok) return;
    busy.value = post.id;
    busyLabel.value = 'Deleting…';
    router.delete(route('posts.destroy', post.id), {
        data: { from_instagram: ok.option },
        preserveScroll: true,
        onFinish: () => (busy.value = null),
    });
}

const editable = (post) => ['pending', 'failed'].includes(post.status);

function duration(seconds) {
    const s = Math.round(seconds);
    return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}

// Refresh while something is publishing, so statuses update by themselves.
let poll;
onMounted(() => {
    poll = setInterval(() => {
        if (props.posts.data.some((p) => ['preparing', 'queued', 'publishing'].includes(p.status)) && !editing.value && busy.value === null) {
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
            <nav class="mb-6 flex flex-wrap items-center gap-2" aria-label="Post status">
                <Link v-for="tab in tabs" :key="tab.key" :href="route('posts.index', { status: tab.key })" :class="status === tab.key ? 'pill-active' : 'pill'" preserve-state>
                    {{ tab.label }}
                    <span class="rounded px-1 tabular-nums" :class="status === tab.key ? 'bg-white/20' : 'bg-zinc-100 text-zinc-500'">{{ counts[tab.key] }}</span>
                </Link>
            </nav>

            <p v-if="!posts.data.length" class="card p-10 text-center text-sm text-zinc-500">No posts with this status.</p>

            <div v-else class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
                <article v-for="post in posts.data" :key="post.id" class="card flex flex-col overflow-hidden">
                    <!-- Slide viewer: the image exactly as it is posted -->
                    <div class="group relative aspect-[4/5] bg-zinc-100">
                        <template v-if="post.media_type === 'video'">
                            <video
                                v-if="post.video_url"
                                :src="post.video_url"
                                :poster="post.image_url"
                                controls
                                playsinline
                                preload="none"
                                class="h-full w-full bg-black object-contain"
                            />
                            <img v-else-if="post.image_url" :src="post.image_url" alt="Video cover" class="h-full w-full object-cover" />
                            <div v-else class="flex h-full flex-col items-center justify-center gap-2 bg-zinc-900 px-6 text-center text-xs text-zinc-300">
                                <Clapperboard class="h-6 w-6 text-zinc-500" />
                                <template v-if="post.status === 'preparing'">Downloading and converting the video…</template>
                                <template v-else-if="post.status === 'published'">Video file removed after publishing.</template>
                                <template v-else>No video yet</template>
                            </div>
                        </template>
                        <template v-else>
                            <img
                                v-if="post.image_urls?.length"
                                :src="post.image_urls[slideIndex(post)]"
                                :alt="`Slide ${slideIndex(post) + 1} of post`"
                                class="h-full w-full object-cover"
                            />
                            <div v-else class="flex h-full items-center justify-center text-sm text-zinc-500">No image yet</div>
                        </template>

                        <div class="absolute left-3 top-3 flex flex-wrap gap-1.5">
                            <span v-if="post.media_type === 'video'" class="inline-flex items-center gap-1 rounded-md bg-zinc-900/80 px-2 py-1 text-[11px] font-bold text-white">
                                <Clapperboard class="h-3 w-3" /> {{ platformMeta(post.instagram_account?.platform).videoLabel }}
                                <template v-if="post.video_meta?.duration"> · {{ duration(post.video_meta.duration) }}</template>
                            </span>
                            <span v-else-if="post.image_urls?.length > 1" class="inline-flex items-center gap-1 rounded-md bg-zinc-900/80 px-2 py-1 text-[11px] font-bold text-white">
                                <Layers class="h-3 w-3" /> {{ slideIndex(post) + 1 }} / {{ post.image_urls.length }}
                            </span>
                            <span v-if="post.ai_designed" class="inline-flex items-center gap-1 rounded-md bg-violet-600/90 px-2 py-1 text-[11px] font-bold text-white" :title="post.ai_angle ? 'Angle: ' + post.ai_angle : null">
                                <Sparkles class="h-3 w-3" /> AI
                            </span>
                            <span v-if="post.story_id" class="inline-flex items-center gap-1 rounded-md bg-sky-600/90 px-2 py-1 text-[11px] font-bold text-white" title="Combines several sources on the same story">
                                Story
                            </span>
                        </div>

                        <template v-if="post.media_type !== 'video' && post.image_urls?.length > 1">
                            <button
                                type="button"
                                class="absolute left-2 top-1/2 -translate-y-1/2 rounded-full bg-white/90 p-1.5 text-zinc-900 shadow-md transition hover:bg-white sm:opacity-0 sm:group-hover:opacity-100"
                                aria-label="Previous slide"
                                @click="step(post, -1)"
                            >
                                <ChevronLeft class="h-4 w-4" />
                            </button>
                            <button
                                type="button"
                                class="absolute right-2 top-1/2 -translate-y-1/2 rounded-full bg-white/90 p-1.5 text-zinc-900 shadow-md transition hover:bg-white sm:opacity-0 sm:group-hover:opacity-100"
                                aria-label="Next slide"
                                @click="step(post, 1)"
                            >
                                <ChevronRight class="h-4 w-4" />
                            </button>
                            <div class="absolute bottom-3 left-1/2 flex -translate-x-1/2 gap-1.5">
                                <button
                                    v-for="(_, i) in post.image_urls"
                                    :key="i"
                                    type="button"
                                    class="h-1.5 rounded-full transition-all"
                                    :class="i === slideIndex(post) ? 'w-4 bg-white' : 'w-1.5 bg-white/50'"
                                    :aria-label="`Show slide ${i + 1}`"
                                    @click="current[post.id] = i"
                                />
                            </div>
                        </template>

                        <div v-if="busy === post.id" class="absolute inset-0 flex items-center justify-center bg-white/70 backdrop-blur-[1px]">
                            <span class="flex items-center gap-2 rounded-xl bg-zinc-900 px-3.5 py-2 text-xs font-bold text-white shadow-lg">
                                <span class="h-2 w-2 animate-pulse rounded-full bg-brand-400" /> {{ busyLabel }}
                            </span>
                        </div>
                    </div>

                    <div class="flex flex-1 flex-col gap-3 p-4">
                        <div class="flex items-center justify-between gap-2">
                            <span class="flex min-w-0 items-center gap-1.5 text-xs text-zinc-500">
                                <PlatformIcon :platform="post.instagram_account?.platform" class="h-3.5 w-3.5 shrink-0" :class="platformMeta(post.instagram_account?.platform).text" />
                                <span class="truncate">{{ post.feed_item?.feed?.name ?? 'Custom post' }} → {{ post.instagram_account?.name }}</span>
                            </span>
                            <StatusBadge :status="post.status" />
                        </div>

                        <button
                            v-if="editable(post) && post.media_type !== 'video'"
                            type="button"
                            class="flex items-center gap-2 self-start rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1.5 text-left text-xs font-semibold text-zinc-700 transition hover:border-zinc-400"
                            title="Change the layout of every slide"
                            @click="pickerPost = post"
                        >
                            <LayoutTemplate class="h-3.5 w-3.5 text-zinc-500" />
                            <span class="truncate">{{ slideLayout(post) ?? 'Choose layout' }}</span>
                            <span class="text-zinc-400">· change</span>
                        </button>
                        <span v-else-if="post.media_type !== 'video' && slideLayout(post)" class="flex items-center gap-2 text-xs text-zinc-500">
                            <LayoutTemplate class="h-3.5 w-3.5" /> {{ slideLayout(post) }}
                        </span>

                        <a :href="post.feed_item?.url ?? post.source_url" target="_blank" rel="noopener" class="text-sm font-semibold text-zinc-900 hover:underline">{{ post.display_title }}</a>

                        <p v-if="post.error" class="rounded-xl p-2.5 text-xs" :class="post.status === 'published' ? 'bg-amber-50 text-amber-800' : 'bg-rose-50 text-rose-700'">{{ post.error }}</p>

                        <p class="line-clamp-5 whitespace-pre-line text-sm text-zinc-600">{{ post.caption }}</p>

                        <div class="mt-auto flex flex-wrap items-center gap-2 border-t border-zinc-100 pt-3">
                            <template v-if="editable(post)">
                                <button type="button" class="btn-primary" :disabled="busy === post.id" @click="publish(post)">
                                    <Send class="h-3.5 w-3.5" /> {{ post.status === 'failed' ? 'Retry' : 'Publish' }}
                                </button>
                                <Link v-if="post.media_type !== 'video'" :href="route('posts.studio', post.id)" class="btn-secondary">
                                    <Pencil class="h-3.5 w-3.5" /> Open studio
                                </Link>
                                <button v-else type="button" class="btn-secondary" :disabled="busy === post.id" @click="editing = post">
                                    <Pencil class="h-3.5 w-3.5" /> Edit
                                </button>
                                <button
                                    v-if="aiAvailable && post.feed_item_id && post.media_type !== 'video'"
                                    type="button"
                                    class="inline-flex items-center justify-center gap-1.5 rounded-xl border border-violet-200 bg-violet-50 px-3.5 py-2.5 text-xs font-bold text-violet-700 transition hover:bg-violet-100 disabled:opacity-50"
                                    :disabled="busy === post.id"
                                    title="Let AI choose single or carousel and write the slides"
                                    @click="askAi(post)"
                                >
                                    <Sparkles class="h-3.5 w-3.5" /> Ask AI
                                </button>
                            </template>
                            <a v-if="post.media_type === 'video' && post.video_url" :href="route('posts.download', post.id)" class="btn-secondary" download title="Download the video">
                                <Download class="h-3.5 w-3.5" /> Download
                            </a>
                            <a v-if="post.permalink" :href="post.permalink" target="_blank" rel="noopener" class="btn-secondary">
                                <ExternalLink class="h-3.5 w-3.5" /> View on {{ platformLabel(post.instagram_account?.platform) }}
                            </a>
                            <button
                                v-if="!['preparing', 'queued', 'publishing'].includes(post.status)"
                                type="button"
                                class="ms-auto rounded-lg p-2 text-zinc-400 transition-colors hover:bg-rose-50 hover:text-rose-600"
                                :disabled="busy === post.id"
                                title="Delete post"
                                aria-label="Delete post"
                                @click="destroy(post)"
                            >
                                <Trash2 class="h-4 w-4" />
                            </button>
                        </div>
                    </div>
                </article>
            </div>

            <Pagination :links="posts.links" />
        </div>

        <PostEditor :post="editing" :layouts="layouts" @close="editing = null" />
        <TikTokPublishDialog :post="tiktokPost" @close="tiktokPost = null" />
        <LayoutPicker
            :open="pickerPost !== null"
            :layouts="layouts"
            :selected="pickerPost?.slides?.[0]?.layout_id ?? pickerPost?.layout_id"
            title="Redraw every slide with…"
            @close="pickerPost = null"
            @select="redrawWith"
        />
    </AuthenticatedLayout>
</template>
