<script setup>
import { platform as platformMeta, platformLabel } from '@/lib/platforms';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import PlatformIcon from '@/Components/PlatformIcon.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link } from '@inertiajs/vue3';
import { AlertTriangle, ArrowRight, Check, Clock, Inbox, Instagram, Newspaper, Plus, Rss, Send } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps({
    stats: Object,
    feeds: Array,
    accounts: Array,
    pendingPosts: Array,
});

const setup = computed(() => [
    { done: props.stats.accounts > 0, label: 'Connect an Instagram or TikTok account', href: route('accounts.index') },
    { done: props.stats.feeds > 0, label: 'Add an RSS feed', href: route('feeds.create') },
    { done: props.stats.layouts > 0, label: 'Import or design a layout', href: route('layouts.index') },
    { done: props.stats.rules > 0, label: 'Create a rule linking them', href: route('rules.create') },
]);
const setupDone = computed(() => setup.value.every((s) => s.done));

const kpis = computed(() => [
    { label: 'Needs approval', value: props.stats.pending, icon: Inbox, href: route('posts.index', { status: 'pending' }), note: props.stats.pending ? 'Waiting for you' : 'All clear', tone: props.stats.pending ? 'brand' : 'muted' },
    { label: 'Published (30d)', value: props.stats.publishedMonth, icon: Send, href: route('posts.index', { status: 'published' }), note: `${props.stats.publishedToday} in last 24h`, tone: 'muted' },
    { label: 'New items (24h)', value: props.stats.itemsToday, icon: Newspaper, href: route('items.index'), note: `${props.stats.feeds} feed${props.stats.feeds === 1 ? '' : 's'}`, tone: 'muted' },
    {
        label: 'Failed posts',
        value: props.stats.failed,
        icon: AlertTriangle,
        href: route('posts.index', { status: 'failed' }),
        note: props.stats.failed ? 'Needs a retry' : 'None',
        tone: props.stats.failed ? 'alert' : 'good',
    },
]);

const noteClass = {
    brand: 'bg-brand-50 text-brand-700',
    alert: 'bg-rose-50 text-rose-700',
    good: 'bg-emerald-50 text-emerald-700',
    muted: 'text-zinc-500',
};

function ago(date) {
    if (!date) return 'Never checked';
    const minutes = Math.round((Date.now() - new Date(date)) / 60000);
    if (minutes < 1) return 'Checked just now';
    if (minutes < 60) return `Checked ${minutes} min ago`;
    const hours = Math.round(minutes / 60);
    return hours < 24 ? `Checked ${hours} h ago` : `Checked ${Math.round(hours / 24)} d ago`;
}

// TikTok access tokens renew themselves daily; what matters is the refresh token.
function tokenDays(account) {
    // X renews its 2-hour token by itself when posting.
    if (account.platform === 'x') return null;
    const expires = account.platform === 'tiktok' ? account.refresh_expires_at : account.token_expires_at;
    if (!expires) return null;
    return Math.round((new Date(expires) - Date.now()) / 86400000);
}
</script>

