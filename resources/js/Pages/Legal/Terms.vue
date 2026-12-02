<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { Head } from '@inertiajs/vue3';

defineProps({ contact: String, updated: String, appUrl: String });
</script>

<template>
    <Head title="Terms of Service" />
    <PublicLayout>
        <article class="prose-legal">
            <h1>Terms of Service</h1>
            <p class="updated">Last updated: {{ updated }}</p>

            <p>
                These terms apply to {{ $page.props.appName }} (“the Service”), available at {{ appUrl }}. By signing in to or using the Service you
                agree to them.
            </p>

            <h2>1. What the Service does</h2>
            <p>
                The Service helps its users turn articles from RSS feeds and public Telegram channels, and videos from links they provide, into posts
                and publish them to social media accounts they connect, such as Instagram and TikTok. Posts are created and published only for
                accounts the user has connected and authorised.
            </p>

            <h2>2. Your account and connected accounts</h2>
            <ul>
                <li>You are responsible for the activity in your account and for keeping your password safe.</li>
                <li>You may connect only social media accounts that you own or are authorised to manage.</li>
                <li>You can disconnect a social media account at any time in the Service, and revoke access in that platform's settings.</li>
            </ul>

            <h2>3. Your content</h2>
            <ul>
                <li>You keep the rights to the content you publish. You are responsible for it.</li>
                <li>
                    Only publish content you own or are allowed to use. Do not use the Service to repost other people's articles, photos or videos
                    without permission, or to publish anything unlawful, misleading or harmful.
                </li>
                <li>You must follow the terms and community guidelines of each platform you publish to, including TikTok's and Instagram's.</li>
            </ul>

            <h2>4. Third-party services</h2>
            <p>
                The Service works with third-party services (for example TikTok, Instagram/Meta, OpenAI and Google Gemini). Their terms and privacy
                policies apply to your use of them. We are not responsible for their availability or for changes they make.
            </p>

            <h2>5. Availability and changes</h2>
            <p>
                The Service is provided “as is”, without warranties. We may change, pause or end the Service or these terms. If the terms change,
                the date above is updated; continuing to use the Service means you accept the new terms.
            </p>

            <h2>6. Limitation of liability</h2>
            <p>
                To the extent the law allows, we are not liable for indirect or consequential losses, lost profits or lost data arising from the use
                of the Service or of connected platforms.
            </p>

            <h2>7. Contact</h2>
            <p>
                Questions about these terms: <template v-if="contact"><a :href="`mailto:${contact}`">{{ contact }}</a>.</template>
                <template v-else>contact the operator of this Service.</template>
            </p>
        </article>
    </PublicLayout>
</template>
