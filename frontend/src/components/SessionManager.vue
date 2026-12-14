<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { Laptop, LogOut, Trash2 } from '@lucide/vue';
import Button from './ui/Button.vue';
import Card from './ui/Card.vue';
import Skeleton from './ui/Skeleton.vue';

interface SessionItem {
  id: string;
  ip_address: string | null;
  user_agent: string | null;
  last_seen_at: string;
  expires_at: string;
}

defineProps<{
  labels: {
    activeSessions: string;
    revoke: string;
    revokeAll: string;
    signOut: string;
  };
}>();

const sessions = ref<SessionItem[]>([]);
const loading = ref(true);

async function loadSessions() {
  loading.value = true;
  try {
    const res = await fetch('/api/sessions');
    if (res.status === 401) {
      window.location.href = '/login';
      return;
    }
    const data = (await res.json()) as { sessions?: SessionItem[] };
    sessions.value = data.sessions ?? [];
  } finally {
    loading.value = false;
  }
}

async function revoke(id: string) {
  await fetch(`/api/sessions?id=${encodeURIComponent(id)}`, { method: 'DELETE' });
  await loadSessions();
}

async function revokeAll() {
  await fetch('/api/sessions', { method: 'DELETE' });
  window.location.href = '/login';
}

async function logout() {
  await fetch('/api/auth/logout', { method: 'POST' });
  window.location.href = '/login';
}

onMounted(loadSessions);
</script>

<template>
  <Card class="p-6">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
      <h2 class="text-lg font-semibold tracking-tight">{{ labels.activeSessions }}</h2>
      <div class="flex items-center gap-2">
        <Button variant="destructive" size="sm" type="button" @click="revokeAll">
          <Trash2 class="h-3.5 w-3.5" />
          {{ labels.revokeAll }}
        </Button>
        <Button variant="outline" size="sm" type="button" @click="logout">
          <LogOut class="h-3.5 w-3.5" />
          {{ labels.signOut }}
        </Button>
      </div>
    </div>

    <div v-if="loading" class="space-y-3">
      <Skeleton class="h-16 w-full" />
      <Skeleton class="h-16 w-full" />
    </div>

    <div v-else class="space-y-3">
      <div
        v-for="s in sessions"
        :key="s.id"
        class="flex items-center justify-between gap-4 rounded-lg border border-border bg-background/60 p-4"
      >
        <div class="flex items-start gap-3">
          <div class="mt-0.5 rounded-md bg-secondary p-2 text-muted-foreground">
            <Laptop class="h-4 w-4" />
          </div>
          <div>
            <div class="text-sm font-medium text-foreground">{{ s.ip_address ?? 'unknown' }}</div>
            <div class="text-xs text-muted-foreground">{{ s.user_agent ?? 'N/A' }}</div>
          </div>
        </div>
        <Button variant="destructive" size="sm" type="button" @click="revoke(s.id)">
          {{ labels.revoke }}
        </Button>
      </div>
    </div>
  </Card>
</template>
