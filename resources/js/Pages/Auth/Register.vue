<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout title="Create your workspace" subtitle="Turn your RSS feeds into Instagram posts">
        <Head title="Register" />

        <form class="space-y-4" @submit.prevent="submit">
            <div>
                <InputLabel for="name" value="Full name" />
                <TextInput id="name" type="text" v-model="form.name" required autofocus autocomplete="name" />
                <InputError class="mt-1.5" :message="form.errors.name" />
            </div>

            <div>
                <InputLabel for="email" value="Work email" />
                <TextInput id="email" type="email" v-model="form.email" required autocomplete="username" placeholder="you@brand.com" />
                <InputError class="mt-1.5" :message="form.errors.email" />
            </div>

            <div>
                <InputLabel for="password" value="Password" />
                <TextInput id="password" type="password" v-model="form.password" required autocomplete="new-password" />
                <InputError class="mt-1.5" :message="form.errors.password" />
            </div>

            <div>
                <InputLabel for="password_confirmation" value="Confirm password" />
                <TextInput id="password_confirmation" type="password" v-model="form.password_confirmation" required autocomplete="new-password" />
                <InputError class="mt-1.5" :message="form.errors.password_confirmation" />
            </div>

            <PrimaryButton class="w-full text-sm" :disabled="form.processing">
                {{ form.processing ? 'Creating…' : 'Create workspace' }}
            </PrimaryButton>
        </form>

        <p class="mt-5 text-center text-xs text-zinc-500">
            Already have an account?
            <Link :href="route('login')" class="ml-1 font-bold text-brand-600 hover:text-brand-700">Sign in</Link>
        </p>
    </GuestLayout>
</template>
