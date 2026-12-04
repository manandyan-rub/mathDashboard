<script setup>
import AppLogo from '@/Components/AppLogo.vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    CalendarClock,
    CheckCircle2,
    Clock,
    Hash,
    Inbox,
    Instagram,
    LayoutTemplate,
    Lock,
    Newspaper,
    Rss,
    ShieldCheck,
    SlidersHorizontal,
} from 'lucide-vue-next';

defineProps({ canLogin: Boolean, canRegister: Boolean });

const features = [
    { icon: Rss, tone: 'text-brand-600', title: 'Any RSS or Atom feed', text: 'Add news sites, blogs or WordPress feeds. CSS selectors pull the full article and main photo when the feed only has a summary.' },
    { icon: LayoutTemplate, tone: 'text-zinc-900', title: 'Branded slide layouts', text: 'HTML templates with your colours and brand, rendered on the server to crisp 1080×1350 images. Sport layouts included.' },
    { icon: SlidersHorizontal, tone: 'text-emerald-600', title: 'Rules per feed', text: 'Decide which feed goes to which Instagram account, with which layout, and whether it posts by itself or waits for you.' },
    { icon: Inbox, tone: 'text-rose-600', title: 'Approval queue', text: 'Review each post before it goes out: change the caption, the text on the image, or redraw it with another layout.' },
    { icon: Hash, tone: 'text-sky-700', title: 'Caption templates', text: 'Build captions from the title, summary, link and feed name, with your hashtag set added to every post.' },
    { icon: ShieldCheck, tone: 'text-zinc-900', title: 'Safe publishing', text: 'Official Instagram Graph API, never the same item twice, a daily limit per account, and token expiry warnings.' },
];

const steps = [
    { title: 'Connect', text: 'Add your Instagram Business or Creator account and the feeds you follow.' },
    { title: 'Design', text: 'Pick a layout, write the caption template, and choose auto-publish or approval.' },
    { title: 'Relax', text: 'Feeds are checked every 10 minutes. New articles turn into posts on their own.' },
];
</script>

