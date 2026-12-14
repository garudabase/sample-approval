<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { CheckCircle2, ClipboardCheck, Clock, FileCheck2 } from '@lucide/vue';
import Card from '@/components/ui/Card.vue';
import Badge from '@/components/ui/Badge.vue';
import Button from '@/components/ui/Button.vue';
import Skeleton from '@/components/ui/Skeleton.vue';

const props = defineProps<{
  userName: string;
}>();

interface ApprovalItem {
  id: string;
  request_number: string;
  title: string;
  category: string;
  amount: string | null;
  currency: string;
  status: string;
  created_at: string;
}

const items = ref<ApprovalItem[]>([]);
const total = ref(0);
const loading = ref(true);

const inReviewCount = computed(
  () => items.value.filter((i) => i.status === 'submitted' || i.status === 'in_review').length,
);
const pendingApprovalCount = computed(
  () => items.value.filter((i) => i.status === 'pending_approval').length,
);
const approvedCount = computed(
  () => items.value.filter((i) => i.status === 'approved').length,
);

onMounted(async () => {
  try {
    const res = await fetch('/api/approvals?limit=50');
    if (res.ok) {
      const data = await res.json();
      items.value = data.items ?? [];
      total.value = data.pagination?.total ?? items.value.length;
    }
  } finally {
    loading.value = false;
  }
});
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-xl font-bold tracking-tight">Welcome back, {{ props.userName }}</h1>
        <p class="text-sm text-muted-foreground">3-Stage Approval Workflow &bull; Maker &rarr; Reviewer &rarr; Approver</p>
      </div>
      <a href="/app/approvals">
        <Button size="sm">Open Approval Queue</Button>
      </a>
    </div>

    <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
      <Card class="p-4 space-y-1.5">
        <div class="flex items-center justify-between text-xs text-muted-foreground">
          <span>Total Requests</span>
          <FileCheck2 class="h-4 w-4 text-primary" />
        </div>
        <div class="text-2xl font-bold">{{ loading ? '—' : total }}</div>
      </Card>

      <Card class="p-4 space-y-1.5">
        <div class="flex items-center justify-between text-xs text-muted-foreground">
          <span>Stage 2: Review</span>
          <Clock class="h-4 w-4 text-amber-500" />
        </div>
        <div class="text-2xl font-bold">{{ loading ? '—' : inReviewCount }}</div>
      </Card>

      <Card class="p-4 space-y-1.5">
        <div class="flex items-center justify-between text-xs text-muted-foreground">
          <span>Stage 3: Approval</span>
          <ClipboardCheck class="h-4 w-4 text-primary" />
        </div>
        <div class="text-2xl font-bold">{{ loading ? '—' : pendingApprovalCount }}</div>
      </Card>

      <Card class="p-4 space-y-1.5">
        <div class="flex items-center justify-between text-xs text-muted-foreground">
          <span>Approved</span>
          <CheckCircle2 class="h-4 w-4 text-emerald-500" />
        </div>
        <div class="text-2xl font-bold">{{ loading ? '—' : approvedCount }}</div>
      </Card>
    </div>

    <Card class="p-5 space-y-3">
      <div class="flex items-center justify-between">
        <h2 class="text-sm font-semibold">Recent Approval Requests</h2>
        <a href="/app/approvals" class="text-xs font-medium text-primary hover:underline">View all &rarr;</a>
      </div>

      <div v-if="loading" class="space-y-2.5">
        <Skeleton class="h-12 w-full" />
        <Skeleton class="h-12 w-full" />
      </div>

      <div v-else-if="items.length === 0" class="rounded-lg border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
        No approval requests yet. Create your first request in the queue.
      </div>

      <div v-else class="divide-y divide-border">
        <a
          v-for="item in items.slice(0, 5)"
          :key="item.id"
          :href="`/app/approvals/${item.id}`"
          class="flex items-center justify-between gap-3 py-2.5 px-2 -mx-2 rounded-md hover:bg-secondary/20 transition-colors"
        >
          <div class="min-w-0">
            <div class="flex items-center gap-2">
              <span class="font-mono text-[11px] font-semibold text-primary">{{ item.request_number }}</span>
              <span class="truncate text-sm font-medium">{{ item.title }}</span>
            </div>
            <div class="text-[11px] text-muted-foreground capitalize">
              {{ item.category }}
              <span v-if="item.amount"> &bull; {{ item.currency }} {{ Number(item.amount).toLocaleString() }}</span>
            </div>
          </div>
          <Badge :variant="item.status === 'approved' ? 'success' : item.status === 'rejected' ? 'destructive' : item.status === 'pending_approval' ? 'warning' : 'secondary'">
            {{ item.status }}
          </Badge>
        </a>
      </div>
    </Card>
  </div>
</template>
