<script setup lang="ts">
import { cmsTranslate as __ } from "@/lib/i18n";
import { router, usePage } from "@inertiajs/vue3";
import axios from "axios";
import {
  Copy,
  KeyRound,
  LoaderCircle,
  ShieldCheck,
  ShieldOff,
  Smartphone,
} from "lucide-vue-next";
import { computed, ref } from "vue";
import { route } from "ziggy-js";

type Step = "idle" | "scan" | "codes";

const page = usePage();
const enabled = computed(
  () => Boolean((page.props.auth as any)?.user?.two_factor_enabled),
);

const step = ref<Step>("idle");
const password = ref("");
const code = ref("");
const qrSvg = ref("");
const secret = ref("");
const recoveryCodes = ref<string[]>([]);
const busy = ref(false);
const error = ref("");
const copied = ref(false);

function errorMessage(err: any, fallback: string): string {
  const errors = err?.response?.data?.errors;
  if (errors) return String(Object.values(errors).flat()[0] ?? fallback);
  return err?.response?.data?.message || fallback;
}

async function run(action: () => Promise<void>, fallback: string) {
  busy.value = true;
  error.value = "";
  try {
    await action();
  } catch (err) {
    error.value = errorMessage(err, fallback);
  } finally {
    busy.value = false;
  }
}

const startSetup = () =>
  run(async () => {
    const { data } = await axios.post(route("profile.two-factor.setup"), {
      password: password.value,
    });
    qrSvg.value = data.qr_svg;
    secret.value = data.secret;
    password.value = "";
    code.value = "";
    step.value = "scan";
  }, __("Could not start two-factor setup."));

const confirmSetup = () =>
  run(async () => {
    const { data } = await axios.post(route("profile.two-factor.confirm"), {
      code: code.value,
    });
    recoveryCodes.value = data.recovery_codes;
    qrSvg.value = "";
    secret.value = "";
    step.value = "codes";
    router.reload({ only: ["auth"] });
  }, __("The code is invalid."));

const regenerateCodes = () =>
  run(async () => {
    const { data } = await axios.post(
      route("profile.two-factor.recovery-codes"),
      { password: password.value },
    );
    recoveryCodes.value = data.recovery_codes;
    password.value = "";
    step.value = "codes";
  }, __("Could not create new recovery codes."));

const disable = () =>
  run(async () => {
    await axios.delete(route("profile.two-factor.destroy"), {
      data: { password: password.value },
    });
    password.value = "";
    recoveryCodes.value = [];
    step.value = "idle";
    router.reload({ only: ["auth"] });
  }, __("Could not disable two-factor authentication."));

function cancelSetup() {
  step.value = "idle";
  qrSvg.value = "";
  secret.value = "";
  code.value = "";
  error.value = "";
}

async function copyCodes() {
  try {
    await navigator.clipboard.writeText(recoveryCodes.value.join("\n"));
    copied.value = true;
    window.setTimeout(() => (copied.value = false), 2000);
  } catch {
    /* clipboard blocked: codes are still visible to copy by hand */
  }
}

const formattedSecret = computed(() => secret.value.replace(/(.{4})/g, "$1 ").trim());
</script>