<template>
    <Head title="RSS to Instagram auto-posting" />

    <div class="flex min-h-screen flex-col bg-canvas">
        <header class="sticky top-0 z-40 w-full border-b border-zinc-200/90 bg-canvas/90 backdrop-blur-md">
            <div class="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6 lg:px-8">
                <Link href="/" class="flex items-center gap-2.5">
                    <AppLogo />
                    <span class="font-display text-lg font-extrabold tracking-tight text-zinc-900">{{ $page.props.appName }}</span>
                </Link>

                <nav class="hidden items-center gap-8 text-sm font-medium text-zinc-600 md:flex" aria-label="Sections">
                    <a href="#features" class="transition-colors hover:text-zinc-950">Features</a>
                    <a href="#how" class="transition-colors hover:text-zinc-950">How it works</a>
                </nav>

                <div v-if="canLogin" class="flex items-center gap-2.5">
                    <Link v-if="$page.props.auth.user" :href="route('dashboard')" class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-semibold text-white shadow-sm transition-all hover:bg-zinc-800">
                        Dashboard
                    </Link>
                    <template v-else>
                        <Link :href="route('login')" class="rounded-lg px-4 py-2 text-sm font-medium text-zinc-700 transition-colors hover:text-zinc-950">Log in</Link>
                        <Link v-if="canRegister" :href="route('register')" class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-semibold text-white shadow-sm transition-all hover:bg-zinc-800">
                            Create account
                        </Link>
                    </template>
                </div>
            </div>
        </header>

        <main class="flex-grow">
            <!-- Hero -->
            <section class="relative overflow-hidden pb-20 pt-14 sm:pb-28 sm:pt-20">
                <div class="relative z-10 mx-auto max-w-7xl px-4 text-center sm:px-6 lg:px-8">
                    <div class="mb-7 inline-flex items-center gap-2 rounded-full border border-zinc-200 bg-white px-3.5 py-1.5 text-xs font-medium text-zinc-700 shadow-xs">
                        <span class="flex h-2 w-2 rounded-full bg-emerald-500" />
                        Publishes through the official Instagram Graph API
                    </div>

                    <h1 class="mx-auto max-w-4xl font-display text-4xl font-extrabold leading-[1.08] tracking-tight text-zinc-950 sm:text-6xl lg:text-[64px]">
                        New article in. <br class="hidden sm:block" />
                        <span class="underline decoration-brand-500 decoration-4 underline-offset-8">Instagram post</span> out.
                    </h1>

                    <p class="mx-auto mt-6 max-w-2xl text-base leading-relaxed text-zinc-600 sm:text-lg">
                        Watch any website's RSS feed and turn every new article into a branded Instagram post: image, caption and hashtags
                        made for you, published on its own or after your approval.
                    </p>

                    <div class="mt-9 flex flex-col items-center justify-center gap-3.5 sm:flex-row">
                        <Link
                            :href="$page.props.auth.user ? route('dashboard') : route('login')"
                            class="flex w-full items-center justify-center gap-2 rounded-xl bg-brand-600 px-7 py-3.5 text-sm font-bold text-white shadow-sm transition-all hover:bg-brand-700 sm:w-auto"
                        >
                            {{ $page.props.auth.user ? 'Open dashboard' : 'Log in to dashboard' }}
                            <ArrowRight class="h-4 w-4" />
                        </Link>
                        <Link
                            v-if="canRegister && !$page.props.auth.user"
                            :href="route('register')"
                            class="flex w-full items-center justify-center gap-2 rounded-xl border border-zinc-300 bg-white px-7 py-3.5 text-sm font-semibold text-zinc-900 transition-all hover:bg-zinc-50 sm:w-auto"
                        >
                            Create account
                        </Link>
                    </div>

                    <div class="mx-auto mt-14 max-w-3xl border-t border-zinc-200/80 pt-8">
                        <p class="eyebrow mb-5">Works with</p>
                        <div class="flex flex-wrap items-center justify-center gap-6 text-zinc-600 sm:gap-10">
                            <span class="flex items-center gap-2"><Rss class="h-5 w-5 text-brand-600" /><span class="text-sm font-semibold">RSS 2.0</span></span>
                            <span class="flex items-center gap-2"><Newspaper class="h-5 w-5 text-zinc-900" /><span class="text-sm font-semibold">Atom feeds</span></span>
                            <span class="flex items-center gap-2"><LayoutTemplate class="h-5 w-5 text-sky-700" /><span class="text-sm font-semibold">HTML layouts</span></span>
                            <span class="flex items-center gap-2"><Instagram class="h-5 w-5 text-rose-600" /><span class="text-sm font-semibold">Instagram</span></span>
                        </div>
                    </div>

                    <!-- Product preview -->
                    <div class="relative mx-auto mt-14 max-w-5xl">
                        <div class="rounded-2xl border border-zinc-200/90 bg-white p-2 shadow-xl shadow-zinc-200/60 sm:p-3">
                            <div class="flex items-center justify-between border-b border-zinc-100 px-4 py-2.5">
                                <div class="flex items-center gap-1.5">
                                    <span class="h-2.5 w-2.5 rounded-full bg-zinc-300" />
                                    <span class="h-2.5 w-2.5 rounded-full bg-zinc-300" />
                                    <span class="h-2.5 w-2.5 rounded-full bg-zinc-300" />
                                </div>
                                <div class="hidden items-center gap-2 rounded-md bg-zinc-100 px-3.5 py-1 font-mono text-xs text-zinc-500 sm:flex">
                                    <Lock class="h-3 w-3 text-emerald-600" /> your-domain.com/posts
                                </div>
                                <span class="text-xs font-bold text-brand-600">Preview</span>
                            </div>

                            <div class="mt-2 grid grid-cols-1 gap-4 rounded-xl bg-zinc-50/70 p-4 text-left sm:p-5 md:grid-cols-3">
                                <div class="flex flex-col justify-between rounded-xl border border-zinc-200/90 bg-white p-5 shadow-2xs">
                                    <div>
                                        <div class="mb-3.5 flex items-center justify-between">
                                            <span class="flex items-center gap-1.5 rounded-md border border-rose-200/70 bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-700">
                                                <Instagram class="h-3.5 w-3.5" /> Instagram post
                                            </span>
                                            <span class="flex items-center gap-1.5 text-xs font-semibold text-amber-700">
                                                <Clock class="h-3.5 w-3.5" /> Needs approval
                                            </span>
                                        </div>
                                        <p class="mb-1.5 text-sm font-semibold text-zinc-900">“Ararat win the derby 2-1 in stoppage time”</p>
                                        <p class="text-xs text-zinc-500">#football #armenia #derby</p>
                                    </div>
                                    <div class="mt-5 flex items-center justify-between border-t border-zinc-100 pt-3.5 text-xs text-zinc-500">
                                        <span>Layout: Sport Pulse Headline</span>
                                        <CheckCircle2 class="h-4 w-4 text-emerald-600" />
                                    </div>
                                </div>

                                <div class="flex flex-col justify-between rounded-xl border border-zinc-200/90 bg-white p-5 shadow-2xs">
                                    <div>
                                        <div class="mb-3.5 flex items-center justify-between">
                                            <span class="flex items-center gap-1.5 rounded-md border border-brand-200/70 bg-brand-50 px-2.5 py-1 text-xs font-semibold text-brand-700">
                                                <Rss class="h-3.5 w-3.5" /> RSS feed
                                            </span>
                                            <span class="text-xs font-medium text-zinc-500">Every 10 min</span>
                                        </div>
                                        <p class="mb-1.5 text-sm font-semibold text-zinc-900">sport.example.com/rss</p>
                                        <p class="text-xs text-zinc-500">Full text and photo read from each article page</p>
                                    </div>
                                    <div class="mt-5 flex items-center justify-between border-t border-zinc-100 pt-3.5 text-xs text-zinc-500">
                                        <span>3 new items today</span>
                                        <CalendarClock class="h-4 w-4 text-zinc-700" />
                                    </div>
                                </div>

                                <div class="flex flex-col justify-between rounded-xl border border-brand-500/40 bg-gradient-to-b from-brand-500/15 to-brand-500/5 p-5 text-zinc-950 shadow-glow">
                                    <div>
                                        <div class="mb-3.5 flex items-center justify-between">
                                            <span class="flex items-center gap-1.5 rounded-md bg-brand-500/15 px-2.5 py-1 text-xs font-semibold text-brand-700">
                                                <SlidersHorizontal class="h-3.5 w-3.5" /> Rule
                                            </span>
                                            <span class="text-xs font-semibold text-emerald-400">Active</span>
                                        </div>
                                        <p class="mb-1.5 text-sm font-bold text-zinc-950">Sport feed → @yourbrand</p>
                                        <p class="text-xs leading-relaxed text-zinc-600">Every new article becomes a branded post that waits for one click to publish.</p>
                                    </div>
                                    <Link
                                        :href="$page.props.auth.user ? route('dashboard') : route('login')"
                                        class="mt-5 w-full rounded-lg bg-brand-500 py-2.5 text-center text-xs font-bold text-zinc-950 transition hover:brightness-110"
                                    >
                                        Open the dashboard
                                    </Link>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Features -->
            <section id="features" class="scroll-mt-16 border-y border-zinc-200/80 bg-white py-20">
                <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div class="mb-14 max-w-2xl">
                        <p class="mb-2 text-xs font-bold uppercase tracking-widest text-brand-600">Built for newsrooms</p>
                        <h2 class="font-display text-3xl font-extrabold tracking-tight text-zinc-950 sm:text-4xl">
                            From feed to finished Instagram post, without opening an editor.
                        </h2>
                    </div>

                    <div class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
                        <div v-for="feature in features" :key="feature.title" class="rounded-2xl border border-zinc-200/90 bg-canvas p-7 transition-all hover:border-zinc-400">
                            <div class="mb-5 flex h-10 w-10 items-center justify-center rounded-xl border border-zinc-200 bg-white shadow-2xs" :class="feature.tone">
                                <component :is="feature.icon" class="h-5 w-5" />
                            </div>
                            <h3 class="mb-2 text-base font-bold text-zinc-950">{{ feature.title }}</h3>
                            <p class="text-sm leading-relaxed text-zinc-600">{{ feature.text }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- How it works -->
            <section id="how" class="scroll-mt-16 py-20">
                <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div class="mx-auto mb-14 max-w-2xl text-center">
                        <h2 class="font-display text-3xl font-extrabold tracking-tight text-zinc-950 sm:text-4xl">Set it up once</h2>
                        <p class="mt-3 text-zinc-600">Three steps, then your feeds keep your Instagram busy.</p>
                    </div>

                    <ol class="mx-auto grid max-w-5xl grid-cols-1 gap-7 md:grid-cols-3">
                        <li
                            v-for="(step, i) in steps"
                            :key="step.title"
                            class="relative flex flex-col rounded-2xl p-8"
                            :class="i === 1 ? 'border border-brand-500/50 bg-gradient-to-b from-brand-500/15 to-transparent text-zinc-950 shadow-glow' : 'border border-zinc-200 bg-white'"
                        >
                            <span
                                class="mb-6 flex h-9 w-9 items-center justify-center rounded-lg text-sm font-extrabold"
                                :class="i === 1 ? 'bg-brand-500 text-zinc-950' : 'bg-zinc-100 text-zinc-900'"
                            >
                                {{ i + 1 }}
                            </span>
                            <h3 class="text-lg font-bold text-zinc-950">{{ step.title }}</h3>
                            <p class="mt-2 text-sm leading-relaxed" :class="i === 1 ? 'text-zinc-700' : 'text-zinc-600'">{{ step.text }}</p>
                        </li>
                    </ol>

                    <div class="mt-12 text-center">
                        <Link
                            :href="$page.props.auth.user ? route('dashboard') : route('login')"
                            class="inline-flex items-center gap-2 rounded-xl bg-zinc-900 px-7 py-3.5 text-sm font-bold text-white transition-all hover:bg-zinc-800"
                        >
                            Get started <ArrowRight class="h-4 w-4" />
                        </Link>
                    </div>
                </div>
            </section>
        </main>

        <footer class="border-t border-zinc-200 bg-white py-10">
            <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-4 px-4 text-sm text-zinc-500 sm:flex-row sm:px-6 lg:px-8">
                <div class="flex items-center gap-2.5">
                    <AppLogo size="xs" />
                    <span class="font-display font-bold text-zinc-900">{{ $page.props.appName }}</span>
                    <span>© {{ new Date().getFullYear() }}</span>
                </div>
                <div class="flex items-center gap-6">
                    <a href="#features" class="transition-colors hover:text-zinc-900">Features</a>
                    <a href="#how" class="transition-colors hover:text-zinc-900">How it works</a>
                    <Link :href="route('legal.terms')" class="transition-colors hover:text-zinc-900">Terms</Link>
                    <Link :href="route('legal.privacy')" class="transition-colors hover:text-zinc-900">Privacy</Link>
                </div>
            </div>
        </footer>
    </div>
</template>
