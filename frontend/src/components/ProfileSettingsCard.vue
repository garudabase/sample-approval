<script setup lang="ts">
import { ref } from 'vue';
import { AlertCircle, CheckCircle2, Upload, UserCog } from '@lucide/vue';
import Alert from './ui/Alert.vue';
import Button from './ui/Button.vue';
import Card from './ui/Card.vue';
import Input from './ui/Input.vue';

const props = defineProps<{
  initialFullName: string;
  hasAvatar: boolean;
  labels: {
    profileTitle: string;
    fullName: string;
    saveProfile: string;
    profileSavedOk: string;
    changePasswordTitle: string;
    currentPassword: string;
    newPassword: string;
    updatePassword: string;
    passwordChangedOk: string;
    avatarLabel: string;
    uploadAvatar: string;
    avatarUpdatedOk: string;
    avatarHint: string;
  };
}>();

const fullName = ref(props.initialFullName);
const currentPassword = ref('');
const newPassword = ref('');
const avatarUrl = ref(props.hasAvatar ? '/api/auth/avatar' : '');
const selectedFile = ref<File | null>(null);
const savingProfile = ref(false);
const savingPass = ref(false);
const uploading = ref(false);
const errorMsg = ref('');
const successMsg = ref('');

function onFileChange(event: Event) {
  const input = event.target as HTMLInputElement;
  selectedFile.value = input.files?.[0] ?? null;
}

async function uploadAvatar() {
  if (!selectedFile.value) return;
  uploading.value = true;
  errorMsg.value = '';
  successMsg.value = '';
  try {
    const fd = new FormData();
    fd.append('file', selectedFile.value);
    const res = await fetch('/api/auth/avatar', { method: 'POST', body: fd });
    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string };
      errorMsg.value = err.detail ?? `Upload failed (${res.status})`;
      return;
    }
    avatarUrl.value = `/api/auth/avatar?t=${Date.now()}`;
    selectedFile.value = null;
    successMsg.value = props.labels.avatarUpdatedOk;
  } finally {
    uploading.value = false;
  }
}

async function saveProfile() {
  savingProfile.value = true;
  errorMsg.value = '';
  successMsg.value = '';
  try {
    const res = await fetch('/api/auth/me', {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ fullName: fullName.value }),
    });
    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string };
      errorMsg.value = err.detail ?? `Failed (${res.status})`;
      return;
    }
    successMsg.value = props.labels.profileSavedOk;
  } finally {
    savingProfile.value = false;
  }
}

async function changePassword() {
  savingPass.value = true;
  errorMsg.value = '';
  successMsg.value = '';
  try {
    const res = await fetch('/api/auth/change-password', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        currentPassword: currentPassword.value,
        newPassword: newPassword.value,
      }),
    });
    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string };
      errorMsg.value = err.detail ?? `Failed (${res.status})`;
      return;
    }
    successMsg.value = props.labels.passwordChangedOk;
    currentPassword.value = '';
    newPassword.value = '';
  } finally {
    savingPass.value = false;
  }
}
</script>

<template>
  <Card class="mb-6 p-6">
    <div class="mb-4 flex items-center gap-2.5">
      <UserCog class="h-5 w-5 text-primary" />
      <h2 class="text-lg font-semibold tracking-tight">{{ labels.profileTitle }}</h2>
    </div>

    <Alert v-if="errorMsg" variant="destructive" class="mb-4">
      <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
      <span>{{ errorMsg }}</span>
    </Alert>

    <Alert v-if="successMsg" variant="success" class="mb-4">
      <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0" />
      <span>{{ successMsg }}</span>
    </Alert>

    <div class="mb-6 flex flex-wrap items-center gap-4 border-b border-border pb-6">
      <img
        v-if="avatarUrl"
        :src="avatarUrl"
        alt="Profile Avatar"
        class="h-16 w-16 rounded-full border border-border object-cover"
      />
      <div
        v-else
        class="flex h-16 w-16 items-center justify-center rounded-full border border-border bg-secondary text-lg font-bold text-muted-foreground"
      >
        {{ (fullName || 'U').charAt(0).toUpperCase() }}
      </div>

      <div class="space-y-2">
        <div class="text-sm font-medium">{{ labels.avatarLabel }}</div>
        <div class="flex flex-wrap items-center gap-2">
          <input
            type="file"
            accept="image/jpeg,image/png,image/webp"
            class="text-xs text-muted-foreground file:mr-2 file:cursor-pointer file:rounded-md file:border file:border-border file:bg-secondary file:px-2.5 file:py-1.5 file:text-xs file:font-medium file:text-foreground"
            @change="onFileChange"
          />
          <Button type="button" size="sm" variant="outline" :disabled="!selectedFile || uploading" @click="uploadAvatar">
            <Upload class="h-3.5 w-3.5" />
            {{ uploading ? '...' : labels.uploadAvatar }}
          </Button>
        </div>
        <div class="text-xs text-muted-foreground">{{ labels.avatarHint }}</div>
      </div>
    </div>

    <div class="grid gap-6 md:grid-cols-2">
      <form class="space-y-3" @submit.prevent="saveProfile">
        <div class="space-y-1.5">
          <label class="block text-sm font-medium">{{ labels.fullName }}</label>
          <Input v-model="fullName" type="text" maxlength="120" placeholder="Supardi" />
        </div>
        <Button type="submit" :disabled="savingProfile" size="sm">
          {{ savingProfile ? '...' : labels.saveProfile }}
        </Button>
      </form>

      <form class="space-y-3 border-t border-border pt-4 md:border-t-0 md:border-l md:pt-0 md:pl-6" @submit.prevent="changePassword">
        <div class="text-sm font-medium">{{ labels.changePasswordTitle }}</div>
        <Input v-model="currentPassword" type="password" required :placeholder="labels.currentPassword" />
        <Input v-model="newPassword" type="password" required minlength="12" :placeholder="labels.newPassword" />
        <Button type="submit" variant="outline" :disabled="savingPass" size="sm">
          {{ savingPass ? '...' : labels.updatePassword }}
        </Button>
      </form>
    </div>
  </Card>
</template>
