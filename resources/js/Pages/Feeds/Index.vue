<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Rss, Send } from 'lucide-vue-next';
import { ref } from 'vue';

defineProps({ feeds: Array });

const checking = ref(null);

function check(feed) {
    checking.value = feed.id;
    router.post(route('feeds.check', feed.id), {}, { preserveScroll: true, onFinish: () => (checking.value = null) });
}

function when(date) {
    return date ? new Date(date).toLocaleString() : 'Never';
}
</script>

<template>
    <Head title="Feeds" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader title="Feeds" subtitle="Feeds are checked every 10 minutes.">
                <Link :href="route('feeds.create')" class="btn-primary">Add feed or channel</Link>
            </PageHeader>
        </template>

        <div>
            <div>
                <div v-if="!feeds.length" class="card p-10 text-center">
                    <p class="text-zinc-600">No feeds yet.</p>
                    <Link :href="route('feeds.create')" class="mt-3 inline-block text-brand-600 hover:underline">Add your first RSS feed</Link>
                </div>

                <div v-else class="card overflow-x-auto">
                    <table class="min-w-full divide-y divide-zinc-200 text-sm">
                        <thead class="bg-zinc-50 text-left text-xs font-medium uppercase tracking-wide text-zinc-500">
                            <tr>
                                <th class="px-4 py-3">Feed</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Items</th>
                                <th class="px-4 py-3 text-right">Rules</th>
                                <th class="px-4 py-3">Last check</th>
                                <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100">
                            <tr v-for="feed in feeds" :key="feed.id">
                                <td class="max-w-xs px-4 py-3">
                                    <Link :href="route('feeds.edit', feed.id)" class="inline-flex items-center gap-1.5 font-medium text-zinc-900 hover:underline">
                                        <Send v-if="feed.type === 'telegram'" class="h-3.5 w-3.5 text-sky-600" />
                                        <Rss v-else class="h-3.5 w-3.5 text-brand-600" />
                                        {{ feed.name }}
                                    </Link>
                                    <div class="truncate text-xs text-zinc-500">{{ feed.type === 'telegram' ? 'Telegram · @' + feed.url.split('/').pop() : feed.url }}</div>
                                    <div v-if="feed.last_error" class="mt-1 text-xs text-red-600">{{ feed.last_error }}</div>
                                </td>
                                <td class="px-4 py-3"><StatusBadge :status="feed.active ? 'active' : 'off'" /></td>
                                <td class="px-4 py-3 text-right tabular-nums">
                                    <Link :href="route('items.index', { feed: feed.id })" class="text-brand-600 hover:underline">{{ feed.items_count }}</Link>
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ feed.rules_count }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-zinc-500">{{ when(feed.last_checked_at) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <button type="button" class="btn-secondary" :disabled="checking === feed.id" @click="check(feed)">
                                        {{ checking === feed.id ? 'Checking…' : 'Check now' }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
