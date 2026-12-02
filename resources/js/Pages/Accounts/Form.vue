<script setup>
import { confirmDialog } from '@/lib/confirm';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Field from '@/Components/Field.vue';
import PageHeader from '@/Components/PageHeader.vue';
import PlatformIcon from '@/Components/PlatformIcon.vue';
import Toggle from '@/Components/Toggle.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ account: Object, privacyLabels: Object });

const isTikTok = computed(() => props.account?.platform === 'tiktok');
const platformName = computed(() => (isTikTok.value ? 'TikTok' : 'Instagram'));

const form = useForm({
    name: props.account?.name ?? '',
    ig_user_id: props.account?.ig_user_id ?? '',
    access_token: '',
    brand: props.account?.brand ?? '',
    token_expires_at: props.account?.token_expires_at?.slice(0, 10) ?? '',
    active: props.account?.active ?? true,
    // TikTok
    privacy_level: props.account?.settings?.privacy_level ?? 'SELF_ONLY',
    disable_comment: props.account?.settings?.disable_comment ?? false,
    auto_add_music: props.account?.settings?.auto_add_music ?? true,
});

// TikTok only allows the privacy options it returned for this creator.
const privacyOptions = computed(() => {
    const allowed = props.account?.settings?.privacy_options ?? [];
    return (allowed.length ? allowed : ['SELF_ONLY']).map((value) => ({ value, label: props.privacyLabels?.[value] ?? value }));
});

function submit() {
    if (props.account) {
        form.put(route('accounts.update', props.account.id));
    } else {
        form.post(route('accounts.store'));
    }
}

function reconnect() {
    router.post(route('accounts.tiktok.connect'));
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
    <Head :title="account ? account.name : 'Add account'" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader :title="account ? account.name : 'Add Instagram account'" :subtitle="account ? `${platformName}${account.username ? ' · @' + account.username : ''}` : null">
                <button v-if="isTikTok" type="button" class="btn-secondary" @click="reconnect">
                    <PlatformIcon platform="tiktok" class="h-4 w-4" /> Reconnect TikTok
                </button>
            </PageHeader>
        </template>

        <div class="grid gap-6 lg:grid-cols-5">
            <form class="card space-y-5 p-6 lg:col-span-3" @submit.prevent="submit">
                <Field label="Name" id="name" :error="form.errors.name" hint="Only shown in this app.">
                    <input id="name" v-model="form.name" type="text" class="input" required />
                </Field>

                <Field label="Brand on images" id="brand" :error="form.errors.brand" hint="Shown on every image in the layout's brand spot. Leave empty to use the account's @username.">
                    <input id="brand" v-model="form.brand" type="text" class="input" maxlength="40" placeholder="(your @username)" />
                </Field>

                <!-- TikTok -->
                <template v-if="isTikTok">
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

            <aside v-if="isTikTok" class="card space-y-3 p-6 text-sm text-zinc-600 lg:col-span-2">
                <h3 class="font-semibold text-zinc-900">How TikTok posts work</h3>
                <ul class="list-disc space-y-2 ps-5">
                    <li>Every post is published as a TikTok <strong>photo post</strong>: a single image or a swipeable carousel, the same slides as on Instagram.</li>
                    <li>The first slide's title becomes the TikTok title (90 characters); the caption becomes the description.</li>
                    <li>TikTok downloads the images from your app's public address, which must be verified in the developer portal.</li>
                    <li>The sign-in renews itself every day and lasts a year. Use “Reconnect TikTok” if it stops working.</li>
                    <li>TikTok doesn't let apps delete posts; delete them in the TikTok app.</li>
                </ul>
            </aside>
            <aside v-else class="card space-y-3 p-6 text-sm text-zinc-600 lg:col-span-2">
                <h3 class="font-semibold text-zinc-900">Where to get these</h3>
                <ol class="list-decimal space-y-2 ps-5">
                    <li>Switch the Instagram account to <strong>Business</strong> or <strong>Creator</strong> and link it to a Facebook Page.</li>
                    <li>Create an app at <span class="font-mono">developers.facebook.com</span> and add the Instagram Graph API.</li>
                    <li>In the Graph API Explorer, generate a token with <span class="font-mono">instagram_basic</span>, <span class="font-mono">instagram_content_publish</span> and <span class="font-mono">pages_show_list</span>.</li>
                    <li>Query <span class="font-mono">me/accounts?fields=instagram_business_account</span> — that ID goes above.</li>
                </ol>
                <p>Explorer tokens last about an hour. Set <span class="font-mono">FACEBOOK_APP_ID</span> and <span class="font-mono">FACEBOOK_APP_SECRET</span> in <span class="font-mono">.env</span> and use “Extend token” to get a 60-day one.</p>
            </aside>
        </div>
    </AuthenticatedLayout>
</template>
