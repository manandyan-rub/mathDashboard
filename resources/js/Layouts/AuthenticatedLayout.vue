<script setup>
import { platform as platformMeta, platformLabel } from '@/lib/platforms';
import AppLogo from '@/Components/AppLogo.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import FlashMessages from '@/Components/FlashMessages.vue';
import PlatformIcon from '@/Components/PlatformIcon.vue';
import { Link, usePage } from '@inertiajs/vue3';
import {
    Clapperboard,
    Instagram,
    LayoutDashboard,
    LayoutTemplate,
    LogOut,
    Menu,
    Newspaper,
    Plus,
    Rss,
    Send,
    SlidersHorizontal,
    X,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const page = usePage();
const sidebarOpen = ref(false);

const sidebar = computed(() => page.props.sidebar ?? { pending: 0, failed: 0, accounts: [] });
const user = computed(() => page.props.auth.user);
const initials = computed(() =>
    (user.value?.name ?? '?')
        .split(/\s+/)
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase(),
);

const nav = computed(() => [
    { label: 'Overview', route: 'dashboard', match: 'dashboard', icon: LayoutDashboard },
    { label: 'Post Queue', route: 'posts.index', match: 'posts.index', icon: Send, badge: sidebar.value.pending, alert: sidebar.value.failed },
    { label: 'Custom Post', route: 'posts.custom', match: 'posts.custom', icon: Clapperboard },
    { label: 'Feed Items', route: 'items.index', match: 'items.*', icon: Newspaper },
    { label: 'RSS Feeds', route: 'feeds.index', match: 'feeds.*', icon: Rss },
    { label: 'Rules', route: 'rules.index', match: 'rules.*', icon: SlidersHorizontal },
    { label: 'Layouts', route: 'layouts.index', match: 'layouts.*', icon: LayoutTemplate },
    { label: 'Accounts', route: 'accounts.index', match: 'accounts.*', icon: Instagram },
]);

// Close the mobile drawer after navigating.
watch(() => page.url, () => (sidebarOpen.value = false));
</script>

<template>
    <div class="flex min-h-screen flex-col bg-canvas lg:flex-row">
        <!-- Mobile top bar -->
        <div class="sticky top-0 z-30 flex items-center justify-between border-b border-zinc-200 bg-canvas/85 px-4 py-3.5 backdrop-blur lg:hidden">
            <Link :href="route('dashboard')" class="flex items-center gap-2.5">
                <AppLogo size="sm" />
                <span class="font-display font-bold text-zinc-950">{{ $page.props.appName }}</span>
            </Link>
            <div class="flex items-center gap-2">
                <Link :href="route('posts.index')" class="flex items-center gap-1 rounded-lg bg-brand-500 px-3 py-1.5 text-xs font-bold text-zinc-950">
                    <Send class="h-3.5 w-3.5" /> Queue
                    <span v-if="sidebar.pending" class="rounded bg-white/25 px-1 tabular-nums">{{ sidebar.pending }}</span>
                </Link>
                <button type="button" class="rounded-lg bg-zinc-100 p-2 text-zinc-700" aria-label="Open menu" @click="sidebarOpen = true">
                    <Menu class="h-5 w-5" />
                </button>
            </div>
        </div>

        <!-- Drawer backdrop (mobile) -->
        <Transition enter-active-class="transition-opacity duration-200" enter-from-class="opacity-0" leave-active-class="transition-opacity duration-200" leave-to-class="opacity-0">
            <div v-if="sidebarOpen" class="fixed inset-0 z-40 bg-black/60 backdrop-blur-sm lg:hidden" @click="sidebarOpen = false" />
        </Transition>

        <!-- Sidebar -->
        <aside
            class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col justify-between border-r border-zinc-200 bg-canvas/95 backdrop-blur transition-transform duration-200 ease-in-out lg:sticky lg:top-0 lg:z-auto lg:h-screen lg:w-64 lg:translate-x-0"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
        >
            <div class="overflow-y-auto p-5">
                <div class="mb-6 flex items-center justify-between">
                    <Link :href="route('dashboard')" class="flex items-center gap-2.5">
                        <AppLogo />
                        <span>
                            <span class="block font-display text-base font-extrabold leading-none text-zinc-950">{{ $page.props.appName }}</span>
                            <span class="text-[11px] font-medium text-zinc-500">RSS → Instagram &amp; TikTok</span>
                        </span>
                    </Link>
                    <button type="button" class="rounded-lg p-1.5 text-zinc-400 hover:text-zinc-900 lg:hidden" aria-label="Close menu" @click="sidebarOpen = false">
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <Link :href="route('rules.create')" class="btn-primary mb-6 w-full py-2.5 text-sm">
                    <Plus class="h-4 w-4" />
                    New Auto-Post Rule
                </Link>

                <nav class="space-y-1" aria-label="Main">
                    <Link
                        v-for="item in nav"
                        :key="item.route"
                        :href="route(item.route)"
                        class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-sm transition-all"
                        :class="route().current(item.match) ? 'bg-zinc-100 font-semibold text-zinc-950 ring-1 ring-inset ring-zinc-200 [&_svg]:text-brand-600' : 'font-medium text-zinc-500 hover:bg-zinc-50 hover:text-zinc-950'"
                        :aria-current="route().current(item.match) ? 'page' : undefined"
                    >
                        <span class="flex items-center gap-3">
                            <component :is="item.icon" class="h-4 w-4" aria-hidden="true" />
                            {{ item.label }}
                        </span>
                        <span class="flex items-center gap-1">
                            <span v-if="item.alert" class="rounded-md border border-rose-200 bg-rose-50 px-1.5 py-0.5 text-[11px] font-bold tabular-nums text-rose-700" :title="`${item.alert} failed`">{{ item.alert }}</span>
                            <span v-if="item.badge" class="rounded-md border border-zinc-200 bg-zinc-100 px-2 py-0.5 text-[11px] font-bold tabular-nums text-zinc-800" :title="`${item.badge} need approval`">{{ item.badge }}</span>
                        </span>
                    </Link>
                </nav>

                <div class="mt-8 border-t border-zinc-200/80 pt-6">
                    <p class="eyebrow mb-3 px-2">Profiles</p>
                    <div class="space-y-2 px-2 text-xs">
                        <Link
                            v-for="account in sidebar.accounts"
                            :key="account.id"
                            :href="route('accounts.edit', account.id)"
                            class="flex items-center justify-between py-1 text-zinc-700 hover:text-zinc-950"
                        >
                            <span class="flex min-w-0 items-center gap-2">
                                <PlatformIcon :platform="account.platform" class="h-3.5 w-3.5 shrink-0" :class="platformMeta(account.platform).text" />
                                <span class="truncate font-medium">{{ account.username && !['telegram', 'facebook'].includes(account.platform) ? '@' + account.username : account.name }}</span>
                            </span>
                            <span class="h-2 w-2 shrink-0 rounded-full" :class="account.active ? 'bg-emerald-500' : 'bg-zinc-300'" :title="account.active ? 'Active' : 'Off'" />
                        </Link>
                        <Link v-if="!sidebar.accounts.length" :href="route('accounts.create')" class="block py-1 font-semibold text-brand-600 hover:text-brand-700">
                            Connect an account →
                        </Link>
                    </div>
                </div>
            </div>

            <div class="border-t border-zinc-200 p-4">
                <div class="flex items-center justify-between gap-2">
                    <Link :href="route('profile.edit')" class="flex min-w-0 items-center gap-2.5">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-400 to-violet-500 text-xs font-bold text-zinc-950">{{ initials }}</span>
                        <span class="min-w-0">
                            <span class="block truncate text-xs font-bold text-zinc-900">{{ user.name }}</span>
                            <span class="block truncate text-[11px] text-zinc-500">{{ user.email }}</span>
                        </span>
                    </Link>
                    <Link
                        :href="route('logout')"
                        method="post"
                        as="button"
                        class="rounded-lg p-2 text-zinc-400 transition-colors hover:bg-zinc-200/60 hover:text-rose-600"
                        title="Log out"
                        aria-label="Log out"
                    >
                        <LogOut class="h-4 w-4" />
                    </Link>
                </div>
            </div>
        </aside>

        <!-- Workspace -->
        <main class="mx-auto w-full max-w-7xl flex-1 p-4 sm:p-6 lg:p-8">
            <header v-if="$slots.header" class="mb-6 border-b border-zinc-200 pb-6">
                <slot name="header" />
            </header>
            <slot />
        </main>

        <FlashMessages />
        <ConfirmDialog />
    </div>
</template>
