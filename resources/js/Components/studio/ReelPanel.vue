<script setup>
import PlatformIcon from '@/Components/PlatformIcon.vue';
import Toggle from '@/Components/Toggle.vue';
import { postJson } from '@/lib/http';
import { platform as platformMeta } from '@/lib/platforms';
import { router } from '@inertiajs/vue3';
import { Clapperboard, Download, Mic, Send, Sparkles, UserRound } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    post: { type: Object, required: true },
    reel: { type: Object, required: true },
    voices: { type: Object, required: true },
    accounts: { type: Array, required: true },
    geminiAvailable: Boolean,
    dirty: Boolean,
});

const s = props.reel.settings ?? {};
const script = ref(s.script ?? '');
const voice = ref(s.voice ?? 'Kore');
const presenter = ref(s.presenter ?? true);
const character = ref(s.character ?? '');
const targets = ref([props.post.instagram_account_id]);

const writing = ref(false);
const starting = ref(false);
const posting = ref(false);
const error = ref(null);

const words = computed(() => script.value.trim().split(/\s+/).filter(Boolean).length);
const seconds = computed(() => Math.round(words.value / 2.4));
const rendering = computed(() => props.reel.status === 'rendering');

// A reel normally takes under a minute. Much longer usually means the queue
// worker was stopped or restarted while making it: offer to start again.
const now = ref(Date.now());
const startedAt = computed(() => Date.parse(props.reel.settings?.started_at ?? '') || null);
const stuck = computed(() => rendering.value && startedAt.value && now.value - startedAt.value > 3 * 60 * 1000);
const elapsed = computed(() => (startedAt.value ? Math.max(0, Math.round((now.value - startedAt.value) / 1000)) : null));

async function writeScript() {
    writing.value = true;
    error.value = null;
    try {
        script.value = (await postJson(route('posts.reel.script', props.post.id), {})).script;
    } catch (e) {
        error.value = e.message;
    } finally {
        writing.value = false;
    }
}

function make() {
    starting.value = true;
    error.value = null;
    router.post(
        route('posts.reel.store', props.post.id),
        { script: script.value, voice: voice.value, presenter: presenter.value, character: character.value || null },
        { preserveScroll: true, preserveState: true, only: ['reel', 'flash'], onError: (e) => (error.value = Object.values(e)[0]), onFinish: () => (starting.value = false) },
    );
}

function publish() {
    posting.value = true;
    router.post(route('posts.reel.publish', props.post.id), { accounts: targets.value }, { onFinish: () => (posting.value = false) });
}

// While the reel is being made, check every few seconds (only the reel data).
let poll;
watch(
    rendering,
    (on) => {
        clearInterval(poll);
        if (on) {
            poll = setInterval(() => {
                now.value = Date.now();
                if (!stuck.value) router.reload({ only: ['reel'] });
            }, 4000);
        }
    },
    { immediate: true },
);
onBeforeUnmount(() => clearInterval(poll));
</script>

