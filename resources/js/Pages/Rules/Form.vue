<script setup>
import { platform as platformMeta, platformLabel } from '@/lib/platforms';
import { confirmDialog } from '@/lib/confirm';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Field from '@/Components/Field.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Toggle from '@/Components/Toggle.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    rule: Object,
    feeds: Array,
    accounts: Array,
    layouts: Array,
    defaultCaption: String,
    placeholders: Array,
    aiAvailable: Boolean,
});

const form = useForm({
    name: props.rule?.name ?? '',
    feed_id: props.rule?.feed_id ?? props.feeds[0]?.id ?? '',
    instagram_account_id: props.rule?.instagram_account_id ?? props.accounts[0]?.id ?? '',
    layout_id: props.rule?.layout_id ?? props.layouts[0]?.id ?? '',
    auto_publish: props.rule?.auto_publish ?? false,
    use_ai: props.rule?.use_ai ?? false,
    ai_format: props.rule?.ai_format ?? 'auto',
    group_stories: props.rule?.group_stories ?? false,
    videos_as_reels: props.rule?.videos_as_reels ?? true,
    caption_template: props.rule?.caption_template ?? props.defaultCaption,
    hashtags: props.rule?.hashtags ?? '',
    active: props.rule?.active ?? true,
});

const caption = ref(null);
function insert(token) {
    const el = caption.value;
    const start = el?.selectionStart ?? form.caption_template.length;
    const end = el?.selectionEnd ?? start;
    form.caption_template = form.caption_template.slice(0, start) + token + form.caption_template.slice(end);
    requestAnimationFrame(() => {
        el?.focus();
        el?.setSelectionRange(start + token.length, start + token.length);
    });
}

function submit() {
    if (props.rule) {
        form.put(route('rules.update', props.rule.id));
    } else {
        form.post(route('rules.store'));
    }
}

async function destroy() {
    const ok = await confirmDialog({ title: `Delete rule ${props.rule.name}?`, message: 'New items will no longer become posts this way. Existing posts are kept.', confirmLabel: 'Delete rule' });
    if (ok) router.delete(route('rules.destroy', props.rule.id));
}
</script>

<template>
    <Head :title="rule ? rule.name : 'New rule'" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader :title="rule ? rule.name : 'New rule'" />
        </template>

        <div>
            <div class="max-w-3xl">
                <form class="card space-y-5 p-6" @submit.prevent="submit">
                    <Field label="Name" id="name" :error="form.errors.name">
                        <input id="name" v-model="form.name" type="text" class="input" placeholder="News.am → @mybrand" required />
                    </Field>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <Field label="When this feed has a new item" id="feed_id" :error="form.errors.feed_id">
                            <select id="feed_id" v-model="form.feed_id" class="input">
                                <option v-for="feed in feeds" :key="feed.id" :value="feed.id">{{ feed.name }}</option>
                            </select>
                        </Field>
                        <Field :label="form.use_ai ? 'fallback layout' : 'draw it with layout'" id="layout_id" :error="form.errors.layout_id">
                            <select id="layout_id" v-model="form.layout_id" class="input">
                                <option v-for="layout in layouts" :key="layout.id" :value="layout.id">{{ layout.name }}</option>
                            </select>
                        </Field>
                        <Field label="and post it to" id="instagram_account_id" :error="form.errors.instagram_account_id">
                            <select id="instagram_account_id" v-model="form.instagram_account_id" class="input">
                                <option v-for="account in accounts" :key="account.id" :value="account.id">
                                    {{ platformLabel(account.platform) }} · {{ account.name }}{{ account.username ? ` (@${account.username})` : '' }}
                                </option>
                            </select>
                        </Field>
                    </div>

                    <p v-if="layouts.find((l) => l.id === form.layout_id)?.description" class="-mt-2 rounded-xl bg-zinc-50 p-3 text-xs text-zinc-600">
                        {{ layouts.find((l) => l.id === form.layout_id).description }}
                    </p>

                    <Field label="Caption" id="caption_template" :error="form.errors.caption_template" hint="Instagram allows 2,200 characters; longer captions are cut. Links in captions are not clickable.">
                        <div class="mb-2 flex flex-wrap gap-1">
                            <button
                                v-for="token in placeholders"
                                :key="token"
                                type="button"
                                class="rounded border border-zinc-300 bg-zinc-50 px-2 py-0.5 font-mono text-xs text-zinc-700 hover:bg-zinc-100"
                                @click="insert(token)"
                            >
                                {{ token }}
                            </button>
                        </div>
                        <textarea id="caption_template" ref="caption" v-model="form.caption_template" rows="7" class="input font-mono text-sm" required />
                    </Field>

                    <Field label="Hashtags" id="hashtags" :error="form.errors.hashtags" hint="Separated by spaces or commas; the # is optional. Instagram allows up to 30.">
                        <input id="hashtags" v-model="form.hashtags" type="text" class="input" placeholder="news armenia yerevan" />
                    </Field>

                    <div class="space-y-3 rounded-xl border border-zinc-200/80 bg-zinc-50 p-4">
                        <Toggle
                            v-model="form.use_ai"
                            label="Let AI design each post"
                            :hint="aiAvailable
                                ? 'OpenAI reads the article and decides: one image or a carousel of up to 10 slides, which layout each slide uses, the slide texts, and the caption text (used as {summary}) with extra hashtags. The layout above is used if AI fails.'
                                : 'Needs OPENAI_API_KEY in .env. Until then the layout above is used.'"
                        />
                        <div v-if="form.use_ai" class="ml-0 flex flex-wrap gap-2 sm:ml-1" role="radiogroup" aria-label="What AI makes">
                            <button
                                v-for="opt in [{ v: 'carousel', label: 'Always a carousel', hint: '3–8 swipeable slides' }, { v: 'auto', label: 'AI decides', hint: 'one photo or a carousel' }]"
                                :key="opt.v"
                                type="button"
                                role="radio"
                                :aria-checked="form.ai_format === opt.v"
                                class="rounded-xl border px-3 py-2 text-left transition"
                                :class="form.ai_format === opt.v ? 'border-violet-600 bg-violet-50' : 'border-zinc-200 bg-white hover:border-zinc-400'"
                                @click="form.ai_format = opt.v"
                            >
                                <span class="block text-xs font-bold text-zinc-900">{{ opt.label }}</span>
                                <span class="block text-[11px] text-zinc-500">{{ opt.hint }}</span>
                            </button>
                        </div>
                        <Toggle
                            v-if="form.use_ai"
                            v-model="form.group_stories"
                            label="Combine sources on the same story"
                            hint="When other feeds report the same event (in any language), wait a while and make ONE post that combines them all instead of one post per article. Posts built from several sources count as original on Instagram; one-article reposts don't."
                        />
                        <Toggle
                            v-model="form.videos_as_reels"
                            label="Videos become Reels / TikTok videos"
                            hint="When a post has a video (e.g. Telegram channel posts), the video is downloaded and posted as an Instagram Reel or TikTok video instead of an image post."
                        />
                        <Toggle
                            v-model="form.auto_publish"
                            label="Publish automatically"
                            hint="Off: new posts wait on the Posts page for you to approve them. On: they go to Instagram straight away."
                        />
                        <Toggle v-model="form.active" label="Active" />
                    </div>

                    <div class="flex flex-wrap items-center gap-3 border-t border-zinc-100 pt-5">
                        <button type="submit" class="btn-primary" :disabled="form.processing">{{ rule ? 'Save' : 'Create rule' }}</button>
                        <button v-if="rule" type="button" class="btn-danger ms-auto" @click="destroy">Delete</button>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
