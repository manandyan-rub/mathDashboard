<script setup>
import Checkbox from '@/Components/Checkbox.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps({
    canResetPassword: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <GuestLayout title="Welcome back" subtitle="Sign in to manage your feeds and post queue">
        <Head title="Log in" />

        <div v-if="status" class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-sm font-medium text-emerald-700">
            {{ status }}
        </div>

        <form class="space-y-4" @submit.prevent="submit">
            <div>
                <InputLabel for="email" value="Email" />
                <TextInput id="email" type="email" v-model="form.email" required autofocus autocomplete="username" placeholder="you@brand.com" />
                <InputError class="mt-1.5" :message="form.errors.email" />
            </div>

            <div>
                <div class="flex items-center justify-between">
                    <InputLabel for="password" value="Password" />
                    <Link v-if="canResetPassword" :href="route('password.request')" class="mb-1.5 text-xs font-semibold text-zinc-500 hover:text-zinc-900">
                        Forgot password?
                    </Link>
                </div>
                <TextInput id="password" type="password" v-model="form.password" required autocomplete="current-password" placeholder="••••••••" />
                <InputError class="mt-1.5" :message="form.errors.password" />
            </div>

            <label class="flex items-center gap-2.5">
                <Checkbox name="remember" v-model:checked="form.remember" />
                <span class="text-xs font-semibold text-zinc-700">Remember me</span>
            </label>

            <PrimaryButton class="w-full text-sm" :disabled="form.processing">
                {{ form.processing ? 'Signing in…' : 'Sign in to dashboard' }}
            </PrimaryButton>
        </form>

        <p class="mt-5 text-center text-xs text-zinc-500">
            Don't have an account?
            <Link :href="route('register')" class="ml-1 font-bold text-brand-600 hover:text-brand-700">Create one</Link>
        </p>
    </GuestLayout>
</template>
