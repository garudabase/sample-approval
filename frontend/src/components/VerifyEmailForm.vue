<script setup lang="ts">
import { ref } from 'vue';
import { AlertCircle, CheckCircle2, MailCheck } from '@lucide/vue';
import Alert from './ui/Alert.vue';
import Button from './ui/Button.vue';
import Card from './ui/Card.vue';
import Input from './ui/Input.vue';

const props = defineProps<{
  labels: {
    verifyEmailTitle: string;
    verificationToken: string;
    verifyNow: string;
    verifiedOk: string;
    backToLogin: string;
  };
}>();

const token = ref('');
const loading = ref(false);
const errorMsg = ref('');
const successMsg = ref('');

async function submit() {
  loading.value = true;
  errorMsg.value = '';
  successMsg.value = '';

  try {
    const res = await fetch('/api/auth/verify-email', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ token: token.value }),
    });

    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string };
      errorMsg.value = err.detail ?? `Request failed (${res.status})`;
      return;
    }

    successMsg.value = props.labels.verifiedOk;
  } finally {
    loading.value = false;
  }
}
</script>

<template>
  <Card class="mx-auto mt-8 max-w-md p-6 sm:p-8">
    <div class="mb-6 flex items-center gap-3">
      <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-primary/15 text-primary">
        <MailCheck class="h-5 w-5" />
      </div>
      <h1 class="text-xl font-bold tracking-tight">{{ labels.verifyEmailTitle }}</h1>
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
      <div class="space-y-1.5">
        <label class="block text-sm font-medium">{{ labels.verificationToken }}</label>
        <Input v-model="token" type="text" required />
      </div>
      <Button type="submit" :disabled="loading" class="w-full">
        {{ loading ? '...' : labels.verifyNow }}
      </Button>
    </form>

    <div class="mt-6 border-t border-border pt-4 text-center text-sm">
      <a href="/login" class="text-primary hover:underline">{{ labels.backToLogin }}</a>
    </div>
  </Card>
</template>
