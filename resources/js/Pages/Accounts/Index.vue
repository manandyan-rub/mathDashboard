<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageHeader from '@/Components/PageHeader.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({ accounts: Array, canRefreshTokens: Boolean });

const busy = ref(null);
function post(name, account) {
    busy.value = account.id;
    router.post(route(name, account.id), {}, { preserveScroll: true, onFinish: () => (busy.value = null) });
}

function expiry(account) {
    if (!account.token_expires_at) return 'Unknown';
    const days = Math.round((new Date(account.token_expires_at) - Date.now()) / 86400000);
    return days < 0 ? 'Expired' : `${days} day${days === 1 ? '' : 's'}`;
}
</script>

<template>
    <Head title="Instagram accounts" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader title="Instagram accounts" subtitle="Business or Creator accounts linked to a Facebook Page.">
                <Link :href="route('accounts.create')" class="btn-primary">Add account</Link>
            </PageHeader>
        </template>

        <div>
            <div>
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
                                <th class="px-4 py-3">Token expires in</th>
                                <th class="px-4 py-3 text-right">Posts</th>
                                <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100">
                            <tr v-for="account in accounts" :key="account.id">
                                <td class="px-4 py-3">
                                    <Link :href="route('accounts.edit', account.id)" class="font-medium text-zinc-900 hover:underline">{{ account.name }}</Link>
                                    <div class="text-xs text-zinc-500">
                                        <span v-if="account.username">@{{ account.username }} · </span>ID {{ account.ig_user_id }}
                                    </div>
                                </td>
                                <td class="px-4 py-3"><StatusBadge :status="account.active ? 'active' : 'off'" /></td>
                                <td class="px-4 py-3 text-zinc-600">{{ expiry(account) }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ account.posts_count }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <div class="inline-flex gap-2">
                                        <button type="button" class="btn-secondary" :disabled="busy === account.id" @click="post('accounts.verify', account)">Test connection</button>
                                        <button
                                            v-if="canRefreshTokens"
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
            </div>
        </div>
    </AuthenticatedLayout>
</template>
