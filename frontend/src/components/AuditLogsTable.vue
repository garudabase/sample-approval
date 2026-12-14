<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { AlertCircle, FileText, Search } from '@lucide/vue';
import Alert from './ui/Alert.vue';
import Badge from './ui/Badge.vue';
import Button from './ui/Button.vue';
import Card from './ui/Card.vue';
import Input from './ui/Input.vue';
import Skeleton from './ui/Skeleton.vue';

interface AuditItem {
  id: string;
  trace_id: string;
  actor_id: string | null;
  event: string;
  target_type: string;
  target_id: string;
  outcome: string;
  created_at: string;
}

defineProps<{
  labels: {
    auditLogs: string;
    prev: string;
    next: string;
  };
}>();

const logs = ref<AuditItem[]>([]);
const page = ref(1);
const totalPages = ref(1);
const loading = ref(true);
const errorMsg = ref('');
const filterQuery = ref('');

const filteredLogs = computed(() => {
  const q = filterQuery.value.trim().toLowerCase();
  if (!q) return logs.value;
  return logs.value.filter(
    (item) =>
      item.event.toLowerCase().includes(q) ||
      item.target_type.toLowerCase().includes(q) ||
      item.outcome.toLowerCase().includes(q) ||
      item.trace_id.toLowerCase().includes(q),
  );
});

async function load(targetPage: number) {
  loading.value = true;
  errorMsg.value = '';
  try {
    const res = await fetch(`/api/audit-logs?page=${targetPage}&per_page=20`);
    if (res.status === 401) {
      window.location.href = '/login';
      return;
    }
    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string };
      errorMsg.value = err.detail ?? `Access denied (${res.status})`;
      return;
    }
    const data = (await res.json()) as {
      audit_logs?: AuditItem[];
      meta?: { page: number; total_pages: number };
    };
    logs.value = data.audit_logs ?? [];
    page.value = data.meta?.page ?? 1;
    totalPages.value = data.meta?.total_pages ?? 1;
  } finally {
    loading.value = false;
  }
}

onMounted(() => load(1));
</script>

<template>
  <Card class="p-4 sm:p-6">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-2.5">
        <FileText class="h-5 w-5 text-primary" />
        <h1 class="text-lg font-semibold">{{ labels.auditLogs }}</h1>
      </div>
      <div class="flex items-center gap-2 text-xs text-muted-foreground">
        <span>{{ page }} / {{ totalPages }}</span>
        <Button variant="outline" size="sm" :disabled="page <= 1 || loading" @click="load(page - 1)">
          {{ labels.prev }}
        </Button>
        <Button variant="outline" size="sm" :disabled="page >= totalPages || loading" @click="load(page + 1)">
          {{ labels.next }}
        </Button>
      </div>
    </div>

    <div class="relative mb-4">
      <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
      <Input v-model="filterQuery" type="search" placeholder="Filter event, target, outcome, or trace ID..." class="pl-9" />
    </div>

    <Alert v-if="errorMsg" variant="destructive">
      <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
      <span>{{ errorMsg }}</span>
    </Alert>

    <div v-else-if="loading" class="space-y-2.5">
      <Skeleton class="h-14 w-full" />
      <Skeleton class="h-14 w-full" />
      <Skeleton class="h-14 w-full" />
    </div>

    <div v-else class="space-y-2.5">
      <div
        v-for="item in filteredLogs"
        :key="item.id"
        class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 rounded-lg border border-border bg-background/60 p-3.5 text-sm"
      >
        <div class="min-w-0">
          <div class="font-medium text-foreground break-all">{{ item.event }}</div>
          <div class="mt-0.5 text-xs text-muted-foreground font-mono break-all">
            {{ item.target_type }}:{{ item.target_id }} &bull; trace: {{ item.trace_id }}
          </div>
        </div>
        <div class="flex shrink-0 items-center gap-2">
          <Badge :variant="item.outcome === 'success' ? 'success' : item.outcome === 'denied' ? 'warning' : 'destructive'">
            {{ item.outcome }}
          </Badge>
          <span class="text-xs text-muted-foreground">{{ new Date(item.created_at).toLocaleString() }}</span>
        </div>
      </div>
    </div>
  </Card>
</template>
