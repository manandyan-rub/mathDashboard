<script setup>
import AppLogo from '@/Components/AppLogo.vue';
import FlashMessages from '@/Components/FlashMessages.vue';
import { Link } from '@inertiajs/vue3';

defineProps({ title: { type: String, default: null }, subtitle: { type: String, default: null } });
</script>

<template>
    <div class="flex min-h-screen flex-col items-center justify-center bg-canvas px-4 py-10">
        <div class="relative w-full max-w-md rounded-2xl border border-zinc-200 bg-white p-6 shadow-2xl shadow-zinc-200/70 sm:p-8">
            <Link href="/" class="mb-6 flex items-center gap-3">
                <AppLogo size="md" />
                <span>
                    <span class="block font-display text-lg font-bold text-zinc-950">{{ title ?? $page.props.appName }}</span>
                    <span v-if="subtitle" class="block text-xs text-zinc-500">{{ subtitle }}</span>
                </span>
            </Link>
            <slot />
        </div>
        <Link href="/" class="mt-6 text-xs font-medium text-zinc-500 hover:text-zinc-900">← Back to {{ $page.props.appName }}</Link>
        <FlashMessages />
    </div>
</template>
