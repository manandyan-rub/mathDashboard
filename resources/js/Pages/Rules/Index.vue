<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps({ rules: Array, ready: Boolean });
</script>

<template>
    <Head title="Rules" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader title="Rules" subtitle="New item from a feed → image with a layout → post to an account.">
                <Link v-if="ready" :href="route('rules.create')" class="btn-primary">New rule</Link>
            </PageHeader>
        </template>

        <div>
            <div>
                <div v-if="!ready" class="card p-10 text-center text-zinc-600">
                    A rule needs a feed, an account (Instagram or TikTok) and a layout. Add those first.
                </div>

                <div v-else-if="!rules.length" class="card p-10 text-center">
                    <p class="text-zinc-600">No rules yet, so no posts will be created.</p>
                    <Link :href="route('rules.create')" class="mt-3 inline-block text-brand-600 hover:underline">Create your first rule</Link>
                </div>

                <ul v-else class="card divide-y divide-zinc-100">
                    <li v-for="rule in rules" :key="rule.id">
                        <Link :href="route('rules.edit', rule.id)" class="flex flex-wrap items-center gap-x-4 gap-y-2 p-4 hover:bg-zinc-50">
                            <div class="min-w-0 flex-1">
                                <div class="font-medium text-zinc-900">{{ rule.name }}</div>
                                <div class="mt-1 text-sm text-zinc-600">
                                    {{ rule.feed?.name }} → {{ rule.layout?.name }} →
                                    {{ rule.instagram_account?.name }}<span v-if="rule.instagram_account?.username" class="text-zinc-400"> @{{ rule.instagram_account.username }}</span>
                                </div>
                            </div>
                            <span v-if="rule.use_ai" class="rounded-md border border-violet-200 bg-violet-50 px-2 py-0.5 text-[11px] font-bold text-violet-700">{{ rule.ai_format === 'carousel' ? 'AI carousel' : 'AI design' }}</span>
                            <span v-if="rule.use_ai && rule.group_stories" class="rounded-md border border-sky-200 bg-sky-50 px-2 py-0.5 text-[11px] font-bold text-sky-700">Combines sources</span>
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="rule.auto_publish ? 'bg-brand-100 text-brand-800' : 'bg-zinc-100 text-zinc-700'">
                                {{ rule.auto_publish ? 'Publishes automatically' : 'Needs approval' }}
                            </span>
                            <StatusBadge :status="rule.active ? 'active' : 'off'" />
                        </Link>
                    </li>
                </ul>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
