<script setup>
import { platform as platformMeta, platformLabel } from '@/lib/platforms';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Pagination from '@/Components/Pagination.vue';
import PlatformIcon from '@/Components/PlatformIcon.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Clapperboard, Ellipsis, ExternalLink, ImagePlus, Images, Layers, Send, Sparkles } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, reactive, ref } from 'vue';

const props = defineProps({ items: Object, feeds: Array, rules: Array, filters: Object, aiAvailable: Boolean });

const filters = reactive({ feed: props.filters.feed ?? '', search: props.filters.search ?? '' });

function applyFilters() {
    router.get(route('items.index'), { feed: filters.feed || undefined, search: filters.search || undefined }, { preserveState: true, replace: true });
}

function rulesFor(item) {
    return props.rules.filter((rule) => rule.feed_id === item.feed_id);
}

const hasPostFor = (item, rule) => item.posts.some((p) => p.instagram_account_id === rule.instagram_account_id);

// Three-dots menu: one open at a time, closes on outside click or Escape.
const openMenu = ref(null);
function toggleMenu(item) {
    openMenu.value = openMenu.value === item.id ? null : item.id;
}
function closeMenu(event) {
    if (event.type === 'keydown' && event.key !== 'Escape') return;
    if (event.type === 'click' && event.target.closest?.('[data-item-menu]')) return;
    openMenu.value = null;
}
onMounted(() => {
    document.addEventListener('click', closeMenu);
    document.addEventListener('keydown', closeMenu);
});
onBeforeUnmount(() => {
    document.removeEventListener('click', closeMenu);
    document.removeEventListener('keydown', closeMenu);
});

const creating = reactive({ item: null, label: '' });
function create(item, rule, ai, as = null, aiFormat = 'auto') {
    openMenu.value = null;
    creating.item = item.id;
    creating.label = as === 'video'
        ? 'Starting the video download…'
        : ai
          ? aiFormat === 'carousel' ? 'AI is writing a carousel from the article…' : 'AI is reading the article and designing the post…'
          : 'Drawing the post…';
    router.post(route('items.posts.store', item.id), { rule_id: rule.id, ai, as, ai_format: aiFormat }, { onFinish: () => (creating.item = null) });
}

function when(date) {
    return date ? new Date(date).toLocaleString() : '';
}
</script>

