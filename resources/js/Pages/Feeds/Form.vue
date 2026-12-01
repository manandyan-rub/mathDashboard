<script setup>
import { confirmDialog } from '@/lib/confirm';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Field from '@/Components/Field.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Toggle from '@/Components/Toggle.vue';
import { postJson } from '@/lib/http';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Clapperboard, Images, Rss, Send } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps({ feed: Object });

const form = useForm({
    name: props.feed?.name ?? '',
    type: props.feed?.type ?? 'rss',
    // Telegram feeds are stored as https://t.me/s/<name>; show them as @name.
    url: props.feed?.type === 'telegram' ? '@' + props.feed.url.split('/').pop() : props.feed?.url ?? '',
    locale: props.feed?.locale ?? 'hy',
    body_selector: props.feed?.body_selector ?? '',
    image_selector: props.feed?.image_selector ?? '',
    active: props.feed?.active ?? true,
});

const isTelegram = computed(() => form.type === 'telegram');

const types = [
    { value: 'rss', label: 'RSS / Atom feed', hint: 'News sites, blogs, WordPress', icon: Rss },
    { value: 'telegram', label: 'Telegram channel', hint: 'Any public channel', icon: Send },
];

function setType(type) {
    if (form.type === type) return;
    form.type = type;
    form.url = '';
    form.clearErrors('url');
    preview.value = { loading: false, error: null, items: null };
}

const preview = ref({ loading: false, error: null, items: null });

async function test() {
    preview.value = { loading: true, error: null, items: null };
    try {
        const data = await postJson(route('feeds.preview'), {
            type: form.type,
            url: form.url,
            body_selector: form.body_selector || null,
            image_selector: form.image_selector || null,
        });
        preview.value = { loading: false, error: null, items: data.items };
    } catch (e) {
        preview.value = { loading: false, error: e.message, items: null };
    }
}

function submit() {
    if (props.feed) {
        form.put(route('feeds.update', props.feed.id), { preserveScroll: true });
    } else {
        form.post(route('feeds.store'));
    }
}

async function destroy() {
    const ok = await confirmDialog({
        title: `Delete ${props.feed.name}?`,
        message: 'Its items, rules and posts in this app are deleted too. Posts already on Instagram stay there.',
        confirmLabel: 'Delete feed',
    });
    if (ok) router.delete(route('feeds.destroy', props.feed.id));
}

const checking = ref(false);
function check() {
    checking.value = true;
    router.post(route('feeds.check', props.feed.id), {}, { preserveScroll: true, onFinish: () => (checking.value = false) });
}
</script>

