<script setup lang="ts">
import GuestLayout from "@/Layouts/GuestLayout.vue";
import InputError from "@/components/InputError.vue";
import PrimaryButton from "@/components/PrimaryButton.vue";
import { cmsTranslate as __ } from "@/lib/i18n";
import { Head, Link, useForm } from "@inertiajs/vue3";
import { ShieldCheck } from "lucide-vue-next";
import { nextTick, ref } from "vue";
import { route } from "ziggy-js";

const useRecovery = ref(false);
const shaking = ref(false);
const codeInput = ref<HTMLInputElement | null>(null);
const recoveryInput = ref<HTMLInputElement | null>(null);

const form = useForm({
  code: "",
  recovery_code: "",
});

async function toggleMode() {
  useRecovery.value = !useRecovery.value;
  form.clearErrors();
  form.reset();
  await nextTick();
  (useRecovery.value ? recoveryInput.value : codeInput.value)?.focus();
}

const submit = () => {
  form
    .transform((data) =>
      useRecovery.value
        ? { recovery_code: data.recovery_code }
        : { code: data.code },
    )
    .post(route("two-factor.challenge.store"), {
      onError: () => {
        shaking.value = false;
        requestAnimationFrame(() => (shaking.value = true));
        window.setTimeout(() => (shaking.value = false), 550);
        form.reset();
      },
    });
};
</script>

<template>
  <GuestLayout :shake="shaking">
    <Head :title="__('Two-factor authentication')" />

    <div class="mb-6 flex items-center gap-3">
      <span
        class="flex h-11 w-11 items-center justify-center rounded-xl bg-primary/15 text-primary"
      >
        <ShieldCheck :size="22" />
      </span>
      <div>
        <h2 class="text-xl font-semibold text-foreground">
          {{ __("Two-factor authentication") }}
        </h2>
        <p class="text-sm text-muted-foreground">
          {{
            useRecovery
              ? __("Enter one of your recovery codes.")
              : __("Enter the 6-digit code from your authenticator app.")
          }}
        </p>
      </div>
    </div>

    <form class="space-y-5" @submit.prevent="submit">
      <div v-if="!useRecovery">
        <input
          ref="codeInput"
          v-model="form.code"
          inputmode="numeric"
          autocomplete="one-time-code"
          maxlength="7"
          placeholder="123456"
          autofocus
          required
          :aria-label="__('Code')"
          class="block w-full text-center font-mono text-2xl tracking-[0.5em] text-foreground"
        />
        <InputError class="mt-2" :message="form.errors.code" />
      </div>

      <div v-else>
        <input
          ref="recoveryInput"
          v-model="form.recovery_code"
          autocomplete="one-time-code"
          placeholder="abcde-fghij"
          required
          :aria-label="__('Recovery code')"
          class="block w-full text-center font-mono text-lg text-foreground"
        />
        <InputError class="mt-2" :message="form.errors.recovery_code" />
      </div>

      <PrimaryButton
        class="flex w-full items-center justify-center text-sm"
        :class="{ 'opacity-60': form.processing }"
        :disabled="form.processing"
      >
        {{ __("Verify") }}
      </PrimaryButton>

      <div class="flex items-center justify-between text-sm">
        <button
          type="button"
          class="text-primary underline decoration-primary/50 underline-offset-2 hover:decoration-primary"
          @click="toggleMode"
        >
          {{ useRecovery ? __("Use authenticator code") : __("Use a recovery code") }}
        </button>
        <Link
          :href="route('login')"
          class="text-muted-foreground hover:text-foreground"
        >
          {{ __("Back to login") }}
        </Link>
      </div>
    </form>
  </GuestLayout>
</template>
