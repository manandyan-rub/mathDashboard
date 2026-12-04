<script setup>
import { confirmDialog } from '@/lib/confirm';
import { platform as platformMeta } from '@/lib/platforms';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Field from '@/Components/Field.vue';
import PageHeader from '@/Components/PageHeader.vue';
import PlatformIcon from '@/Components/PlatformIcon.vue';
import Toggle from '@/Components/Toggle.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ account: Object, platform: { type: String, default: 'instagram' }, privacyLabels: Object });

const meta = computed(() => platformMeta(props.platform));
const platformName = computed(() => meta.value.label);
const is = (name) => props.platform === name;

const form = useForm({
    platform: props.platform,
    name: props.account?.name ?? '',
    ig_user_id: props.account?.ig_user_id ?? '',
    username: props.account?.username ?? '',
    access_token: '',
    brand: props.account?.brand ?? '',
    token_expires_at: props.account?.token_expires_at?.slice(0, 10) ?? '',
    active: props.account?.active ?? true,
    // TikTok
    privacy_level: props.account?.settings?.privacy_level ?? 'SELF_ONLY',
    disable_comment: props.account?.settings?.disable_comment ?? false,
    auto_add_music: props.account?.settings?.auto_add_music ?? true,
    // Telegram
    silent: props.account?.settings?.silent ?? false,
    // Bluesky
    pds: props.account?.settings?.pds ?? '',
    lang: props.account?.settings?.lang ?? '',
    // X
    strip_links: props.account?.settings?.strip_links ?? true,
});

// TikTok only allows the privacy options it returned for this creator.
const privacyOptions = computed(() => {
    const allowed = props.account?.settings?.privacy_options ?? [];
    return (allowed.length ? allowed : ['SELF_ONLY']).map((value) => ({ value, label: props.privacyLabels?.[value] ?? value }));
});

const title = computed(() => {
    if (props.account) return props.account.name;
    return { facebook: 'Add Facebook Page', telegram: 'Add Telegram channel', bluesky: 'Add Bluesky account', threads: 'Add Threads profile' }[props.platform] ?? 'Add Instagram account';
});

function submit() {
    if (props.account) {
        form.put(route('accounts.update', props.account.id));
    } else {
        form.post(route('accounts.store'));
    }
}

function reconnect() {
    router.post(route(is('x') ? 'accounts.x.connect' : 'accounts.tiktok.connect'));
}

async function destroy() {
    const ok = await confirmDialog({
        title: `Remove ${props.account.name}?`,
        message: `Its rules and its posts in this app are deleted too. Posts already on ${platformName.value} stay there.`,
        confirmLabel: 'Remove account',
    });
    if (ok) router.delete(route('accounts.destroy', props.account.id));
}
</script>

