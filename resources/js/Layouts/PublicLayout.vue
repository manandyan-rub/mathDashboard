<script setup>
import AppLogo from '@/Components/AppLogo.vue';
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <div class="flex min-h-screen flex-col bg-canvas">
        <header class="border-b border-zinc-200/90 bg-canvas/90">
            <div class="mx-auto flex h-16 max-w-4xl items-center justify-between px-4 sm:px-6">
                <Link href="/" class="flex items-center gap-2.5">
                    <AppLogo />
                    <span class="font-display text-lg font-extrabold tracking-tight text-zinc-900">{{ $page.props.appName }}</span>
                </Link>
                <nav class="flex items-center gap-5 text-sm font-medium text-zinc-600">
                    <Link :href="route('legal.terms')" class="hover:text-zinc-950">Terms</Link>
                    <Link :href="route('legal.privacy')" class="hover:text-zinc-950">Privacy</Link>
                </nav>
            </div>
        </header>
        <main class="mx-auto w-full max-w-4xl flex-1 px-4 py-12 sm:px-6">
            <slot />
        </main>
        <footer class="border-t border-zinc-200 bg-white py-8 text-center text-xs text-zinc-500">
            © {{ new Date().getFullYear() }} {{ $page.props.appName }} ·
            <Link :href="route('legal.terms')" class="hover:text-zinc-900">Terms of Service</Link> ·
            <Link :href="route('legal.privacy')" class="hover:text-zinc-900">Privacy Policy</Link>
        </footer>
    </div>
</template>
