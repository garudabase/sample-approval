<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import Badge from '@/components/ui/Badge.vue';
import Alert from '@/components/ui/Alert.vue';
import Skeleton from '@/components/ui/Skeleton.vue';

const props = defineProps<{
  approvalId: string;
  currentUserId: string;
  canReview: boolean;
  canApprove: boolean;
}>();

interface UserRef {
  id: string;
  email: string;
  full_name: string | null;
}

interface HistoryEntry {
  id: string;
  stage: string;
  action: string;
  comment: string | null;
  actor: UserRef;
  created_at: string;
}

interface ApprovalDetail {
  id: string;
  request_number: string;
  title: string;
  category: string;
  amount: string | null;
  currency: string;
  payload_summary: string;
  status: string;
  requester: UserRef;
  reviewer: UserRef | null;
  approver: UserRef | null;
  created_at: string;
  history: HistoryEntry[];
}

const item = ref<ApprovalDetail | null>(null);
const loading = ref(true);
const error = ref('');
const actionComment = ref('');
const acting = ref(false);

const isRequester = computed(() => item.value?.requester.id === props.currentUserId);
const isReviewer = computed(() => item.value?.reviewer?.id === props.currentUserId);

const stageStep = computed(() => {
  const s = item.value?.status;
  if (s === 'draft' || s === 'revision_requested') return 1;
  if (s === 'submitted' || s === 'in_review') return 2;
  if (s === 'pending_approval' || s === 'approved' || s === 'rejected') return 3;
  return 1;
});

async function loadDetail() {
  loading.value = true;
  error.value = '';
  try {
    const res = await fetch(`/api/approvals/${encodeURIComponent(props.approvalId)}`);
    const data = await res.json();
    if (!res.ok) {
      error.value = data.detail || 'Failed to load approval request.';
      return;
    }
    item.value = data;
  } catch {
    error.value = 'Network error while loading request.';
  } finally {
    loading.value = false;
  }
}

async function triggerTransition(action: string) {
  acting.value = true;
  error.value = '';
  try {
    const res = await fetch(`/api/approvals/${encodeURIComponent(props.approvalId)}/transition`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        action,
        comment: actionComment.value.trim() || null,
      }),
    });
    const data = await res.json();
    if (!res.ok) {
      error.value = data.detail || 'Transition denied.';
      return;
    }
    actionComment.value = '';
    item.value = data;
  } catch {
    error.value = 'Network error while updating stage.';
  } finally {
    acting.value = false;
  }
}

onMounted(loadDetail);
</script>

