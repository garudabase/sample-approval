<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { ArrowLeft, FileSpreadsheet, FileText, Image as ImageIcon, Paperclip, Upload, X } from '@lucide/vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import Input from '@/components/ui/Input.vue';
import { parseProblemDetails } from '@/lib/errors';

interface QueuedFile {
  id: string;
  file: File;
  url: string;
  kind: 'image' | 'pdf' | 'text' | 'other';
  textPreview?: string;
}

const ALLOWED_TYPES = new Set([
  'image/jpeg',
  'image/png',
  'image/webp',
  'image/gif',
  'application/pdf',
  'text/plain',
  'text/csv',
  'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
  'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
]);
const MAX_FILE_BYTES = 10 * 1024 * 1024;

const title = ref('');
const category = ref<'procurement' | 'expense' | 'access' | 'change' | 'general'>('procurement');
const payloadSummary = ref('');

const files = ref<QueuedFile[]>([]);
const activeFileId = ref<string | null>(null);
const isDragging = ref(false);
const fileInputRef = ref<HTMLInputElement | null>(null);

const submitting = ref(false);
const uploadProgress = ref('');
const generalError = ref('');
const fileError = ref('');
const fieldErrors = ref<Record<string, string>>({});

const activeFile = computed(() =>
  files.value.find((item) => item.id === activeFileId.value) ?? files.value[0] ?? null,
);

function detectKind(file: File): QueuedFile['kind'] {
  if (file.type.startsWith('image/')) return 'image';
  if (file.type === 'application/pdf') return 'pdf';
  if (file.type === 'text/plain' || file.type === 'text/csv') return 'text';
  return 'other';
}

function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

async function addFiles(list: FileList | null) {
  if (!list || list.length === 0) return;
  fileError.value = '';

  for (const file of Array.from(list)) {
    if (!ALLOWED_TYPES.has(file.type)) {
      fileError.value = `Unsupported file "${file.name}". Allowed: JPG, PNG, WEBP, GIF, PDF, TXT, CSV, DOCX, XLSX.`;
      continue;
    }
    if (file.size > MAX_FILE_BYTES) {
      fileError.value = `File "${file.name}" exceeds the 10 MB limit.`;
      continue;
    }

    const id = `${Date.now()}_${Math.random().toString(36).slice(2, 8)}`;
    const kind = detectKind(file);
    const url = URL.createObjectURL(file);
    let textPreview: string | undefined;

    if (kind === 'text') {
      try {
        textPreview = (await file.text()).slice(0, 4000);
      } catch {
        textPreview = undefined;
      }
    }

    files.value.push({ id, file, url, kind, textPreview });
    activeFileId.value = id;
  }
}

function onFileInputChange(event: Event) {
  const input = event.target as HTMLInputElement;
  void addFiles(input.files);
  input.value = '';
}

function onDrop(event: DragEvent) {
  isDragging.value = false;
  void addFiles(event.dataTransfer?.files ?? null);
}

function removeFile(id: string) {
  const idx = files.value.findIndex((f) => f.id === id);
  if (idx === -1) return;
  URL.revokeObjectURL(files.value[idx].url);
  files.value.splice(idx, 1);
  if (activeFileId.value === id) {
    activeFileId.value = files.value[0]?.id ?? null;
  }
}

onBeforeUnmount(() => {
  for (const item of files.value) {
    URL.revokeObjectURL(item.url);
  }
});