<template>
    <Head title="Feed Items" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader title="Feed Items" subtitle="Everything read from your feeds. Use ⋯ to make a post from any item, by hand or with AI." />
        </template>

        <div>
            <form class="mb-4 flex flex-wrap gap-3" @submit.prevent="applyFilters">
                <select v-model="filters.feed" class="input w-auto" aria-label="Feed" @change="applyFilters">
                    <option value="">All feeds</option>
                    <option v-for="feed in feeds" :key="feed.id" :value="feed.id">{{ feed.name }}</option>
                </select>
                <input v-model="filters.search" type="search" class="input w-full sm:w-72" placeholder="Search titles" aria-label="Search titles" />
                <button type="submit" class="btn-secondary">Search</button>
            </form>

            <p v-if="!items.data.length" class="card p-10 text-center text-zinc-600">No items yet. Add a feed and press “Check now”.</p>

            <ul v-else class="card divide-y divide-zinc-100">
                <li v-for="item in items.data" :key="item.id" class="relative flex gap-4 p-4">
                    <img v-if="item.image_url" :src="item.image_url" alt="" loading="lazy" referrerpolicy="no-referrer" class="h-20 w-28 shrink-0 rounded-lg object-cover sm:h-24 sm:w-36" />
                    <div v-else class="h-20 w-28 shrink-0 rounded-lg bg-zinc-100 sm:h-24 sm:w-36" />

                    <div class="min-w-0 flex-1">
                        <a :href="item.url" target="_blank" rel="noopener" class="font-medium text-zinc-900 hover:underline">{{ item.title }}</a>
                        <p class="mt-1 line-clamp-2 text-sm text-zinc-600">{{ item.summary }}</p>
                        <div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-zinc-500">
                            <span class="inline-flex items-center gap-1">
                                <Send v-if="item.feed?.type === 'telegram'" class="h-3 w-3 text-sky-600" />{{ item.feed?.name }}
                            </span>
                            <span v-if="item.video_url" class="inline-flex items-center gap-1 rounded-md bg-zinc-900 px-1.5 py-0.5 text-[10px] font-bold text-white"><Clapperboard class="h-3 w-3" /> video</span>
                            <span v-if="item.photos?.length > 1" class="inline-flex items-center gap-1 rounded-md bg-zinc-100 px-1.5 py-0.5 text-[10px] font-bold text-zinc-700"><Images class="h-3 w-3" /> {{ item.photos.length }} photos</span>
                            <span>·</span>
                            <span>{{ when(item.published_at || item.created_at) }}</span>
                            <Link
                                v-for="post in item.posts"
                                :key="post.id"
                                :href="route('posts.index', { status: post.status === 'publishing' ? 'queued' : post.status })"
                                class="inline-flex items-center gap-1 hover:text-zinc-900"
                            >
                                · <PlatformIcon :platform="post.instagram_account?.platform" class="h-3 w-3" /> {{ post.instagram_account?.name }}
                                <StatusBadge :status="post.status" />
                            </Link>
                        </div>
                        <p v-if="creating.item === item.id" class="mt-2 inline-flex items-center gap-2 rounded-lg bg-zinc-900 px-2.5 py-1 text-[11px] font-bold text-white">
                            <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-brand-400" /> {{ creating.label }}
                        </p>
                    </div>

                    <!-- ⋯ menu -->
                    <div class="relative shrink-0 self-start" data-item-menu>
                        <button
                            type="button"
                            class="rounded-lg border border-zinc-200 bg-white p-2 text-zinc-600 transition hover:border-zinc-400 hover:text-zinc-900 disabled:opacity-50"
                            :disabled="creating.item !== null"
                            :aria-expanded="openMenu === item.id"
                            aria-haspopup="menu"
                            aria-label="Post options"
                            @click="toggleMenu(item)"
                        >
                            <Ellipsis class="h-4 w-4" />
                        </button>

                        <Transition enter-active-class="transition duration-100 ease-out" enter-from-class="scale-95 opacity-0" leave-active-class="transition duration-75 ease-in" leave-to-class="scale-95 opacity-0">
                            <div
                                v-if="openMenu === item.id"
                                class="absolute right-0 top-11 z-30 w-72 origin-top-right rounded-2xl border border-zinc-200 bg-white p-1.5 shadow-xl"
                                role="menu"
                            >
                                <p v-if="!rulesFor(item).length" class="p-3 text-xs text-zinc-500">
                                    No active rule for this feed.
                                    <Link :href="route('rules.create')" class="font-semibold text-brand-600 hover:underline">Create one</Link>
                                    to choose the account and layout.
                                </p>

                                <div v-for="(rule, i) in rulesFor(item)" :key="rule.id" :class="{ 'mt-1 border-t border-zinc-100 pt-1': i > 0 }">
                                    <p class="flex items-center gap-1.5 px-2.5 pb-1 pt-1.5 text-[11px] font-bold uppercase tracking-wider text-zinc-400">
                                        <PlatformIcon :platform="rule.instagram_account?.platform" class="h-3 w-3" />
                                        {{ rule.instagram_account?.name }}
                                    </p>

                                    <p v-if="hasPostFor(item, rule)" class="px-2.5 pb-2 text-xs text-zinc-500">Already has a post for this account.</p>

                                    <template v-else>
                                        <button
                                            v-if="item.video_url"
                                            type="button"
                                            role="menuitem"
                                            class="flex w-full items-start gap-3 rounded-xl px-2.5 py-2 text-left transition hover:bg-zinc-50"
                                            @click="create(item, rule, false, 'video')"
                                        >
                                            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-zinc-900 text-white">
                                                <Clapperboard class="h-3.5 w-3.5" />
                                            </span>
                                            <span>
                                                <span class="block text-sm font-semibold text-zinc-900">
                                                    Create {{ platformMeta(rule.instagram_account?.platform).videoLabel }}
                                                </span>
                                                <span class="block text-xs text-zinc-500">Downloads the post's video and makes it vertical.</span>
                                            </span>
                                        </button>
                                        <button
                                            type="button"
                                            role="menuitem"
                                            class="flex w-full items-start gap-3 rounded-xl px-2.5 py-2 text-left transition hover:bg-violet-50 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:bg-transparent"
                                            :disabled="!aiAvailable"
                                            @click="create(item, rule, true, 'image', 'carousel')"
                                        >
                                            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-violet-600 to-brand-500 text-white">
                                                <Layers class="h-3.5 w-3.5" />
                                            </span>
                                            <span>
                                                <span class="block text-sm font-semibold text-zinc-900">AI carousel</span>
                                                <span class="block text-xs text-zinc-500">
                                                    {{ aiAvailable ? 'AI turns the article into 3–8 swipeable slides.' : 'Add OPENAI_API_KEY to .env to use this.' }}
                                                </span>
                                            </span>
                                        </button>
                                        <button
                                            type="button"
                                            role="menuitem"
                                            class="flex w-full items-start gap-3 rounded-xl px-2.5 py-2 text-left transition hover:bg-violet-50 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:bg-transparent"
                                            :disabled="!aiAvailable"
                                            @click="create(item, rule, true, 'image')"
                                        >
                                            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-violet-100 text-violet-700">
                                                <Sparkles class="h-3.5 w-3.5" />
                                            </span>
                                            <span>
                                                <span class="block text-sm font-semibold text-zinc-900">AI decides</span>
                                                <span class="block text-xs text-zinc-500">
                                                    {{ aiAvailable ? 'One photo or a carousel — whatever fits the article.' : 'Add OPENAI_API_KEY to .env to use this.' }}
                                                </span>
                                            </span>
                                        </button>
                                        <button
                                            type="button"
                                            role="menuitem"
                                            class="flex w-full items-start gap-3 rounded-xl px-2.5 py-2 text-left transition hover:bg-zinc-50"
                                            @click="create(item, rule, false, 'image')"
                                        >
                                            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-zinc-700">
                                                <ImagePlus class="h-3.5 w-3.5" />
                                            </span>
                                            <span>
                                                <span class="block text-sm font-semibold text-zinc-900">Create {{ item.video_url ? 'photo post' : 'post' }}</span>
                                                <span class="block text-xs text-zinc-500">One photo with the rule's layout.</span>
                                            </span>
                                        </button>
                                    </template>
                                </div>

                                <a
                                    :href="item.url"
                                    target="_blank"
                                    rel="noopener"
                                    role="menuitem"
                                    class="mt-1 flex items-center gap-2 border-t border-zinc-100 px-2.5 pb-1.5 pt-2.5 text-xs font-medium text-zinc-500 hover:text-zinc-900"
                                >
                                    <ExternalLink class="h-3.5 w-3.5" /> {{ item.feed?.type === 'telegram' ? 'Open in Telegram' : 'Open article' }}
                                </a>
                            </div>
                        </Transition>
                    </div>
                </li>
            </ul>

            <Pagination :links="items.links" />
        </div>
    </AuthenticatedLayout>
</template>