<template>
    <section class="card overflow-hidden">
        <div class="flex items-center gap-3 border-b border-zinc-100 bg-gradient-to-r from-violet-50 to-brand-50 px-4 py-3">
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-violet-600 to-brand-500 text-white"><Clapperboard class="h-4 w-4" /></span>
            <div>
                <h3 class="font-display text-sm font-bold text-zinc-950">Voice-over Reel</h3>
                <p class="text-[11px] text-zinc-500">Your slides + an AI voice + a talking presenter + subtitles</p>
            </div>
        </div>

        <div class="space-y-4 p-4">
            <p v-if="!geminiAvailable" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                Add <span class="font-mono">GEMINI_API_KEY</span> to <span class="font-mono">.env</span> and restart the server and the queue worker to make reels.
            </p>

            <!-- Result -->
            <div v-if="reel.url" class="space-y-2">
                <video :key="reel.url" :src="reel.url" controls playsinline class="mx-auto aspect-[9/16] w-full max-w-[260px] rounded-2xl bg-black shadow-lg" />
                <div class="flex flex-wrap justify-center gap-2">
                    <a :href="reel.download" class="btn-dark" download><Download class="h-4 w-4" /> Download MP4</a>
                </div>
            </div>
            <div v-if="rendering && !stuck" class="flex items-center gap-3 rounded-xl bg-zinc-900 p-3 text-xs font-semibold text-white">
                <span class="h-2 w-2 animate-pulse rounded-full bg-brand-400" />
                Making the reel: voice, presenter and video…
                <span v-if="elapsed !== null" class="ms-auto tabular-nums text-white/60">{{ elapsed }}s</span>
            </div>
            <div v-if="stuck" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                <p class="font-semibold">This is taking much longer than usual.</p>
                <p class="mt-1">The queue worker was probably stopped or restarted while making it. Check that <span class="font-mono">php artisan queue:work</span> is running, then try again.</p>
            </div>
            <p v-if="reel.status === 'failed' && reel.error" class="rounded-xl bg-rose-50 p-3 text-xs text-rose-700">{{ reel.error }}</p>
            <p v-if="error" class="rounded-xl bg-rose-50 p-3 text-xs text-rose-700">{{ error }}</p>

            <!-- Script -->
            <div>
                <div class="mb-1.5 flex items-center justify-between">
                    <label for="reel-script" class="text-xs font-semibold text-zinc-700">What the presenter says</label>
                    <button type="button" class="inline-flex items-center gap-1 text-xs font-bold text-violet-700 hover:text-violet-900 disabled:opacity-40" :disabled="writing || !geminiAvailable" @click="writeScript">
                        <Sparkles class="h-3.5 w-3.5" /> {{ writing ? 'Writing…' : script ? 'Rewrite with AI' : 'Write with AI' }}
                    </button>
                </div>
                <textarea id="reel-script" v-model="script" rows="5" class="input text-sm leading-relaxed" maxlength="1500" placeholder="Write it yourself, or let AI write it from your slides and the article." />
                <p class="mt-1 text-[11px] text-zinc-400">{{ words }} words · about {{ seconds }} seconds (max 90)</p>
            </div>

            <!-- Voice -->
            <div>
                <label for="reel-voice" class="mb-1.5 flex items-center gap-1 text-xs font-semibold text-zinc-700"><Mic class="h-3.5 w-3.5" /> Voice</label>
                <select id="reel-voice" v-model="voice" class="input py-2 text-sm">
                    <option v-for="(desc, name) in voices" :key="name" :value="name">{{ name }} — {{ desc }}</option>
                </select>
            </div>

            <!-- Presenter -->
            <div class="space-y-2.5 rounded-xl border border-zinc-200/80 bg-zinc-50 p-3">
                <Toggle v-model="presenter" label="Talking presenter" hint="A character at the bottom whose mouth moves with the voice." />
                <div v-if="presenter">
                    <label for="reel-character" class="mb-1 flex items-center gap-1 text-[11px] font-semibold text-zinc-600"><UserRound class="h-3 w-3" /> Presenter (optional)</label>
                    <input id="reel-character" v-model="character" type="text" class="input py-2 text-xs" maxlength="300" placeholder="e.g. a cheerful football commentator in a red scarf" />
                    <p class="mt-1 text-[11px] text-zinc-400">Empty: Gemini invents one for each reel. Describe one to keep the same presenter on every reel.</p>
                </div>
            </div>

            <p v-if="dirty" class="text-[11px] font-semibold text-amber-700">Save your slide changes first — the reel uses the saved slides.</p>
            <button
                type="button"
                class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-violet-600 to-brand-500 px-4 py-3 text-sm font-bold text-white shadow-sm transition hover:opacity-90 disabled:opacity-50"
                :disabled="!geminiAvailable || (rendering && !stuck) || starting || dirty || words < 3"
                @click="make"
            >
                <Clapperboard class="h-4 w-4" /> {{ stuck ? 'Try again' : rendering || starting ? 'Making…' : reel.url ? 'Make the reel again' : 'Make reel' }}
            </button>

            <!-- Post it -->
            <div v-if="reel.url" class="space-y-2 border-t border-zinc-100 pt-4">
                <p class="text-xs font-semibold text-zinc-700">Post it as a video</p>
                <label v-for="a in accounts.filter((x) => platformMeta(x.platform).video)" :key="a.id" class="flex items-center gap-2.5 text-sm">
                    <input v-model="targets" type="checkbox" :value="a.id" class="h-4 w-4 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-900" />
                    <PlatformIcon :platform="a.platform" class="h-4 w-4" :class="platformMeta(a.platform).text" />
                    {{ a.username ? '@' + a.username : a.name }}
                </label>
                <button type="button" class="btn-primary w-full" :disabled="posting || !targets.length" @click="publish">
                    <Send class="h-4 w-4" /> {{ posting ? 'Adding…' : 'Add to the post queue' }}
                </button>
            </div>
        </div>
    </section>
</template>