<template>
  <div class="space-y-6">
    <nav class="flex items-center gap-2 text-xs text-muted-foreground">
      <a href="/app" class="hover:text-foreground">Dashboard</a>
      <span>/</span>
      <a href="/app/approvals" class="hover:text-foreground">Approvals</a>
      <span>/</span>
      <span class="font-mono text-foreground">{{ item?.request_number ?? approvalId }}</span>
    </nav>

    <Alert v-if="error" variant="destructive">{{ error }}</Alert>

    <Card v-if="loading" class="space-y-3 p-6">
      <Skeleton class="h-6 w-1/3" />
      <Skeleton class="h-24 w-full" />
    </Card>

    <template v-else-if="item">
      <!-- 3-Stage Stepper -->
      <Card class="p-4 sm:p-5">
        <div class="grid gap-3 sm:grid-cols-3">
          <div :class="['rounded-lg border p-3', stageStep >= 1 ? 'border-primary/40 bg-primary/5' : 'border-border']">
            <div class="text-[11px] font-semibold uppercase text-primary">Stage 1 &bull; Requester</div>
            <div class="mt-0.5 text-xs font-medium truncate">{{ item.requester.full_name || item.requester.email }}</div>
          </div>
          <div :class="['rounded-lg border p-3', stageStep >= 2 ? 'border-amber-500/40 bg-amber-500/5' : 'border-border opacity-60']">
            <div class="text-[11px] font-semibold uppercase text-amber-500">Stage 2 &bull; Reviewer</div>
            <div class="mt-0.5 text-xs font-medium truncate">{{ item.reviewer ? (item.reviewer.full_name || item.reviewer.email) : 'Awaiting Reviewer' }}</div>
          </div>
          <div :class="['rounded-lg border p-3', stageStep >= 3 ? 'border-emerald-500/40 bg-emerald-500/5' : 'border-border opacity-60']">
            <div class="text-[11px] font-semibold uppercase text-emerald-500">Stage 3 &bull; Approver</div>
            <div class="mt-0.5 text-xs font-medium truncate">{{ item.approver ? (item.approver.full_name || item.approver.email) : 'Awaiting Approver' }}</div>
          </div>
        </div>
      </Card>

      <Card class="p-5 sm:p-6 space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
          <div class="space-y-1">
            <div class="flex flex-wrap items-center gap-2">
              <span class="font-mono text-xs font-semibold text-primary">{{ item.request_number }}</span>
              <Badge>{{ item.category }}</Badge>
              <Badge variant="secondary">{{ item.status }}</Badge>
              <Badge v-if="item.amount" variant="warning">{{ item.currency }} {{ Number(item.amount).toLocaleString() }}</Badge>
            </div>
            <h2 class="text-xl font-bold">{{ item.title }}</h2>
          </div>
        </div>

        <div class="rounded-lg border border-border bg-secondary/20 p-4 text-sm whitespace-pre-wrap">
          {{ item.payload_summary }}
        </div>

        <!-- Stage Action Panel -->
        <div v-if="!['approved', 'rejected'].includes(item.status)" class="border-t border-border pt-4 space-y-3">
          <textarea
            v-model="actionComment"
            rows="2"
            placeholder="Optional review/approval comment..."
            class="w-full rounded-lg border border-border bg-background px-3 py-2 text-base md:text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-primary/40"
          />

          <div class="flex flex-wrap gap-2">
            <!-- Stage 1 Maker actions -->
            <Button
              v-if="isRequester && (item.status === 'draft' || item.status === 'revision_requested')"
              size="sm"
              :disabled="acting"
              @click="triggerTransition(item.status === 'draft' ? 'submit' : 'resubmit')"
            >
              {{ item.status === 'draft' ? 'Submit for Review' : 'Resubmit Request' }}
            </Button>

            <!-- Stage 2 Reviewer actions (SoD: not requester) -->
            <template v-if="canReview && !isRequester && (item.status === 'submitted' || item.status === 'in_review')">
              <Button
                v-if="item.status === 'submitted'"
                size="sm"
                variant="secondary"
                :disabled="acting"
                @click="triggerTransition('start_review')"
              >
                Start Review
              </Button>
              <Button size="sm" :disabled="acting" @click="triggerTransition('forward_to_approver')">
                Forward to Approver
              </Button>
              <Button size="sm" variant="outline" :disabled="acting" @click="triggerTransition('request_revision')">
                Request Revision
              </Button>
              <Button size="sm" variant="destructive" :disabled="acting" @click="triggerTransition('reject')">
                Reject
              </Button>
            </template>

            <!-- Stage 3 Approver actions (SoD: not requester AND not reviewer) -->
            <template v-if="canApprove && !isRequester && !isReviewer && item.status === 'pending_approval'">
              <Button size="sm" :disabled="acting" @click="triggerTransition('approve')">
                Final Approve
              </Button>
              <Button size="sm" variant="destructive" :disabled="acting" @click="triggerTransition('reject')">
                Final Reject
              </Button>
            </template>
          </div>
        </div>
      </Card>

      <!-- History Timeline -->
      <div class="space-y-3">
        <h3 class="text-sm font-semibold text-muted-foreground uppercase tracking-wide">
          Audit &amp; Stage History ({{ item.history.length }})
        </h3>
        <Card v-for="h in item.history" :key="h.id" class="p-4 space-y-1">
          <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-2 font-medium">
              <Badge variant="secondary">{{ h.stage }}</Badge>
              <span class="font-semibold text-foreground">{{ h.action }}</span>
              <span class="text-muted-foreground">by {{ h.actor.full_name || h.actor.email }}</span>
            </div>
            <span class="text-muted-foreground">{{ new Date(h.created_at).toLocaleString() }}</span>
          </div>
          <p v-if="h.comment" class="text-sm text-muted-foreground">{{ h.comment }}</p>
        </Card>
      </div>
    </template>
  </div>
</template>