<template>
  <section class="rounded-2xl border border-border bg-card/80 p-6 md:p-8 dark:bg-card/40">
    <div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
      <div>
        <h3 class="flex items-center gap-2 text-xl font-semibold text-foreground">
          <ShieldCheck class="text-primary" :size="20" />
          {{ __("Two-factor authentication") }}
        </h3>
        <p class="mt-2 max-w-2xl text-sm text-muted-foreground">
          {{
            __(
              "Protect your account with a 6-digit code from Google Authenticator, Microsoft Authenticator or any other authenticator app.",
            )
          }}
        </p>
      </div>

      <span
        class="inline-flex items-center gap-2 rounded-full border px-3 py-1 text-xs font-semibold uppercase tracking-[0.2em]"
        :class="
          enabled
            ? 'border-chart-2/30 bg-chart-2/10 text-chart-2'
            : 'border-border bg-muted text-muted-foreground'
        "
      >
        <span v-if="enabled" class="pulse-dot" />
        {{ enabled ? __("Enabled") : __("Disabled") }}
      </span>
    </div>

    <p
      v-if="error"
      class="shake mt-4 rounded-lg border border-destructive/30 bg-destructive/10 px-4 py-2 text-sm text-destructive"
      role="alert"
    >
      {{ error }}
    </p>

    <!-- Step 2: scan the QR code and confirm with a code -->
    <div
      v-if="step === 'scan'"
      class="mt-6 grid gap-6 rounded-2xl border border-border bg-background/60 p-5 md:grid-cols-[auto_1fr]"
    >
      <div
        class="mx-auto rounded-xl bg-white p-3 shadow-lg shadow-primary/10 [&_svg]:h-48 [&_svg]:w-48"
        v-html="qrSvg"
      />
      <div class="space-y-4">
        <ol class="list-decimal space-y-1 pl-5 text-sm text-muted-foreground">
          <li>{{ __("Open Google Authenticator (or another authenticator app) on your phone.") }}</li>
          <li>{{ __("Tap + and scan this QR code.") }}</li>
          <li>{{ __("Enter the 6-digit code the app shows.") }}</li>
        </ol>
        <div>
          <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
            {{ __("Can't scan? Enter this key manually") }}
          </p>
          <code class="mt-1 block select-all break-all rounded-lg bg-muted px-3 py-2 font-mono text-sm text-foreground">
            {{ formattedSecret }}
          </code>
        </div>
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="confirmSetup">
          <label class="flex-1">
            <span class="mb-1 block text-sm font-medium text-foreground">{{ __("Code") }}</span>
            <input
              v-model="code"
              inputmode="numeric"
              autocomplete="one-time-code"
              maxlength="7"
              placeholder="123456"
              class="input-glow block w-full rounded-lg border border-border bg-input px-4 py-2.5 text-center font-mono text-lg tracking-[0.4em] text-foreground"
              required
            />
          </label>
          <button
            type="submit"
            :disabled="busy || code.replace(/\s/g, '').length !== 6"
            class="btn-sheen inline-flex items-center gap-2 rounded-lg px-5 py-2.5 text-sm font-semibold text-primary-foreground disabled:opacity-50"
          >
            <LoaderCircle v-if="busy" :size="16" class="animate-spin" />
            {{ __("Confirm") }}
          </button>
          <button
            type="button"
            class="px-2 py-2.5 text-sm text-muted-foreground hover:text-foreground"
            @click="cancelSetup"
          >
            {{ __("Cancel") }}
          </button>
        </form>
      </div>
    </div>

    <!-- Step 3: show recovery codes once -->
    <div
      v-else-if="step === 'codes'"
      class="mt-6 rounded-2xl border border-chart-2/30 bg-chart-2/5 p-5"
    >
      <p class="flex items-center gap-2 font-semibold text-foreground">
        <KeyRound :size="18" class="text-chart-2" />
        {{ __("Save your recovery codes") }}
      </p>
      <p class="mt-1 text-sm text-muted-foreground">
        {{
          __(
            "Each code works once if you lose your phone. They will not be shown again, so store them somewhere safe.",
          )
        }}
      </p>
      <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
        <code
          v-for="(recoveryCode, index) in recoveryCodes"
          :key="recoveryCode"
          class="option-in rounded-lg bg-background px-3 py-2 text-center font-mono text-sm text-foreground"
          :style="{ '--opt-delay': `${index * 50}ms` }"
        >
          {{ recoveryCode }}
        </code>
      </div>
      <div class="mt-4 flex flex-wrap gap-3">
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg border border-border px-4 py-2 text-sm text-foreground hover:border-primary"
          @click="copyCodes"
        >
          <Copy :size="15" />
          {{ copied ? __("Copied!") : __("Copy codes") }}
        </button>
        <button
          type="button"
          class="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground"
          @click="step = 'idle'; recoveryCodes = []"
        >
          {{ __("I've saved them") }}
        </button>
      </div>
    </div>

    <!-- Step 1 (disabled) or management (enabled): password-protected actions -->
    <form
      v-else
      class="mt-6 rounded-2xl border border-border bg-background/60 p-5"
      @submit.prevent="enabled ? disable() : startSetup()"
    >
      <label class="block">
        <span class="mb-1 block text-sm font-medium text-foreground">
          {{ __("Current password") }}
        </span>
        <input
          v-model="password"
          type="password"
          autocomplete="current-password"
          class="input-glow block w-full rounded-lg border border-border bg-input px-4 py-2.5 text-foreground md:max-w-sm"
          required
        />
        <span class="mt-1 block text-xs text-muted-foreground">
          {{ __("Confirm your password to change two-factor settings.") }}
        </span>
      </label>

      <div class="mt-5 flex flex-wrap gap-3">
        <template v-if="!enabled">
          <button
            type="submit"
            :disabled="busy || !password"
            class="btn-sheen inline-flex items-center gap-2 rounded-lg px-5 py-2.5 text-sm font-semibold text-primary-foreground disabled:opacity-50"
          >
            <LoaderCircle v-if="busy" :size="16" class="animate-spin" />
            <Smartphone v-else :size="16" />
            {{ __("Set up authenticator app") }}
          </button>
        </template>
        <template v-else>
          <button
            type="button"
            :disabled="busy || !password"
            class="inline-flex items-center gap-2 rounded-lg border border-border px-4 py-2.5 text-sm text-foreground hover:border-primary disabled:opacity-50"
            @click="regenerateCodes"
          >
            <KeyRound :size="16" />
            {{ __("New recovery codes") }}
          </button>
          <button
            type="submit"
            :disabled="busy || !password"
            class="inline-flex items-center gap-2 rounded-lg bg-destructive px-4 py-2.5 text-sm font-semibold text-destructive-foreground disabled:opacity-50"
          >
            <LoaderCircle v-if="busy" :size="16" class="animate-spin" />
            <ShieldOff v-else :size="16" />
            {{ __("Disable two-factor") }}
          </button>
        </template>
      </div>
    </form>
  </section>
</template>
