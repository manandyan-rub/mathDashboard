<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import PlatformIcon from '@/Components/PlatformIcon.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { ref } from 'vue';

defineProps({
    accounts: Array,
    canRefreshTokens: Boolean,
    tiktokConfigured: Boolean,
    tiktokRedirectUri: String,
    tiktokImagePrefix: String,
});

const busy = ref(null);
function post(name, account) {
    busy.value = account.id;
    router.post(route(name, account.id), {}, { preserveScroll: true, onFinish: () => (busy.value = null) });
}

const connecting = ref(false);
function connectTikTok() {
    connecting.value = true;
    router.post(route('accounts.tiktok.connect'), {}, { onFinish: () => (connecting.value = false) });
}

// Instagram: the access token's expiry. TikTok: the access token renews
// itself daily, so what matters is the year-long login (refresh token).
function expiry(account) {
    const date = account.platform === 'tiktok' ? account.refresh_expires_at : account.token_expires_at;
    if (!date) return 'Unknown';
    const days = Math.round((new Date(date) - Date.now()) / 86400000);
    return days < 0 ? 'Expired' : `${days} day${days === 1 ? '' : 's'}`;
}

const privacyLabel = { PUBLIC_TO_EVERYONE: 'Everyone', MUTUAL_FOLLOW_FRIENDS: 'Friends', FOLLOWER_OF_CREATOR: 'Followers', SELF_ONLY: 'Only me' };
</script>

<template>
    <Head title="Accounts" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader title="Accounts" subtitle="Where posts are published: Instagram Business/Creator accounts and TikTok accounts.">
                <button type="button" class="btn-dark" :disabled="!tiktokConfigured || connecting" :title="tiktokConfigured ? '' : 'Set the TikTok app keys in .env first'" @click="connectTikTok">
                    <PlatformIcon platform="tiktok" class="h-4 w-4" /> {{ connecting ? 'Opening TikTok…' : 'Connect TikTok' }}
                </button>
                <Link :href="route('accounts.create')" class="btn-primary"><Plus class="h-4 w-4" /> Add Instagram</Link>
            </PageHeader>
        </template>

        <div class="space-y-6">
            <div v-if="!accounts.length" class="card p-10 text-center">
                <p class="text-zinc-600">No accounts connected.</p>
                <Link :href="route('accounts.create')" class="mt-3 inline-block text-brand-600 hover:underline">Connect an Instagram account</Link>
            </div>

            <div v-else class="card overflow-x-auto">
                <table class="min-w-full divide-y divide-zinc-200 text-sm">
                    <thead class="bg-zinc-50 text-left text-xs font-medium uppercase tracking-wide text-zinc-500">
                        <tr>
                            <th class="px-4 py-3">Account</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Login expires in</th>
                            <th class="px-4 py-3 text-right">Posts</th>
                            <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <tr v-for="account in accounts" :key="account.id">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <span
                                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border"
                                        :class="account.platform === 'tiktok' ? 'border-zinc-200 bg-zinc-100 text-zinc-900' : 'border-rose-200/70 bg-rose-50 text-rose-600'"
                                    >
                                        <PlatformIcon :platform="account.platform" class="h-4 w-4" />
                                    </span>
                                    <div class="min-w-0">
                                        <Link :href="route('accounts.edit', account.id)" class="font-medium text-zinc-900 hover:underline">{{ account.name }}</Link>
                                        <div class="text-xs text-zinc-500">
                                            {{ account.platform === 'tiktok' ? 'TikTok' : 'Instagram' }}<span v-if="account.username"> · @{{ account.username }}</span>
                                            <span v-if="account.platform === 'tiktok'"> · posts visible to: {{ privacyLabel[account.settings?.privacy_level] ?? 'Only me' }}</span>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3"><StatusBadge :status="account.active ? 'active' : 'off'" /></td>
                            <td class="px-4 py-3 text-zinc-600">{{ expiry(account) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ account.posts_count }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <div class="inline-flex gap-2">
                                    <button type="button" class="btn-secondary" :disabled="busy === account.id" @click="post('accounts.verify', account)">Test connection</button>
                                    <button
                                        v-if="account.platform === 'instagram' && canRefreshTokens"
                                        type="button"
                                        class="btn-secondary"
                                        :disabled="busy === account.id"
                                        @click="post('accounts.refresh-token', account)"
                                    >
                                        Extend token
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- TikTok setup help -->
            <section class="card p-6">
                <div class="flex items-center gap-3">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl border border-zinc-200 bg-zinc-100 text-zinc-900">
                        <PlatformIcon platform="tiktok" class="h-4 w-4" />
                    </span>
                    <div>
                        <h2 class="font-display text-base font-bold text-zinc-950">TikTok setup</h2>
                        <p class="text-xs" :class="tiktokConfigured ? 'text-emerald-700' : 'text-zinc-500'">
                            {{ tiktokConfigured ? 'App keys are set. Use “Connect TikTok” to sign in.' : 'One-time setup in the TikTok developer portal.' }}
                        </p>
                    </div>
                </div>
                <ol class="mt-4 list-decimal space-y-2 ps-5 text-sm text-zinc-600">
                    <li>Create an app at <span class="font-mono">developers.tiktok.com</span> and add <strong>Login Kit</strong> and the <strong>Content Posting API</strong> with <em>Direct Post</em> turned on.</li>
                    <li>Request the scopes <span class="font-mono">user.info.basic</span> and <span class="font-mono">video.publish</span>.</li>
                    <li>Add this redirect URI: <span class="break-all rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-xs text-zinc-800">{{ tiktokRedirectUri }}</span></li>
                    <li>
                        Under <strong>URL properties</strong> (and <em>Verify domains</em> in Content Posting API), verify the site root as a URL prefix:
                        <span class="break-all rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-xs text-zinc-800">{{ tiktokImagePrefix.replace(/storage\/posts\/$/, '') }}</span>.
                        Put the verification file TikTok gives you into <span class="font-mono">public/</span>. Use <span class="font-mono">/terms</span> and
                        <span class="font-mono">/privacy</span> as the Terms of Service and Privacy Policy URLs.
                    </li>
                    <li>Put <span class="font-mono">TIKTOK_CLIENT_KEY</span> and <span class="font-mono">TIKTOK_CLIENT_SECRET</span> in <span class="font-mono">.env</span> and restart the server and queue worker.</li>
                    <li>Open ArmSport at that address (not 127.0.0.1), sign in there, then click “Connect TikTok”.</li>
                </ol>
                <p class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                    Until TikTok approves (audits) your app, posts can only be private (“Only me”), and only the app's test users can connect.
                    The redirect URI and URL prefix use APP_URL, so they change if your ngrok address changes.
                </p>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
