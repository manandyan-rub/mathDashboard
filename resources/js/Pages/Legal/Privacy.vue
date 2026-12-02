<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { Head } from '@inertiajs/vue3';

defineProps({ contact: String, updated: String, appUrl: String });
</script>

<template>
    <Head title="Privacy Policy" />
    <PublicLayout>
        <article class="prose-legal">
            <h1>Privacy Policy</h1>
            <p class="updated">Last updated: {{ updated }}</p>

            <p>This policy explains what {{ $page.props.appName }} (“the Service”, at {{ appUrl }}) collects, why, and the choices you have.</p>

            <h2>1. What we collect</h2>
            <ul>
                <li><strong>Your account:</strong> name, email address and password (stored only as a secure hash).</li>
                <li>
                    <strong>Connected social media accounts:</strong> when you connect Instagram or TikTok, we receive and store the account's ID,
                    username, display name and profile picture, the access and refresh tokens the platform issues, and the publishing options the
                    platform allows (for TikTok, for example, the privacy levels you may choose).
                </li>
                <li><strong>Content you create:</strong> feeds and channels you add, the posts, images, captions, videos and reels made in the Service.</li>
            </ul>

            <h2>2. How we use it</h2>
            <ul>
                <li>To create posts and publish them to the accounts you connected, when you or your rules ask for it.</li>
                <li>To show you your posts, their status and links to the published posts.</li>
                <li>We do not sell your data and do not use it for advertising.</li>
            </ul>

            <h2>3. TikTok data</h2>
            <p>
                With TikTok Login Kit we request only the permissions needed to identify the connected account (<code>user.info.basic</code>) and to
                publish content you choose to post (<code>video.publish</code>). TikTok data is used only to publish your posts and show their status
                in the Service. It is not shared with anyone else.
            </p>

            <h2>4. Who processes data</h2>
            <p>To provide its features the Service sends data to these providers, only when the related feature is used:</p>
            <ul>
                <li><strong>TikTok and Instagram (Meta):</strong> the images, videos and captions you publish.</li>
                <li><strong>OpenAI and Google Gemini:</strong> article text and slide text, when you use AI design, AI scripts or voice-over reels.</li>
            </ul>

            <h2>5. Security and storage</h2>
            <ul>
                <li>Access tokens are stored encrypted. Pages that show your data require signing in.</li>
                <li>Images and videos made for posting are stored at public addresses so the platforms can download them. Downloaded videos are deleted after they are published.</li>
            </ul>

            <h2>6. How long we keep data and your choices</h2>
            <ul>
                <li>Disconnecting a social media account in the Service deletes its stored tokens and its posts in the Service.</li>
                <li>You can also revoke the Service's access in your TikTok or Instagram settings at any time.</li>
                <li>You can delete your account in your profile settings; this deletes your data from the Service.</li>
            </ul>

            <h2>7. Contact</h2>
            <p>
                Privacy questions or requests: <template v-if="contact"><a :href="`mailto:${contact}`">{{ contact }}</a>.</template>
                <template v-else>contact the operator of this Service.</template>
            </p>
        </article>
    </PublicLayout>
</template>