<template>
    <Head title="Overview" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader title="Overview" subtitle="What your feeds brought in and what is waiting to go to Instagram.">
                <Link :href="route('posts.index')" class="btn-dark"><Send class="h-4 w-4" /> Open post queue</Link>
            </PageHeader>
        </template>

        <div class="space-y-6">
            <!-- Getting started -->
            <section v-if="!setupDone" class="card p-6">
                <p class="eyebrow mb-1 !text-brand-600">Getting started</p>
                <h2 class="font-display text-base font-bold text-zinc-950">Four steps to your first automatic post</h2>
                <ol class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <li v-for="(step, i) in setup" :key="i">
                        <component
                            :is="step.done ? 'div' : Link"
                            :href="step.done ? undefined : step.href"
                            class="flex h-full items-center gap-3 rounded-xl border p-3.5 text-sm transition-all"
                            :class="step.done ? 'border-zinc-200/80 bg-zinc-50 text-zinc-400' : 'border-zinc-200 bg-white font-semibold text-zinc-900 hover:border-zinc-400'"
                        >
                            <span
                                class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold"
                                :class="step.done ? 'bg-emerald-100 text-emerald-700' : 'bg-zinc-900 text-white'"
                            >
                                <Check v-if="step.done" class="h-3.5 w-3.5" />
                                <template v-else>{{ i + 1 }}</template>
                            </span>
                            <span :class="{ 'line-through': step.done }">{{ step.label }}</span>
                        </component>
                    </li>
                </ol>
            </section>

            <!-- KPI row -->
            <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Link v-for="kpi in kpis" :key="kpi.label" :href="kpi.href" class="card p-5 transition-all hover:border-zinc-400">
                    <div class="mb-3 flex items-center justify-between">
                        <span class="text-xs font-semibold text-zinc-500">{{ kpi.label }}</span>
                        <span class="rounded-lg bg-zinc-100 p-1.5 text-zinc-700"><component :is="kpi.icon" class="h-4 w-4" /></span>
                    </div>
                    <div class="flex items-baseline justify-between gap-2">
                        <span class="text-2xl font-extrabold tabular-nums text-zinc-950">{{ kpi.value }}</span>
                        <span class="whitespace-nowrap rounded-md px-2 py-0.5 text-xs font-bold" :class="noteClass[kpi.tone]">{{ kpi.note }}</span>
                    </div>
                </Link>
            </section>

            <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
                <!-- Feeds -->
                <section class="space-y-4 xl:col-span-2">
                    <div class="flex items-center justify-between">
                        <h2 class="font-display text-base font-bold text-zinc-950">RSS Feeds</h2>
                        <Link :href="route('feeds.index')" class="text-xs font-bold text-brand-600 hover:text-brand-700">Manage feeds →</Link>
                    </div>

                    <div v-if="!feeds.length" class="card flex flex-col items-center p-10 text-center">
                        <Rss class="h-6 w-6 text-zinc-400" />
                        <p class="mt-3 text-sm text-zinc-600">No feeds yet.</p>
                        <Link :href="route('feeds.create')" class="btn-dark mt-4"><Plus class="h-4 w-4" /> Add RSS feed</Link>
                    </div>

                    <div v-else class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Link v-for="feed in feeds" :key="feed.id" :href="route('feeds.edit', feed.id)" class="card p-5 transition-all hover:border-zinc-400">
                            <div class="mb-4 flex items-start justify-between gap-3">
                                <div class="flex min-w-0 items-center gap-3">
                                    <div
                                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border"
                                        :class="feed.type === 'telegram' ? 'border-sky-200/70 bg-sky-50 text-sky-600' : 'border-brand-200/70 bg-brand-50 text-brand-600'"
                                    >
                                        <Send v-if="feed.type === 'telegram'" class="h-5 w-5" />
                                        <Rss v-else class="h-5 w-5" />
                                    </div>
                                    <div class="min-w-0">
                                        <h3 class="truncate text-sm font-bold text-zinc-950">{{ feed.name }}</h3>
                                        <p class="truncate text-xs" :class="feed.last_error ? 'text-rose-600' : 'text-zinc-500'">
                                            {{ feed.last_error ? 'Error: ' + feed.last_error : ago(feed.last_checked_at) }}
                                        </p>
                                    </div>
                                </div>
                                <StatusBadge :status="feed.active ? 'active' : 'off'" />
                            </div>
                            <div class="grid grid-cols-3 gap-2 border-t border-zinc-100 pt-3.5 text-center">
                                <div>
                                    <p class="text-[11px] text-zinc-500">Items</p>
                                    <p class="text-sm font-extrabold tabular-nums text-zinc-950">{{ feed.items_count }}</p>
                                </div>
                                <div>
                                    <p class="text-[11px] text-zinc-500">New (24h)</p>
                                    <p class="text-sm font-extrabold tabular-nums text-zinc-950">{{ feed.items_today_count }}</p>
                                </div>
                                <div>
                                    <p class="text-[11px] text-zinc-500">Active rules</p>
                                    <p class="text-sm font-extrabold tabular-nums" :class="feed.rules_count ? 'text-brand-600' : 'text-zinc-400'">{{ feed.rules_count }}</p>
                                </div>
                            </div>
                        </Link>
                    </div>

                    <!-- Accounts -->
                    <div v-if="accounts.length" class="card divide-y divide-zinc-100">
                        <Link
                            v-for="account in accounts"
                            :key="account.id"
                            :href="route('accounts.edit', account.id)"
                            class="flex flex-wrap items-center justify-between gap-3 p-4 hover:bg-zinc-50/70"
                        >
                            <span class="flex min-w-0 items-center gap-3">
                                <span
                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border"
                                    :class="platformMeta(account.platform).tone"
                                >
                                    <PlatformIcon :platform="account.platform" class="h-4 w-4" />
                                </span>
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-bold text-zinc-950">{{ account.username ? '@' + account.username : account.name }}</span>
                                    <span class="block text-xs text-zinc-500">
                                        {{ account.published_count }} published · {{ account.pending_count }} waiting
                                    </span>
                                </span>
                            </span>
                            <span
                                v-if="tokenDays(account) !== null && tokenDays(account) < 10"
                                class="rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 text-[11px] font-bold text-amber-800"
                            >
                                {{ tokenDays(account) < 0 ? 'Login expired' : `Login expires in ${tokenDays(account)} d` }}
                            </span>
                            <StatusBadge v-else :status="account.active ? 'active' : 'off'" />
                        </Link>
                    </div>
                </section>

                <!-- Approval queue -->
                <section class="card flex flex-col justify-between p-5">
                    <div>
                        <div class="mb-4 flex items-center justify-between">
                            <h2 class="font-display text-base font-bold text-zinc-950">Waiting for approval</h2>
                            <Link :href="route('posts.index')" class="text-xs font-bold text-brand-600 hover:underline">View all</Link>
                        </div>
                        <div class="space-y-3">
                            <Link
                                v-for="post in pendingPosts"
                                :key="post.id"
                                :href="route('posts.index')"
                                class="flex gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50 p-3 transition-colors hover:border-zinc-300"
                            >
                                <img v-if="post.image_url" :src="post.image_url" alt="" class="h-[70px] w-14 shrink-0 rounded-lg border border-zinc-200 object-cover" />
                                <div v-else class="h-[70px] w-14 shrink-0 rounded-lg bg-zinc-200" />
                                <div class="min-w-0 space-y-1.5">
                                    <span class="flex items-center gap-1 text-[11px] font-bold text-brand-600">
                                        <Clock class="h-3 w-3" /> {{ post.instagram_account?.name }}
                                    </span>
                                    <p class="line-clamp-2 text-xs font-medium text-zinc-800">{{ post.display_title }}</p>
                                    <p class="truncate text-[11px] text-zinc-500">{{ post.feed_item?.feed?.name ?? (post.media_type === 'video' ? 'Custom video' : 'Custom post') }}</p>
                                </div>
                            </Link>
                            <p v-if="!pendingPosts.length" class="py-6 text-center text-xs text-zinc-500">Nothing waiting. New posts appear here when feeds publish.</p>
                        </div>
                    </div>

                    <Link :href="route('posts.index')" class="btn-dark mt-5 w-full">
                        Review &amp; publish <ArrowRight class="h-4 w-4" />
                    </Link>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