<template>
    <Head :title="feed ? feed.name : 'Add feed'" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader :title="feed ? feed.name : 'Add feed'">
                <template v-if="feed">
                    <Link :href="route('items.index', { feed: feed.id })" class="btn-secondary">Items</Link>
                    <button type="button" class="btn-secondary" :disabled="checking" @click="check">{{ checking ? 'Checking…' : 'Check now' }}</button>
                </template>
            </PageHeader>
        </template>

        <div>
            <div class="grid gap-6 lg:grid-cols-5">
                <form class="card space-y-5 p-6 lg:col-span-3" @submit.prevent="submit">
                    <Field label="Name" id="name" :error="form.errors.name">
                        <input id="name" v-model="form.name" type="text" class="input" placeholder="News.am" required />
                    </Field>

                    <fieldset>
                        <legend class="mb-1.5 text-xs font-semibold text-zinc-700">Source</legend>
                        <div class="grid gap-2.5 sm:grid-cols-2" role="radiogroup">
                            <button
                                v-for="t in types"
                                :key="t.value"
                                type="button"
                                role="radio"
                                :aria-checked="form.type === t.value"
                                class="flex items-center gap-3 rounded-xl border p-3 text-left transition-all"
                                :class="form.type === t.value ? 'border-zinc-900 bg-zinc-100' : 'border-zinc-200 bg-zinc-50 hover:border-zinc-400'"
                                @click="setType(t.value)"
                            >
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border bg-white" :class="t.value === 'telegram' ? 'border-sky-200 text-sky-600' : 'border-brand-200 text-brand-600'">
                                    <component :is="t.icon" class="h-4 w-4" />
                                </span>
                                <span>
                                    <span class="block text-sm font-bold text-zinc-900">{{ t.label }}</span>
                                    <span class="block text-xs text-zinc-500">{{ t.hint }}</span>
                                </span>
                            </button>
                        </div>
                    </fieldset>

                    <Field
                        v-if="isTelegram"
                        label="Channel"
                        id="url"
                        :error="form.errors.url"
                        hint="@name, t.me/name or a Telegram Web link (web.telegram.org/k/#@name). Only public channels; private channels and invite links can't be read."
                    >
                        <input id="url" v-model="form.url" type="text" class="input" placeholder="@GOAL24Main" required autocomplete="off" />
                    </Field>
                    <Field v-else label="Feed URL" id="url" :error="form.errors.url" hint="RSS 2.0, RSS 1.0 or Atom.">
                        <input id="url" v-model="form.url" type="url" class="input" placeholder="https://example.com/rss" required />
                    </Field>

                    <Field label="Language" id="locale" :error="form.errors.locale">
                        <select id="locale" v-model="form.locale" class="input">
                            <option value="hy">Armenian</option>
                            <option value="en">English</option>
                            <option value="ru">Russian</option>
                        </select>
                    </Field>

                    <p v-if="isTelegram" class="rounded-xl border border-sky-200 bg-sky-50 p-3.5 text-xs leading-relaxed text-sky-900">
                        The app reads the channel's public page (t.me/s/…) every 10 minutes. Each post becomes an item with its text and
                        all its photos (albums can become carousels). Posts with a video can become an Instagram Reel or TikTok video —
                        set that in the rule.
                    </p>

                    <fieldset v-else class="space-y-4 rounded-xl border border-zinc-200 p-4">
                        <legend class="px-1 text-sm font-medium text-zinc-700">Article page (optional)</legend>
                        <p class="text-xs text-zinc-500">
                            Many feeds only include a short summary. With these CSS selectors the app opens each article page to read the full
                            text and main photo. Without an image selector it uses the feed's image, or the page's og:image.
                        </p>
                        <Field label="Body selector" id="body_selector" :error="form.errors.body_selector">
                            <input id="body_selector" v-model="form.body_selector" type="text" class="input font-mono" placeholder=".article-content" />
                        </Field>
                        <Field label="Image selector" id="image_selector" :error="form.errors.image_selector">
                            <input id="image_selector" v-model="form.image_selector" type="text" class="input font-mono" placeholder=".article-header img" />
                        </Field>
                    </fieldset>

                    <Toggle v-model="form.active" label="Active" hint="Inactive feeds are not checked." />

                    <div class="flex flex-wrap items-center gap-3 border-t border-zinc-100 pt-5">
                        <button type="submit" class="btn-primary" :disabled="form.processing">{{ feed ? 'Save' : 'Add feed' }}</button>
                        <button type="button" class="btn-secondary" :disabled="!form.url || preview.loading" @click="test">
                            {{ preview.loading ? 'Reading…' : isTelegram ? 'Test channel' : 'Test feed' }}
                        </button>
                        <button v-if="feed" type="button" class="btn-danger ms-auto" @click="destroy">Delete</button>
                    </div>
                </form>

                <aside class="space-y-3 lg:col-span-2">
                    <h3 class="text-sm font-semibold text-zinc-700">Preview</h3>
                    <p v-if="!preview.items && !preview.error && !preview.loading" class="text-sm text-zinc-500">
                        Use “Test feed” to see the first items as the app reads them.
                    </p>
                    <p v-if="preview.error" class="rounded-xl bg-rose-50 p-3 text-sm text-red-700">{{ preview.error }}</p>
                    <p v-if="preview.items && !preview.items.length" class="text-sm text-zinc-500">The feed has no items.</p>
                    <article v-for="item in preview.items" :key="item.url" class="card overflow-hidden">
                        <img v-if="item.image_url" :src="item.image_url" alt="" referrerpolicy="no-referrer" class="aspect-video w-full object-cover" />
                        <div v-else class="flex aspect-video items-center justify-center bg-zinc-100 text-xs text-zinc-500">No image found</div>
                        <div class="p-3">
                            <a :href="item.url" target="_blank" rel="noopener" class="text-sm font-medium text-zinc-900 hover:underline">{{ item.title }}</a>
                            <p class="mt-1 line-clamp-3 text-xs text-zinc-600">{{ item.summary }}</p>
                            <p class="mt-2 flex flex-wrap items-center gap-2 text-xs text-zinc-400">
                                <span>{{ item.body_length }} characters of text</span>
                                <span v-if="item.photos > 1" class="inline-flex items-center gap-1 rounded-md bg-zinc-100 px-1.5 py-0.5 font-semibold text-zinc-700"><Images class="h-3 w-3" /> {{ item.photos }} photos</span>
                                <span v-if="item.has_video" class="inline-flex items-center gap-1 rounded-md bg-zinc-900 px-1.5 py-0.5 font-semibold text-white"><Clapperboard class="h-3 w-3" /> video</span>
                            </p>
                        </div>
                    </article>
                </aside>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
