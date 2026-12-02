<script setup>
/**
 * TikTok's Direct Post rules (content-sharing guidelines): before every post
 * the user sees who it posts as, chooses the privacy (no default), chooses
 * which interactions to allow (all off by default), can disclose commercial
 * content, and sees the consent text.
 */
import PlatformIcon from '@/Components/PlatformIcon.vue';
import { router } from '@inertiajs/vue3';
import { Info, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps({ post: { type: Object, default: null } });
const emit = defineEmits(['close']);

const PRIVACY_LABELS = {
    PUBLIC_TO_EVERYONE: 'Everyone',
    MUTUAL_FOLLOW_FRIENDS: 'Friends',
    FOLLOWER_OF_CREATOR: 'Followers',
    SELF_ONLY: 'Only me',
};

const info = ref(null);
const loadError = ref(null);
const loading = ref(false);
const posting = ref(false);
const serverError = ref(null);

const previewBroken = ref(false);
const caption = ref('');
const privacy = ref('');
const allow = ref({ comment: false, duet: false, stitch: false });
const disclose = ref(false);
const yourBrand = ref(false);
const brandedContent = ref(false);

const isVideo = computed(() => props.post?.media_type === 'video');
const kind = computed(() => (isVideo.value ? 'video' : 'photo'));
const maxCaption = computed(() => (isVideo.value ? 2200 : 4000));

watch(
    () => props.post,
    async (post) => {
        if (!post) return;
        info.value = null;
        loadError.value = null;
        serverError.value = null;
        previewBroken.value = false;
        caption.value = post.caption ?? '';
        privacy.value = '';
        allow.value = { comment: false, duet: false, stitch: false };
        disclose.value = false;
        yourBrand.value = false;
        brandedContent.value = false;
        loading.value = true;
        try {
            const response = await fetch(route('posts.tiktok', post.id), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(data.message || `TikTok could not be reached (${response.status}).`);
            info.value = data;
        } catch (e) {
            loadError.value = e.message;
        } finally {
            loading.value = false;
        }
    },
    { immediate: true },
);

// Branded content can't be private.
watch(brandedContent, (on) => {
    if (on && privacy.value === 'SELF_ONLY') privacy.value = '';
});
watch(disclose, (on) => {
    if (!on) {
        yourBrand.value = false;
        brandedContent.value = false;
    }
});

const tooLong = computed(() => {
    const max = info.value?.max_video_post_duration_sec;
    return isVideo.value && max && info.value?.duration && info.value.duration > max ? max : null;
});

const discloseIncomplete = computed(() => disclose.value && !yourBrand.value && !brandedContent.value);

const label = computed(() => {
    if (!disclose.value) return null;
    if (brandedContent.value) return `Your ${kind.value} will be labeled “Paid partnership”`;
    if (yourBrand.value) return `Your ${kind.value} will be labeled “Promotional content”`;
    return null;
});

const blocker = computed(() => {
    if (!info.value) return 'Loading…';
    if (tooLong.value) return `TikTok allows videos up to ${tooLong.value} seconds for this account.`;
    if (!privacy.value) return 'Choose who can view this post.';
    if (discloseIncomplete.value) return 'You need to indicate if your content promotes yourself, a third party, or both.';
    if (!caption.value.trim()) return 'Write a caption.';
    return null;
});

function publish() {
    if (blocker.value) return;
    posting.value = true;
    serverError.value = null;
    router.post(
        route('posts.publish', props.post.id),
        {
            caption: caption.value,
            tiktok: {
                privacy_level: privacy.value,
                allow_comment: allow.value.comment,
                allow_duet: isVideo.value && allow.value.duet,
                allow_stitch: isVideo.value && allow.value.stitch,
                disclose: disclose.value,
                brand_organic_toggle: yourBrand.value,
                brand_content_toggle: brandedContent.value,
            },
        },
        {
            preserveScroll: true,
            onSuccess: (page) => {
                if (page.props.flash?.error) serverError.value = page.props.flash.error;
                else emit('close');
            },
            onError: (errors) => (serverError.value = Object.values(errors)[0]),
            onFinish: () => (posting.value = false),
        },
    );
}
</script>

<template>
    <Teleport to="body">
        <div v-if="post" class="fixed inset-0 z-50 flex items-end justify-center bg-zinc-950/50 p-0 sm:items-center sm:p-4" @click.self="emit('close')">
            <div class="flex max-h-[95vh] w-full max-w-2xl flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl" role="dialog" aria-modal="true" aria-labelledby="tiktok-publish-title">
                <!-- Header -->
                <div class="flex items-center gap-3 border-b border-zinc-100 px-5 py-4">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-zinc-900 text-white"><PlatformIcon platform="tiktok" class="h-4 w-4" /></span>
                    <div class="min-w-0 flex-1">
                        <h2 id="tiktok-publish-title" class="font-display text-base font-bold text-zinc-950">Post to TikTok</h2>
                        <p class="text-xs text-zinc-500">Review the {{ kind }} and choose how it is shared.</p>
                    </div>
                    <button type="button" class="rounded-lg p-2 text-zinc-400 hover:bg-zinc-100 hover:text-zinc-900" aria-label="Close" @click="emit('close')"><X class="h-4 w-4" /></button>
                </div>

                <div class="flex-1 overflow-y-auto px-5 py-5">
                    <p v-if="loading" class="rounded-xl bg-zinc-50 p-4 text-sm text-zinc-500">Checking your TikTok account…</p>
                    <div v-else-if="loadError" class="rounded-xl bg-rose-50 p-4 text-sm text-rose-700">
                        <p class="font-semibold">TikTok can't take a post from this account right now.</p>
                        <p class="mt-1">{{ loadError }}</p>
                    </div>

                    <div v-else-if="info" class="grid gap-6 sm:grid-cols-[180px_1fr]">
                        <!-- Preview -->
                        <div class="space-y-2">
                            <div v-if="previewBroken" class="flex aspect-[4/5] w-full items-center justify-center rounded-xl bg-zinc-100 p-3 text-center text-xs text-zinc-500">No preview</div>
                            <video v-else-if="isVideo && post.video_url" :src="post.video_url" controls playsinline class="aspect-[9/16] w-full rounded-xl bg-black object-contain" @error="previewBroken = true" />
                            <img v-else-if="post.image_urls?.length" :src="post.image_urls[0]" alt="" class="aspect-[4/5] w-full rounded-xl object-cover" @error="previewBroken = true" />
                            <p v-if="!isVideo && post.image_urls?.length > 1" class="text-center text-[11px] text-zinc-500">{{ post.image_urls.length }} photos</p>
                        </div>

                        <div class="space-y-5">
                            <!-- Creator -->
                            <div class="flex items-center gap-3 rounded-xl border border-zinc-200 p-3">
                                <img v-if="info.creator_avatar_url" :src="info.creator_avatar_url" alt="" class="h-10 w-10 rounded-full object-cover" referrerpolicy="no-referrer" />
                                <span v-else class="flex h-10 w-10 items-center justify-center rounded-full bg-zinc-100 text-sm font-bold text-zinc-600">{{ (info.creator_nickname ?? '?').slice(0, 1) }}</span>
                                <div class="min-w-0">
                                    <p class="text-xs text-zinc-500">Posting to</p>
                                    <p class="truncate text-sm font-bold text-zinc-950">{{ info.creator_nickname }} <span class="font-normal text-zinc-500">@{{ info.creator_username }}</span></p>
                                </div>
                            </div>

                            <p v-if="tooLong" class="rounded-xl bg-rose-50 p-3 text-xs text-rose-700">This video is {{ Math.round(info.duration) }} seconds; TikTok allows up to {{ tooLong }} seconds for this account.</p>

                            <!-- Caption -->
                            <div>
                                <label for="tt-caption" class="mb-1.5 block text-xs font-semibold text-zinc-700">{{ isVideo ? 'Caption' : 'Description' }}</label>
                                <textarea id="tt-caption" v-model="caption" rows="4" class="input text-sm" :maxlength="maxCaption" />
                                <p class="mt-1 text-right text-[11px] text-zinc-400">{{ caption.length }} / {{ maxCaption }}</p>
                            </div>

                            <!-- Privacy: no default -->
                            <div>
                                <label for="tt-privacy" class="mb-1.5 block text-xs font-semibold text-zinc-700">Who can view this {{ kind }}</label>
                                <select id="tt-privacy" v-model="privacy" class="input py-2 text-sm" :class="!privacy && 'text-zinc-400'">
                                    <option value="" disabled>Select…</option>
                                    <option
                                        v-for="option in info.privacy_level_options"
                                        :key="option"
                                        :value="option"
                                        :disabled="brandedContent && option === 'SELF_ONLY'"
                                        :title="brandedContent && option === 'SELF_ONLY' ? 'Branded content visibility cannot be set to private.' : null"
                                        class="text-zinc-900"
                                    >
                                        {{ PRIVACY_LABELS[option] ?? option }}{{ brandedContent && option === 'SELF_ONLY' ? ' (not for branded content)' : '' }}
                                    </option>
                                </select>
                            </div>

                            <!-- Interactions: all off by default -->
                            <div>
                                <p class="mb-1.5 text-xs font-semibold text-zinc-700">Allow users to</p>
                                <div class="flex flex-wrap gap-x-5 gap-y-2">
                                    <label class="flex items-center gap-2 text-sm" :class="info.comment_disabled && 'cursor-not-allowed text-zinc-400'" :title="info.comment_disabled ? 'Turned off in your TikTok settings' : null">
                                        <input v-model="allow.comment" type="checkbox" :disabled="info.comment_disabled" class="h-4 w-4 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-900 disabled:opacity-40" />
                                        Comment
                                    </label>
                                    <template v-if="isVideo">
                                        <label class="flex items-center gap-2 text-sm" :class="info.duet_disabled && 'cursor-not-allowed text-zinc-400'" :title="info.duet_disabled ? 'Turned off in your TikTok settings' : null">
                                            <input v-model="allow.duet" type="checkbox" :disabled="info.duet_disabled" class="h-4 w-4 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-900 disabled:opacity-40" />
                                            Duet
                                        </label>
                                        <label class="flex items-center gap-2 text-sm" :class="info.stitch_disabled && 'cursor-not-allowed text-zinc-400'" :title="info.stitch_disabled ? 'Turned off in your TikTok settings' : null">
                                            <input v-model="allow.stitch" type="checkbox" :disabled="info.stitch_disabled" class="h-4 w-4 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-900 disabled:opacity-40" />
                                            Stitch
                                        </label>
                                    </template>
                                </div>
                            </div>

                            <!-- Commercial content disclosure -->
                            <div class="space-y-3 rounded-xl border border-zinc-200 p-3">
                                <label class="flex cursor-pointer items-start justify-between gap-4">
                                    <span>
                                        <span class="block text-sm font-semibold text-zinc-900">Disclose commercial content</span>
                                        <span class="mt-0.5 block text-xs text-zinc-500">Turn on if this {{ kind }} promotes yourself, a brand, product or service.</span>
                                    </span>
                                    <span class="relative mt-0.5 inline-flex shrink-0 items-center">
                                        <input v-model="disclose" type="checkbox" class="peer sr-only" role="switch" />
                                        <span class="h-5 w-10 rounded-full bg-zinc-200 transition-colors after:absolute after:left-[2px] after:top-[2px] after:h-4 after:w-4 after:rounded-full after:bg-white after:transition-all peer-checked:bg-zinc-900 peer-checked:after:translate-x-5" />
                                    </span>
                                </label>

                                <template v-if="disclose">
                                    <label class="flex items-start gap-2.5 text-sm">
                                        <input v-model="yourBrand" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-900" />
                                        <span><span class="font-semibold text-zinc-900">Your brand</span><span class="block text-xs text-zinc-500">You are promoting yourself or your own business.</span></span>
                                    </label>
                                    <label class="flex items-start gap-2.5 text-sm">
                                        <input v-model="brandedContent" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-900" />
                                        <span><span class="font-semibold text-zinc-900">Branded content</span><span class="block text-xs text-zinc-500">You are promoting another brand or a third party.</span></span>
                                    </label>
                                    <p v-if="label" class="flex items-center gap-1.5 rounded-lg bg-zinc-50 px-2.5 py-2 text-xs font-semibold text-zinc-700"><Info class="h-3.5 w-3.5" /> {{ label }}</p>
                                    <p v-if="discloseIncomplete" class="text-xs text-amber-700">You need to indicate if your content promotes yourself, a third party, or both.</p>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer: consent + publish -->
                <div class="space-y-3 border-t border-zinc-100 bg-zinc-50/60 px-5 py-4">
                    <p v-if="serverError" class="rounded-xl bg-rose-50 p-2.5 text-xs text-rose-700">{{ serverError }}</p>
                    <p v-if="info" class="text-xs text-zinc-600">
                        By posting, you agree to TikTok's
                        <template v-if="brandedContent">
                            <a href="https://www.tiktok.com/legal/page/global/bc-policy/en" target="_blank" rel="noopener" class="font-semibold text-zinc-900 underline">Branded Content Policy</a> and
                        </template>
                        <a href="https://www.tiktok.com/legal/page/global/music-usage-confirmation/en" target="_blank" rel="noopener" class="font-semibold text-zinc-900 underline">Music Usage Confirmation</a>.
                    </p>
                    <div class="flex items-center justify-end gap-2">
                        <button type="button" class="btn-secondary" @click="emit('close')">Cancel</button>
                        <button type="button" class="btn-primary" :disabled="!!blocker || posting" :title="blocker ?? ''" @click="publish">
                            {{ posting ? 'Sending…' : 'Post to TikTok' }}
                        </button>
                    </div>
                    <p v-if="info && blocker && !loading" class="text-right text-[11px] text-zinc-500">{{ blocker }}</p>
                </div>
            </div>
        </div>
    </Teleport>
</template>
