<script setup lang="ts">
import { computed, ref } from 'vue';
import { AlertCircle, CheckCircle2, Eye, EyeOff } from '@lucide/vue';
import Alert from './ui/Alert.vue';
import Button from './ui/Button.vue';
import Card from './ui/Card.vue';
import Input from './ui/Input.vue';

const props = defineProps<{
  labels: {
    signIn: string;
    register: string;
    email: string;
    password: string;
    mfaCode: string;
    mfaPrompt: string;
    verifyAndSignIn: string;
    noAccount: string;
    haveAccount: string;
    registeredOk: string;
    forgotPassword: string;
    verifyEmailLink: string;
    passwordStrength: string;
  };
  devQuickLogin?: {
    email: string;
    password: string;
  } | null;
}>();

const isRegister = ref(false);
const requiresMfa = ref(false);
const email = ref('');
const password = ref('');
const mfaCode = ref('');
const showPassword = ref(false);
const loading = ref(false);
const errorMsg = ref('');
const successMsg = ref('');

const strengthScore = computed(() => {
  const val = password.value;
  let score = 0;
  if (val.length >= 12) score++;
  if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
  if (/[0-9]/.test(val)) score++;
  if (/[^A-Za-z0-9]/.test(val)) score++;
  return score;
});

async function submit() {
  loading.value = true;
  errorMsg.value = '';
  successMsg.value = '';

  try {
    const endpoint = isRegister.value ? '/api/auth/register' : '/api/auth/login';
    const body = isRegister.value
      ? { email: email.value, password: password.value }
      : {
          email: email.value,
          password: password.value,
          mfaCode: mfaCode.value.trim() || null,
        };

    const res = await fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    });

    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string; error_code?: string };
      if (!isRegister.value && !requiresMfa.value && err.error_code === 'auth.mfa_required') {
        requiresMfa.value = true;
        return;
      }
      errorMsg.value = err.detail ?? `Request failed (${res.status})`;
      return;
    }

    if (isRegister.value) {
      successMsg.value = props.labels.registeredOk;
      isRegister.value = false;
      return;
    }

    window.location.href = '/app';
  } finally {
    loading.value = false;
  }
}

async function quickDevSignIn() {
  if (!props.devQuickLogin?.email || !props.devQuickLogin?.password) return;
  email.value = props.devQuickLogin.email;
  password.value = props.devQuickLogin.password;
  await submit();
}
</script>

<template>
  <Card class="mx-auto mt-8 max-w-md p-6 sm:p-8">
    <div class="mb-6 flex items-center gap-3">
      <div class="flex h-10 w-11 items-center justify-center rounded-lg bg-secondary/70 border border-border px-1.5">
        <svg viewBox="0 0 66 44" fill="none" xmlns="http://www.w3.org/2000/svg" class="h-5 w-auto text-foreground" aria-hidden="true">
          <path d="M24 0L0 22L24 44V33L12 22L24 11V0Z" fill="#EF4444" />
          <path d="M42 0L66 22L42 44V33L54 22L42 11V0Z" fill="#F59E0B" />
          <path d="M33 11L44 22L33 33L22 22L33 11Z" fill="currentColor" />
        </svg>
      </div>
      <div>
        <h1 class="text-xl font-bold tracking-tight">
          {{ isRegister ? labels.register : labels.signIn }}
        </h1>
        <p class="text-xs text-muted-foreground">GarudaBase Helpdesk</p>
      </div>
    </div>

    <Alert v-if="errorMsg" variant="destructive" class="mb-4">
      <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
      <span>{{ errorMsg }}</span>
    </Alert>

    <Alert v-if="successMsg" variant="success" class="mb-4">
      <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0" />
      <span>{{ successMsg }}</span>
    </Alert>

    <form class="space-y-4" @submit.prevent="submit">
      <template v-if="requiresMfa && !isRegister">
        <p class="text-sm text-muted-foreground">{{ labels.mfaPrompt }}</p>
        <div class="space-y-1.5">
          <label class="block text-sm font-medium text-foreground">{{ labels.mfaCode }}</label>
          <Input
            v-model="mfaCode"
            type="text"
            maxlength="6"
            pattern="[0-9]{6}"
            inputmode="numeric"
            required
            autofocus
            placeholder="123456"
            class="text-center text-lg tracking-widest"
          />
        </div>

        <Button type="submit" :disabled="loading" class="w-full">
          {{ loading ? '...' : labels.verifyAndSignIn }}
        </Button>
      </template>

      <template v-else>
        <div class="space-y-1.5">
          <label class="block text-sm font-medium text-foreground">{{ labels.email }}</label>
          <Input v-model="email" type="email" required autocomplete="email" placeholder="user@garudabase.dev" />
        </div>

        <div class="space-y-1.5">
          <label class="block text-sm font-medium text-foreground">{{ labels.password }}</label>
          <div class="relative">
            <Input
              v-model="password"
              :type="showPassword ? 'text' : 'password'"
              required
              minlength="12"
              autocomplete="current-password"
              class="pr-10"
            />
            <button
              type="button"
              aria-label="Toggle password visibility"
              class="absolute top-1/2 right-2.5 -translate-y-1/2 cursor-pointer text-muted-foreground hover:text-foreground"
              @click="showPassword = !showPassword"
            >
              <EyeOff v-if="showPassword" class="h-4 w-4" />
              <Eye v-else class="h-4 w-4" />
            </button>
          </div>

          <div v-if="isRegister && password.length > 0" class="pt-1">
            <div class="mb-1 flex justify-between text-[11px] text-muted-foreground">
              <span>{{ labels.passwordStrength }}</span>
              <span>{{ strengthScore }}/4</span>
            </div>
            <div class="grid grid-cols-4 gap-1">
              <div
                v-for="i in 4"
                :key="i"
                class="h-1.5 rounded-full transition-colors"
                :class="i <= strengthScore ? (strengthScore >= 3 ? 'bg-emerald-500' : 'bg-amber-500') : 'bg-secondary'"
              />
            </div>
          </div>
        </div>

        <Button type="submit" :disabled="loading" class="w-full">
          {{ loading ? '...' : (isRegister ? labels.register : labels.signIn) }}
        </Button>
      </template>
    </form>

    <div class="mt-4 flex justify-between text-xs text-muted-foreground">
      <a href="/forgot-password" class="hover:text-primary hover:underline">{{ labels.forgotPassword }}</a>
      <a href="/verify-email" class="hover:text-primary hover:underline">{{ labels.verifyEmailLink }}</a>
    </div>

    <div
      v-if="devQuickLogin?.email && devQuickLogin?.password && !isRegister && !requiresMfa"
      class="mt-4 rounded-lg border border-dashed border-amber-500/40 bg-amber-500/5 p-3"
    >
      <div class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-amber-500">
        Dev Quick Login
      </div>
      <Button
        type="button"
        variant="outline"
        size="sm"
        class="w-full text-xs"
        :disabled="loading"
        @click="quickDevSignIn"
      >
        Sign in as {{ devQuickLogin.email }}
      </Button>
    </div>

    <div class="mt-6 flex items-center justify-center gap-2 border-t border-border pt-4 text-sm text-muted-foreground">
      <span>{{ isRegister ? labels.haveAccount : labels.noAccount }}</span>
      <Button
        type="button"
        variant="outline"
        size="sm"
        @click="isRegister = !isRegister; requiresMfa = false; mfaCode = ''; errorMsg = ''; successMsg = '';"
      >
        {{ isRegister ? labels.signIn : labels.register }}
      </Button>
    </div>
  </Card>
</template>