async function submitRequest(submitForReview: boolean) {
  submitting.value = true;
  generalError.value = '';
  fileError.value = '';
  fieldErrors.value = {};
  uploadProgress.value = '';

  try {
    const createRes = await fetch('/api/approvals', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Idempotency-Key': typeof crypto !== 'undefined' && 'randomUUID' in crypto
          ? crypto.randomUUID()
          : `apr_${Date.now()}`,
      },
      body: JSON.stringify({
        title: title.value,
        payload_summary: payloadSummary.value,
        category: category.value,
        submit: false,
      }),
    });

    const created = await createRes.json();
    if (!createRes.ok) {
      const parsed = parseProblemDetails(created);
      fieldErrors.value = parsed.fieldErrors;
      generalError.value = Object.keys(parsed.fieldErrors).length === 0 ? parsed.message : '';
      return;
    }

    const requestId = created.id as string;

    for (let i = 0; i < files.value.length; i += 1) {
      const item = files.value[i];
      uploadProgress.value = `Uploading document ${i + 1} of ${files.value.length}...`;
      const fd = new FormData();
      fd.append('file', item.file);

      const upRes = await fetch(`/api/approvals/${requestId}/attachments`, {
        method: 'POST',
        body: fd,
      });
      if (!upRes.ok) {
        const errBody = await upRes.json().catch(() => ({}));
        generalError.value = errBody.detail || `Failed to upload "${item.file.name}". Request saved as draft.`;
        window.location.href = `/app/approvals/${requestId}`;
        return;
      }
    }

    if (submitForReview) {
      uploadProgress.value = 'Submitting for review...';
      const transRes = await fetch(`/api/approvals/${requestId}/transition`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'submit', comment: 'Initial submission' }),
      });
      if (!transRes.ok) {
        const errBody = await transRes.json().catch(() => ({}));
        generalError.value = errBody.detail || 'Saved as draft, but submission failed.';
        return;
      }
    }

    window.location.href = `/app/approvals/${requestId}`;
  } catch {
    generalError.value = 'Network error while creating approval request.';
  } finally {
    submitting.value = false;
    uploadProgress.value = '';
  }
}
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <a
          href="/app/approvals"
          class="inline-flex items-center gap-1.5 text-xs font-medium text-muted-foreground hover:text-foreground transition-colors"
        >
          <ArrowLeft class="h-3.5 w-3.5" />
          Back to Approval Requests
        </a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight">New Approval Request</h1>
        <p class="text-sm text-muted-foreground">
          Fill in the request details and attach supporting documents with instant live preview.
        </p>
      </div>
    </div>

    <Alert v-if="generalError" variant="destructive">{{ generalError }}</Alert>

    <div class="grid gap-6 lg:grid-cols-12">
      <!-- Left: Form & File Uploader -->
      <Card class="p-5 sm:p-6 space-y-5 lg:col-span-6">
        <form class="space-y-4" @submit.prevent="submitRequest(true)">
          <div class="space-y-1.5">
            <label class="text-xs font-medium text-muted-foreground">Title</label>
            <Input
              v-model="title"
              placeholder="Brief title of the request"
              :class="fieldErrors.title ? 'border-destructive focus-visible:ring-destructive' : ''"
            />
            <p v-if="fieldErrors.title" class="text-xs text-red-400">{{ fieldErrors.title }}</p>
          </div>

          <div class="space-y-1.5">
            <label class="text-xs font-medium text-muted-foreground">Category</label>
            <select
              v-model="category"
              class="h-10 w-full rounded-lg border border-border bg-background px-3 text-base md:text-sm"
            >
              <option value="procurement">Procurement</option>
              <option value="expense">Expense</option>
              <option value="access">Access</option>
              <option value="change">Change</option>
              <option value="general">General</option>
            </select>
            <p v-if="fieldErrors.category" class="text-xs text-red-400">{{ fieldErrors.category }}</p>
          </div>

          <div class="space-y-1.5">
            <label class="text-xs font-medium text-muted-foreground">Business Justification</label>
            <textarea
              v-model="payloadSummary"
              rows="5"
              placeholder="Scope, purpose, impact, and context for reviewer & approver..."
              :class="[
                'w-full rounded-lg border bg-background px-3 py-2 text-base md:text-sm text-foreground focus:outline-none focus:ring-2',
                fieldErrors.payload_summary
                  ? 'border-destructive focus:ring-destructive/40'
                  : 'border-border focus:ring-primary/40',
              ]"
            />
            <p v-if="fieldErrors.payload_summary" class="text-xs text-red-400">{{ fieldErrors.payload_summary }}</p>
          </div>

          <!-- Supporting Documents Dropzone -->
          <div class="space-y-2">
            <div class="flex items-center justify-between">
              <label class="text-xs font-medium text-muted-foreground">Supporting Documents (Images, PDF, DOCX, XLSX, TXT)</label>
              <span class="text-[11px] text-muted-foreground">Max 10 MB / file</span>
            </div>

            <div
              class="rounded-xl border-2 border-dashed p-5 text-center transition-colors cursor-pointer"
              :class="isDragging ? 'border-primary bg-primary/5' : 'border-border hover:border-primary/50 hover:bg-secondary/20'"
              @dragover.prevent="isDragging = true"
              @dragleave.prevent="isDragging = false"
              @drop.prevent="onDrop"
              @click="fileInputRef?.click()"
            >
              <input
                ref="fileInputRef"
                type="file"
                multiple
                accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.txt,.csv,.docx,.xlsx"
                class="hidden"
                @change="onFileInputChange"
              />
              <Upload class="mx-auto h-7 w-7 text-muted-foreground" />
              <p class="mt-2 text-sm font-medium">
                Drop files here or <span class="text-primary underline">browse</span>
              </p>
              <p class="mt-1 text-xs text-muted-foreground">
                JPG, PNG, WEBP, GIF, PDF, TXT, CSV, DOCX, XLSX
              </p>
            </div>

            <p v-if="fileError" class="text-xs text-red-400">{{ fileError }}</p>

            <!-- Queued File Chips -->
            <div v-if="files.length > 0" class="space-y-2 pt-1">
              <div
                v-for="item in files"
                :key="item.id"
                class="flex items-center justify-between gap-2 rounded-lg border px-3 py-2 text-xs transition-colors cursor-pointer"
                :class="activeFile?.id === item.id ? 'border-primary bg-primary/10' : 'border-border bg-secondary/20 hover:bg-secondary/40'"
                @click="activeFileId = item.id"
              >
                <div class="flex items-center gap-2 min-w-0">
                  <ImageIcon v-if="item.kind === 'image'" class="h-4 w-4 shrink-0 text-primary" />
                  <FileSpreadsheet v-else-if="item.file.name.endsWith('.xlsx') || item.file.name.endsWith('.csv')" class="h-4 w-4 shrink-0 text-emerald-400" />
                  <FileText v-else class="h-4 w-4 shrink-0 text-amber-400" />
                  <span class="truncate font-medium">{{ item.file.name }}</span>
                  <span class="shrink-0 text-muted-foreground">({{ formatBytes(item.file.size) }})</span>
                </div>
                <button
                  type="button"
                  class="rounded p-1 text-muted-foreground hover:bg-destructive/15 hover:text-red-400 transition-colors"
                  aria-label="Remove file"
                  @click.stop="removeFile(item.id)"
                >
                  <X class="h-3.5 w-3.5" />
                </button>
              </div>
            </div>
          </div>

          <div v-if="uploadProgress" class="text-xs font-medium text-primary">
            {{ uploadProgress }}
          </div>

          <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-border">
            <Button type="button" variant="secondary" :disabled="submitting" @click="submitRequest(false)">
              Save as Draft
            </Button>
            <Button type="submit" :disabled="submitting">
              {{ submitting ? 'Processing...' : 'Submit for Review' }}
            </Button>
          </div>
        </form>
      </Card>

      <!-- Right: Live Document Preview -->
      <Card class="p-5 sm:p-6 flex flex-col gap-4 lg:col-span-6">
        <div class="flex items-center justify-between gap-2 border-b border-border pb-3">
          <div class="flex items-center gap-2">
            <Paperclip class="h-4 w-4 text-primary" />
            <h2 class="text-sm font-semibold">Live Document Preview</h2>
          </div>
          <Badge v-if="activeFile" variant="secondary">{{ activeFile.file.type || 'document' }}</Badge>
        </div>

        <div v-if="!activeFile" class="flex-1 min-h-[320px] flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-secondary/10 p-6 text-center">
          <FileText class="h-10 w-10 text-muted-foreground/60" />
          <p class="mt-3 text-sm font-medium text-muted-foreground">No document selected yet</p>
          <p class="mt-1 text-xs text-muted-foreground">
            Upload an image, PDF, or document on the left to preview it here immediately.
          </p>
        </div>

        <div v-else class="flex-1 flex flex-col gap-3">
          <div class="flex items-center justify-between text-xs text-muted-foreground">
            <span class="truncate font-medium text-foreground">{{ activeFile.file.name }}</span>
            <span class="shrink-0">{{ formatBytes(activeFile.file.size) }}</span>
          </div>

          <!-- Image Preview -->
          <div v-if="activeFile.kind === 'image'" class="overflow-hidden rounded-xl border border-border bg-black/30 flex items-center justify-center min-h-[340px] max-h-[520px]">
            <img
              :src="activeFile.url"
              :alt="activeFile.file.name"
              class="max-h-[500px] w-auto object-contain"
            />
          </div>

          <!-- PDF Live Inline Preview -->
          <div v-else-if="activeFile.kind === 'pdf'" class="overflow-hidden rounded-xl border border-border bg-background">
            <iframe
              :src="activeFile.url"
              :title="activeFile.file.name"
              class="h-[480px] w-full"
            />
          </div>

          <!-- Text / CSV Live Preview -->
          <div v-else-if="activeFile.kind === 'text'" class="overflow-auto rounded-xl border border-border bg-secondary/20 p-4 max-h-[480px]">
            <pre class="text-xs font-mono whitespace-pre-wrap break-words text-foreground">{{ activeFile.textPreview || '(Empty file)' }}</pre>
          </div>

          <!-- Office / Binary Preview Card -->
          <div v-else class="flex flex-col items-center justify-center rounded-xl border border-border bg-secondary/20 p-8 min-h-[300px] text-center">
            <FileSpreadsheet v-if="activeFile.file.name.endsWith('.xlsx')" class="h-12 w-12 text-emerald-400" />
            <FileText v-else class="h-12 w-12 text-primary" />
            <p class="mt-3 text-sm font-semibold">{{ activeFile.file.name }}</p>
            <p class="mt-1 text-xs text-muted-foreground">
              {{ formatBytes(activeFile.file.size) }} &bull; Ready to upload
            </p>
            <p class="mt-2 text-xs text-muted-foreground max-w-xs">
              Browser inline rendering is available for Images, PDFs, TXT, and CSV. Office files will be stored securely and downloadable on the request detail page.
            </p>
          </div>
        </div>
      </Card>
    </div>
  </div>
</template>
