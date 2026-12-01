<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import Pagination from '@/Components/Pagination.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';

const props = defineProps({ items: Object, feeds: Array, rules: Array, filters: Object });

const filters = reactive({ feed: props.filters.feed ?? '', search: props.filters.search ?? '' });

function applyFilters() {
    router.get(route('items.index'), { feed: filters.feed || undefined, search: filters.search || undefined }, { preserveState: true, replace: true });
}

function rulesFor(item) {
    return props.rules.filter((rule) => rule.feed_id === item.feed_id);
}

const creating = ref(null);
function makePost(item, rule) {
    creating.value = item.id;
    router.post(route('items.posts.store', item.id), { rule_id: rule.id }, { onFinish: () => (creating.value = null) });
}

function when(date) {
    return date ? new Date(date).toLocaleString() : '';
}
</script>

<template>
    <Head title="Items" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader title="Items" subtitle="Everything read from your feeds. Make a post from any item by hand." />
        </template>

        <div>
            <div>
                <form class="mb-4 flex flex-wrap gap-3" @submit.prevent="applyFilters">
                    <select v-model="filters.feed" class="input w-auto" aria-label="Feed" @change="applyFilters">
                        <option value="">All feeds</option>
                        <option v-for="feed in feeds" :key="feed.id" :value="feed.id">{{ feed.name }}</option>
                    </select>
                    <input v-model="filters.search" type="search" class="input w-full sm:w-72" placeholder="Search titles" aria-label="Search titles" />
                    <button type="submit" class="btn-secondary">Search</button>
                </form>

                <p v-if="!items.data.length" class="card p-10 text-center text-zinc-600">
                    No items yet. Add a feed and press “Check now”.
                </p>

                <ul v-else class="card divide-y divide-zinc-100">
                    <li v-for="item in items.data" :key="item.id" class="flex flex-col gap-4 p-4 sm:flex-row">
                        <img v-if="item.image_url" :src="item.image_url" alt="" loading="lazy" class="h-24 w-full shrink-0 rounded object-cover sm:w-36" />
                        <div v-else class="hidden h-24 w-36 shrink-0 rounded bg-zinc-100 sm:block" />
                        <div class="min-w-0 flex-1">
                            <a :href="item.url" target="_blank" rel="noopener" class="font-medium text-zinc-900 hover:underline">{{ item.title }}</a>
                            <p class="mt-1 line-clamp-2 text-sm text-zinc-600">{{ item.summary }}</p>
                            <div class="mt-2 flex flex-wrap items-center gap-2 text-xs text-zinc-500">
                                <span>{{ item.feed?.name }}</span>
                                <span>·</span>
                                <span>{{ when(item.published_at || item.created_at) }}</span>
                                <span v-for="post in item.posts" :key="post.id" class="inline-flex items-center gap-1">
                                    · {{ post.instagram_account?.name }} <StatusBadge :status="post.status" />
                                </span>
                            </div>
                        </div>
                        <div class="flex shrink-0 flex-col items-stretch gap-2 sm:w-44">
                            <button
                                v-for="rule in rulesFor(item)"
                                :key="rule.id"
                                type="button"
                                class="btn-secondary text-xs"
                                :disabled="creating === item.id || item.posts.some((p) => p.instagram_account_id === rule.instagram_account_id)"
                                :title="`Create a post with rule “${rule.name}”`"
                                @click="makePost(item, rule)"
                            >
                                Post to {{ rule.instagram_account?.name }}
                            </button>
                            <span v-if="!rulesFor(item).length" class="text-xs text-zinc-400">No rule for this feed</span>
                        </div>
                    </li>
                </ul>

                <Pagination :links="items.links" />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
