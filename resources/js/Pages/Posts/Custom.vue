<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Field from '@/Components/Field.vue';
import PageHeader from '@/Components/PageHeader.vue';
import PlatformIcon from '@/Components/PlatformIcon.vue';
import Toggle from '@/Components/Toggle.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CheckCircle2, Clapperboard, Download, Film, Send, XCircle } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps({ accounts: Array, tools: Object });

const form = useForm({
    url: '',
    accounts: props.accounts.length === 1 ? [props.accounts[0].id] : [],
    caption: '',
    auto_publish: false,
    rights: false,
});

const toolsReady = computed(() => props.tools.yt_dlp && props.tools.ffmpeg);

const sourceHost = computed(() => {
    try {
        return new URL(form.url).hostname.replace(/^www\./, '');
    } catch {
        return null;
    }
});

const privacy = { PUBLIC_TO_EVERYONE: 'everyone', MUTUAL_FOLLOW_FRIENDS: 'friends', FOLLOWER_OF_CREATOR: 'followers', SELF_ONLY: 'only you' };

function toggle(id) {
    form.accounts = form.accounts.includes(id) ? form.accounts.filter((a) => a !== id) : [...form.accounts, id];
}

function submit() {
    form.post(route('posts.custom.store'));
}

const steps = [
    { icon: Download, title: 'Download', text: 'yt-dlp fetches the video from the page link (YouTube, TikTok, Instagram, X, Facebook, Vimeo and many more).' },
    { icon: Film, title: 'Convert', text: 'ffmpeg makes a vertical 1080×1920 MP4 with a blurred background, ready for Reels and TikTok. Up to 15 minutes.' },
    { icon: Send, title: 'Post & clean up', text: 'It waits in the queue (or posts right away). The video file is deleted once every account has it.' },
];
</script>

