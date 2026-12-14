<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Download, Eye, FileText, Image as ImageIcon, Paperclip, Trash2, Upload } from '@lucide/vue';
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

interface AttachmentItem {
  id: string;
  original_name: string;
  mime_type: string;
  size_bytes: number;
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
  attachments: AttachmentItem[];
}

const item = ref<ApprovalDetail | null>(null);
const loading = ref(true);
const error = ref('');
const actionComment = ref('');
const acting = ref(false);
const activeAttachmentId = ref<string | null>(null);
const uploadingAttachment = ref(false);
const attachInputRef = ref<HTMLInputElement | null>(null);

const isRequester = computed(() => item.value?.requester.id === props.currentUserId);
const isReviewer = computed(() => item.value?.reviewer?.id === props.currentUserId);
const canEditAttachments = computed(
  () => isRequester.value && (item.value?.status === 'draft' || item.value?.status === 'revision_requested'),
);
const activeAttachment = computed(() => {
  const list = item.value?.attachments ?? [];
  return list.find((a) => a.id === activeAttachmentId.value) ?? list[0] ?? null;
});

function attachmentUrl(attachmentId: string): string {
  return `/api/approvals/${encodeURIComponent(props.approvalId)}/attachments/${encodeURIComponent(attachmentId)}`;
}

function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

async function handleAttachmentUpload(event: Event) {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  input.value = '';
  if (!file) return;

  uploadingAttachment.value = true;
  error.value = '';
  try {
    const fd = new FormData();
    fd.append('file', file);
    const res = await fetch(`/api/approvals/${encodeURIComponent(props.approvalId)}/attachments`, {
      method: 'POST',
      body: fd,
    });
    const data = await res.json();
    if (!res.ok) {
      error.value = data.detail || 'Failed to upload attachment.';
      return;
    }
    await loadDetail();
    activeAttachmentId.value = data.id;
  } catch {
    error.value = 'Network error while uploading attachment.';
  } finally {
    uploadingAttachment.value = false;
  }
}

async function deleteAttachment(attachmentId: string) {
  error.value = '';
  try {
    const res = await fetch(attachmentUrl(attachmentId), { method: 'DELETE' });
    if (!res.ok) {
      const data = await res.json().catch(() => ({}));
      error.value = data.detail || 'Failed to delete attachment.';
      return;
    }
    if (activeAttachmentId.value === attachmentId) {
      activeAttachmentId.value = null;
    }
    await loadDetail();
  } catch {
    error.value = 'Network error while deleting attachment.';
  }
}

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

      <!-- Supporting Documents & Preview -->
      <Card class="p-5 sm:p-6 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2">
            <Paperclip class="h-4 w-4 text-primary" />
            <h3 class="text-sm font-semibold">
              Supporting Documents ({{ item.attachments?.length ?? 0 }})
            </h3>
          </div>
          <div v-if="canEditAttachments">
            <input
              ref="attachInputRef"
              type="file"
              accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.txt,.csv,.docx,.xlsx"
              class="hidden"
              @change="handleAttachmentUpload"
            />
            <Button size="sm" variant="outline" :disabled="uploadingAttachment" @click="attachInputRef?.click()">
              <Upload class="h-3.5 w-3.5 mr-1.5" />
              {{ uploadingAttachment ? 'Uploading...' : 'Add Document' }}
            </Button>
          </div>
        </div>

        <p v-if="!item.attachments || item.attachments.length === 0" class="text-xs text-muted-foreground">
          No supporting documents attached to this request.
        </p>

        <div v-else class="grid gap-4 lg:grid-cols-12">
          <div class="space-y-2 lg:col-span-5">
            <div
              v-for="att in item.attachments"
              :key="att.id"
              class="flex items-center justify-between gap-2 rounded-lg border px-3 py-2.5 text-xs transition-colors cursor-pointer"
              :class="activeAttachment?.id === att.id ? 'border-primary bg-primary/10' : 'border-border bg-secondary/20 hover:bg-secondary/40'"
              @click="activeAttachmentId = att.id"
            >
              <div class="flex items-center gap-2 min-w-0">
                <ImageIcon v-if="att.mime_type.startsWith('image/')" class="h-4 w-4 shrink-0 text-primary" />
                <FileText v-else class="h-4 w-4 shrink-0 text-amber-400" />
                <div class="min-w-0">
                  <div class="truncate font-medium">{{ att.original_name }}</div>
                  <div class="text-[11px] text-muted-foreground">{{ formatBytes(att.size_bytes) }}</div>
                </div>
              </div>
              <div class="flex items-center gap-1 shrink-0">
                <a
                  :href="attachmentUrl(att.id)"
                  target="_blank"
                  rel="noopener"
                  class="rounded p-1 text-muted-foreground hover:bg-secondary hover:text-foreground"
                  aria-label="Open or download document"
                  @click.stop
                >
                  <Download class="h-3.5 w-3.5" />
                </a>
                <button
                  v-if="canEditAttachments"
                  type="button"
                  class="rounded p-1 text-muted-foreground hover:bg-destructive/15 hover:text-red-400"
                  aria-label="Delete document"
                  @click.stop="deleteAttachment(att.id)"
                >
                  <Trash2 class="h-3.5 w-3.5" />
                </button>
              </div>
            </div>
          </div>

          <div v-if="activeAttachment" class="lg:col-span-7">
            <div v-if="activeAttachment.mime_type.startsWith('image/')" class="overflow-hidden rounded-xl border border-border bg-black/30 flex items-center justify-center min-h-[260px] max-h-[440px]">
              <img
                :src="attachmentUrl(activeAttachment.id)"
                :alt="activeAttachment.original_name"
                class="max-h-[420px] w-auto object-contain"
              />
            </div>
            <div v-else-if="activeAttachment.mime_type === 'application/pdf'" class="overflow-hidden rounded-xl border border-border bg-background">
              <iframe
                :src="attachmentUrl(activeAttachment.id)"
                :title="activeAttachment.original_name"
                class="h-[420px] w-full"
              />
            </div>
            <div v-else class="flex flex-col items-center justify-center rounded-xl border border-border bg-secondary/20 p-6 min-h-[220px] text-center">
              <FileText class="h-10 w-10 text-primary" />
              <p class="mt-2 text-sm font-medium">{{ activeAttachment.original_name }}</p>
              <p class="mt-1 text-xs text-muted-foreground">{{ activeAttachment.mime_type }} &bull; {{ formatBytes(activeAttachment.size_bytes) }}</p>
              <a
                :href="attachmentUrl(activeAttachment.id)"
                target="_blank"
                rel="noopener"
                class="mt-3 inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-xs font-medium text-primary-foreground hover:opacity-90"
              >
                <Eye class="h-3.5 w-3.5" />
                Open / Download
              </a>
            </div>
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