<template>
    <Head :title="title" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader :title="title" :subtitle="account ? `${platformName}${account.username ? ' · ' + (is('telegram') || is('facebook') ? '' : '@') + account.username : ''}` : null">
                <button v-if="is('tiktok') || is('x')" type="button" class="btn-secondary" @click="reconnect">
                    <PlatformIcon :platform="platform" class="h-4 w-4" /> Reconnect {{ platformName }}
                </button>
            </PageHeader>
        </template>

        <div class="grid gap-6 lg:grid-cols-5">
            <form class="card space-y-5 p-6 lg:col-span-3" @submit.prevent="submit">
                <div class="flex items-center gap-3 rounded-xl border border-zinc-200/80 bg-zinc-50 p-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border" :class="meta.tone">
                        <PlatformIcon :platform="platform" class="h-4 w-4" />
                    </span>
                    <p class="text-xs text-zinc-600">
                        <strong class="text-zinc-900">{{ platformName }}</strong>
                        <template v-if="meta.limit"> · posts are fitted to {{ meta.limit }}</template>
                        <template v-if="!meta.video"> · photo posts only for now</template>
                    </p>
                </div>

                <Field label="Name" id="name" :error="form.errors.name" hint="Only shown in this app.">
                    <input id="name" v-model="form.name" type="text" class="input" required />
                </Field>

                <Field label="Brand on images" id="brand" :error="form.errors.brand" hint="Shown on every image in the layout's brand spot. Leave empty to use the account's name.">
                    <input id="brand" v-model="form.brand" type="text" class="input" maxlength="40" placeholder="(the account's name)" />
                </Field>

                <!-- TikTok -->
                <template v-if="is('tiktok')">
                    <Field label="Who can see the posts" id="privacy_level" :error="form.errors.privacy_level" hint="TikTok decides which options this account may use. Unaudited apps can only post privately.">
                        <select id="privacy_level" v-model="form.privacy_level" class="input">
                            <option v-for="option in privacyOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                    </Field>
                    <div class="space-y-3 rounded-xl border border-zinc-200/80 bg-zinc-50 p-4">
                        <Toggle v-model="form.auto_add_music" label="Add music automatically" hint="TikTok picks a recommended sound for photo posts." />
                        <Toggle v-model="form.disable_comment" label="Turn off comments" />
                    </div>
                </template>

                <!-- X -->
                <template v-else-if="is('x')">
                    <div class="rounded-xl border border-zinc-200/80 bg-zinc-50 p-4">
                        <Toggle v-model="form.strip_links" label="Leave links out of X posts" hint="X charges much more for a post with a link (about $0.20 instead of $0.015). The article link from the caption is removed." />
                    </div>
                </template>

                <!-- Facebook -->
                <template v-else-if="is('facebook')">
                    <Field label="Page ID" id="ig_user_id" :error="form.errors.ig_user_id" hint="The Page's number, from me/accounts in the Graph API Explorer or the Page's About → Page transparency.">
                        <input id="ig_user_id" v-model="form.ig_user_id" type="text" inputmode="numeric" class="input font-mono" required />
                    </Field>
                    <Field label="Page access token" id="access_token" :error="form.errors.access_token" :hint="account ? 'Leave empty to keep the current token.' : 'A Page token (not a user token) with pages_manage_posts.'">
                        <textarea id="access_token" v-model="form.access_token" rows="3" class="input font-mono text-xs" :required="!account" autocomplete="off" />
                    </Field>
                </template>

                <!-- Threads -->
                <template v-else-if="is('threads')">
                    <Field label="Threads access token" id="access_token" :error="form.errors.access_token" :hint="account ? 'Leave empty to keep the current token.' : 'A long-lived token with threads_basic and threads_content_publish. The profile is found from it.'">
                        <textarea id="access_token" v-model="form.access_token" rows="3" class="input font-mono text-xs" :required="!account" autocomplete="off" />
                    </Field>
                    <Field label="Token expires on" id="token_expires_at" :error="form.errors.token_expires_at" hint="Optional. Long-lived tokens last 60 days; the app extends them before they run out.">
                        <input id="token_expires_at" v-model="form.token_expires_at" type="date" class="input w-auto" />
                    </Field>
                </template>

                <!-- Telegram -->
                <template v-else-if="is('telegram')">
                    <Field label="Bot token" id="access_token" :error="form.errors.access_token" :hint="account ? 'Leave empty to keep the current token.' : 'From @BotFather, like 123456789:AA…'">
                        <input id="access_token" v-model="form.access_token" type="password" class="input font-mono text-xs" :required="!account" autocomplete="off" />
                    </Field>
                    <Field label="Channel or group" id="ig_user_id" :error="form.errors.ig_user_id" hint="@channelname for public channels, or the numeric ID (like -1001234567890) for private ones.">
                        <input id="ig_user_id" v-model="form.ig_user_id" type="text" class="input font-mono" placeholder="@mychannel" required />
                    </Field>
                    <div class="rounded-xl border border-zinc-200/80 bg-zinc-50 p-4">
                        <Toggle v-model="form.silent" label="Post silently" hint="Subscribers get the post without a notification sound." />
                    </div>
                </template>

                <!-- Bluesky -->
                <template v-else-if="is('bluesky')">
                    <Field label="Handle" id="username" :error="form.errors.username" hint="The full handle, like yourname.bsky.social or your own domain.">
                        <input id="username" v-model="form.username" type="text" class="input font-mono" placeholder="yourname.bsky.social" required />
                    </Field>
                    <Field label="App password" id="access_token" :error="form.errors.access_token" :hint="account ? 'Leave empty to keep the current one.' : 'Make one in Bluesky: Settings → Privacy and security → App passwords. Never your main password.'">
                        <input id="access_token" v-model="form.access_token" type="password" class="input font-mono" :required="!account" autocomplete="off" placeholder="xxxx-xxxx-xxxx-xxxx" />
                    </Field>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <Field label="Post language" id="lang" :error="form.errors.lang" hint="Optional, like hy, en or ru. Helps Bluesky's language feeds.">
                            <input id="lang" v-model="form.lang" type="text" class="input font-mono" maxlength="3" />
                        </Field>
                        <Field label="Server" id="pds" :error="form.errors.pds" hint="Only for self-hosted accounts. Default: https://bsky.social">
                            <input id="pds" v-model="form.pds" type="url" class="input font-mono text-xs" placeholder="https://bsky.social" />
                        </Field>
                    </div>
                </template>

                <!-- Instagram -->
                <template v-else>
                    <Field label="Instagram account ID" id="ig_user_id" :error="form.errors.ig_user_id" hint="The professional account ID, e.g. 17841400000000000 — not the @username.">
                        <input id="ig_user_id" v-model="form.ig_user_id" type="text" inputmode="numeric" class="input font-mono" required />
                    </Field>

                    <Field
                        label="Access token"
                        id="access_token"
                        :error="form.errors.access_token"
                        :hint="account ? 'Leave empty to keep the current token.' : 'Needs instagram_basic and instagram_content_publish permissions.'"
                    >
                        <textarea id="access_token" v-model="form.access_token" rows="3" class="input font-mono text-xs" :required="!account" autocomplete="off" />
                    </Field>

                    <Field label="Token expires on" id="token_expires_at" :error="form.errors.token_expires_at" hint="Optional. Used to warn you and to extend it in time.">
                        <input id="token_expires_at" v-model="form.token_expires_at" type="date" class="input w-auto" />
                    </Field>
                </template>

                <Toggle v-model="form.active" label="Active" hint="Inactive accounts never get posts." />

                <div class="flex flex-wrap items-center gap-3 border-t border-zinc-100 pt-5">
                    <button type="submit" class="btn-primary" :disabled="form.processing">{{ account ? 'Save and test' : 'Add and test' }}</button>
                    <button v-if="account" type="button" class="btn-danger ms-auto" @click="destroy">Remove</button>
                </div>
            </form>

            <aside class="card space-y-3 p-6 text-sm text-zinc-600 lg:col-span-2">
                <template v-if="is('tiktok')">
                    <h3 class="font-semibold text-zinc-900">How TikTok posts work</h3>
                    <ul class="list-disc space-y-2 ps-5">
                        <li>Every post is published as a TikTok <strong>photo post</strong>: a single image or a swipeable carousel, the same slides as on Instagram.</li>
                        <li>The first slide's title becomes the TikTok title (90 characters); the caption becomes the description.</li>
                        <li>TikTok downloads the images from your app's public address, which must be verified in the developer portal.</li>
                        <li>The sign-in renews itself every day and lasts a year. Use “Reconnect TikTok” if it stops working.</li>
                        <li>TikTok doesn't let apps delete posts; delete them in the TikTok app.</li>
                    </ul>
                </template>

                <template v-else-if="is('x')">
                    <h3 class="font-semibold text-zinc-900">How X posts work</h3>
                    <ul class="list-disc space-y-2 ps-5">
                        <li>Up to <strong>4 images</strong> per post — the first 4 slides — or one video.</li>
                        <li>The caption is shortened to <strong>280 characters</strong> at a word boundary; hashtags that don't fit are dropped.</li>
                        <li>X charges your developer account for every post (pay-per-use credits). Check the X Developer Console for prices and your balance.</li>
                        <li>The login renews itself when posting. Use “Reconnect X” if it stops working.</li>
                    </ul>
                </template>

                <template v-else-if="is('facebook')">
                    <h3 class="font-semibold text-zinc-900">Where to get these</h3>
                    <ol class="list-decimal space-y-2 ps-5">
                        <li>Create an app at <span class="font-mono">developers.facebook.com</span> (the same one as for Instagram works) and add Facebook Login for Business.</li>
                        <li>In the Graph API Explorer, pick your app, get a <strong>User token</strong> with <span class="font-mono">pages_show_list</span>, <span class="font-mono">pages_manage_posts</span>, <span class="font-mono">pages_read_engagement</span> (and <span class="font-mono">publish_video</span> for videos).</li>
                        <li>Make it long-lived with the Access Token Debugger (“Extend Access Token”), then query <span class="font-mono">me/accounts</span>.</li>
                        <li>Copy the Page's <span class="font-mono">id</span> and <span class="font-mono">access_token</span> here. A Page token made from a long-lived user token doesn't expire.</li>
                    </ol>
                    <p>Photo slides become one post with all images; videos are posted as Page videos. Facebook downloads them from your app's public address.</p>
                </template>

                <template v-else-if="is('threads')">
                    <h3 class="font-semibold text-zinc-900">Where to get the token</h3>
                    <ol class="list-decimal space-y-2 ps-5">
                        <li>At <span class="font-mono">developers.facebook.com</span>, create an app with the <strong>Access the Threads API</strong> use case.</li>
                        <li>Add the permissions <span class="font-mono">threads_basic</span>, <span class="font-mono">threads_content_publish</span> (and <span class="font-mono">threads_delete</span> to delete posts from the app).</li>
                        <li>Add your Threads profile as a <strong>Threads tester</strong> (App roles) and accept the invite in Threads → Settings → Account → Website permissions.</li>
                        <li>Use the <strong>User Token Generator</strong> in the use case settings to make a long-lived token and paste it here.</li>
                    </ol>
                    <p>Text is fitted to 500 characters with one hashtag (Threads uses it as the post's topic). Carousels take up to 20 images. Threads downloads them from your app's public address.</p>
                </template>

                <template v-else-if="is('telegram')">
                    <h3 class="font-semibold text-zinc-900">Set up a bot</h3>
                    <ol class="list-decimal space-y-2 ps-5">
                        <li>In Telegram, open <span class="font-mono">@BotFather</span>, send <span class="font-mono">/newbot</span> and copy the token.</li>
                        <li>Add the bot to your channel as an <strong>administrator</strong> with permission to post messages (and delete them, to delete from the app).</li>
                        <li>Enter the channel's @name. A private channel has no @name: use its numeric ID, which starts with <span class="font-mono">-100</span> (it shows in the address bar when you open the channel at <span class="font-mono">web.telegram.org</span>).</li>
                    </ol>
                    <p>Slides are sent as an album of up to 10 photos with the caption under the first; captions are fitted to 1024 characters. The app sends the files itself, so Telegram works without a public address.</p>
                </template>

                <template v-else-if="is('bluesky')">
                    <h3 class="font-semibold text-zinc-900">How Bluesky posts work</h3>
                    <ul class="list-disc space-y-2 ps-5">
                        <li>Sign in with an <strong>app password</strong>, which you can revoke any time. No developer account is needed.</li>
                        <li>Up to <strong>4 images</strong> per post — the first 4 slides — and the text is fitted to <strong>300 characters</strong>. Links and hashtags stay clickable.</li>
                        <li>Video posts aren't supported yet; video posts skip Bluesky accounts.</li>
                        <li>The app sends the images itself, so Bluesky works without a public address.</li>
                    </ul>
                </template>

                <template v-else>
                    <h3 class="font-semibold text-zinc-900">Where to get these</h3>
                    <ol class="list-decimal space-y-2 ps-5">
                        <li>Switch the Instagram account to <strong>Business</strong> or <strong>Creator</strong> and link it to a Facebook Page.</li>
                        <li>Create an app at <span class="font-mono">developers.facebook.com</span> and add the Instagram Graph API.</li>
                        <li>In the Graph API Explorer, generate a token with <span class="font-mono">instagram_basic</span>, <span class="font-mono">instagram_content_publish</span> and <span class="font-mono">pages_show_list</span>.</li>
                        <li>Query <span class="font-mono">me/accounts?fields=instagram_business_account</span> — that ID goes above.</li>
                    </ol>
                    <p>Explorer tokens last about an hour. Set <span class="font-mono">FACEBOOK_APP_ID</span> and <span class="font-mono">FACEBOOK_APP_SECRET</span> in <span class="font-mono">.env</span> and use “Extend token” to get a 60-day one.</p>
                </template>
            </aside>
        </div>
    </AuthenticatedLayout>
</template>