<template>
    <Head title="Custom Post" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader title="Custom Post" subtitle="Paste a video link. It's downloaded, converted and posted as an Instagram Reel or a TikTok video." />
        </template>

        <div class="grid gap-6 lg:grid-cols-5">
            <form class="card space-y-6 p-6 lg:col-span-3" @submit.prevent="submit">
                <div v-if="!toolsReady" class="rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-sm text-rose-800">
                    The server is missing
                    <strong v-if="!tools.yt_dlp">yt-dlp</strong><template v-if="!tools.yt_dlp && !tools.ffmpeg"> and </template><strong v-if="!tools.ffmpeg">ffmpeg</strong>.
                    Install them, or set <span class="font-mono">YT_DLP_PATH</span> / <span class="font-mono">FFMPEG_PATH</span> in <span class="font-mono">.env</span>.
                </div>

                <Field label="Video link" id="url" :error="form.errors.url" :hint="sourceHost ? `From ${sourceHost}` : 'The page of the video, e.g. a YouTube, TikTok or Instagram link.'">
                    <input id="url" v-model="form.url" type="url" class="input font-mono text-xs" placeholder="https://www.youtube.com/shorts/…" required autofocus />
                </Field>

                <fieldset>
                    <legend class="mb-1.5 text-xs font-semibold text-zinc-700">Post to</legend>
                    <div v-if="accounts.length" class="grid gap-2.5 sm:grid-cols-2">
                        <button
                            v-for="account in accounts"
                            :key="account.id"
                            type="button"
                            class="flex items-center gap-3 rounded-xl border p-3 text-left transition-all"
                            :class="form.accounts.includes(account.id) ? (account.platform === 'tiktok' ? 'border-zinc-900 bg-zinc-100' : 'border-rose-500 bg-rose-50/60') : 'border-zinc-200 bg-zinc-50 hover:border-zinc-400'"
                            :aria-pressed="form.accounts.includes(account.id)"
                            @click="toggle(account.id)"
                        >
                            <span
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border bg-white"
                                :class="account.platform === 'tiktok' ? 'border-zinc-200 text-zinc-900' : 'border-rose-200/70 text-rose-600'"
                            >
                                <PlatformIcon :platform="account.platform" class="h-4 w-4" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-bold text-zinc-900">{{ account.username ? '@' + account.username : account.name }}</span>
                                <span class="block text-xs text-zinc-500">
                                    {{ account.platform === 'tiktok' ? `TikTok video · visible to ${privacy[account.settings?.privacy_level] ?? 'only you'}` : 'Instagram Reel' }}
                                </span>
                            </span>
                            <CheckCircle2 v-if="form.accounts.includes(account.id)" class="h-4 w-4 shrink-0 text-zinc-900" />
                        </button>
                    </div>
                    <p v-else class="text-sm text-zinc-500">
                        No active accounts. <Link :href="route('accounts.index')" class="font-semibold text-brand-600 hover:underline">Connect one</Link> first.
                    </p>
                    <p v-if="form.errors.accounts" class="mt-1.5 text-xs text-rose-600">{{ form.errors.accounts }}</p>
                </fieldset>

                <Field label="Caption" id="caption" :error="form.errors.caption" hint="Used for every account you picked. Up to 2,200 characters; hashtags are fine.">
                    <textarea id="caption" v-model="form.caption" rows="6" class="input text-sm" maxlength="2200" required />
                    <span class="mt-1 block text-right text-[11px] tabular-nums text-zinc-400">{{ form.caption.length }} / 2200</span>
                </Field>

                <div class="space-y-3 rounded-xl border border-zinc-200/80 bg-zinc-50 p-4">
                    <Toggle v-model="form.auto_publish" label="Post as soon as it's ready" hint="Off: it waits in the Post Queue so you can watch it and approve it first." />
                </div>

                <label class="flex items-start gap-3">
                    <input v-model="form.rights" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-900" />
                    <span class="text-xs leading-relaxed text-zinc-600">
                        I own this video or have permission to repost it. Reposting other people's videos without permission can break copyright and get the account restricted.
                    </span>
                </label>
                <p v-if="form.errors.rights" class="-mt-4 text-xs text-rose-600">{{ form.errors.rights }}</p>

                <div class="flex flex-wrap items-center gap-3 border-t border-zinc-100 pt-5">
                    <button type="submit" class="btn-primary" :disabled="form.processing || !toolsReady || !accounts.length">
                        <Clapperboard class="h-4 w-4" />
                        {{ form.processing ? 'Starting…' : form.auto_publish ? 'Download and post' : 'Download for review' }}
                    </button>
                    <span class="text-xs text-zinc-500">Downloading and converting runs in the background; you can leave this page.</span>
                </div>
            </form>

            <aside class="space-y-4 lg:col-span-2">
                <div class="card p-6">
                    <h3 class="font-display text-base font-bold text-zinc-950">How it works</h3>
                    <ol class="mt-4 space-y-4">
                        <li v-for="(step, i) in steps" :key="step.title" class="flex gap-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-zinc-700">
                                <component :is="step.icon" class="h-4 w-4" />
                            </span>
                            <span>
                                <span class="block text-sm font-semibold text-zinc-900">{{ i + 1 }}. {{ step.title }}</span>
                                <span class="block text-xs leading-relaxed text-zinc-500">{{ step.text }}</span>
                            </span>
                        </li>
                    </ol>
                </div>
                <div class="card space-y-2 p-5 text-xs text-zinc-600">
                    <p class="eyebrow">On the server</p>
                    <p class="flex items-center gap-2">
                        <component :is="tools.yt_dlp ? CheckCircle2 : XCircle" class="h-4 w-4" :class="tools.yt_dlp ? 'text-emerald-600' : 'text-rose-600'" /> yt-dlp
                    </p>
                    <p class="flex items-center gap-2">
                        <component :is="tools.ffmpeg ? CheckCircle2 : XCircle" class="h-4 w-4" :class="tools.ffmpeg ? 'text-emerald-600' : 'text-rose-600'" /> ffmpeg
                    </p>
                    <p class="pt-1 text-zinc-500">The queue worker must be running (<span class="font-mono">php artisan queue:work</span>).</p>
                </div>
            </aside>
        </div>
    </AuthenticatedLayout>
</template>
