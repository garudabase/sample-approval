<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import * as pdfjsLib from 'pdfjs-dist';
import pdfWorkerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';
import mammoth from 'mammoth';
import { CheckCircle2, ChevronLeft, ChevronRight, Download, Eye, EyeOff, MessageSquarePlus, MousePointerSquareDashed, RotateCcw, Trash2, X } from '@lucide/vue';
import Badge from '@/components/ui/Badge.vue';
import Button from '@/components/ui/Button.vue';

pdfjsLib.GlobalWorkerOptions.workerSrc = pdfWorkerUrl;

export interface AttachmentComment {
  id: string;
  comment: string;
  anchor_type: 'region' | 'text' | 'page';
  page_number: number | null;
  x: number | null;
  y: number | null;
  width: number | null;
  height: number | null;
  quoted_text: string | null;
  resolved: boolean;
  author: { id: string; email: string; full_name: string | null } | null;
  created_at: string;
  replies?: AttachmentComment[];
}

export interface AnnotatableAttachment {
  id: string;
  original_name: string;
  mime_type: string;
  size_bytes: number;
  comments: AttachmentComment[];
}

const props = defineProps<{
  approvalId: string;
  attachment: AnnotatableAttachment;
  currentUserId: string;
}>();

const emit = defineEmits<{
  updated: [];
}>();

const isImage = computed(() => props.attachment.mime_type.startsWith('image/'));
const isPdf = computed(() => props.attachment.mime_type === 'application/pdf');
const isDocx = computed(
  () =>
    props.attachment.mime_type === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' ||
    props.attachment.original_name.toLowerCase().endsWith('.docx'),
);
const isText = computed(
  () => props.attachment.mime_type === 'text/plain' || props.attachment.mime_type === 'text/csv',
);

const streamUrl = computed(
  () => `/api/approvals/${encodeURIComponent(props.approvalId)}/attachments/${encodeURIComponent(props.attachment.id)}`,
);

// Selection & drawing state
const drawMode = ref(true);
const hideSolved = ref(false);
const overlayRef = ref<HTMLElement | null>(null);
const dragStart = ref<{ x: number; y: number } | null>(null);
const draftBox = ref<{ x: number; y: number; width: number; height: number } | null>(null);
const selectedQuote = ref('');
const activeCommentId = ref<string | null>(null);

// Comment composer
const commentText = ref('');
const saving = ref(false);
const errorMsg = ref('');
const replyingToId = ref<string | null>(null);
const replyText = ref('');
const savingReply = ref(false);

// PDF state
const pdfCanvasRef = ref<HTMLCanvasElement | null>(null);
const pdfLoading = ref(false);
const pdfPage = ref(1);
const pdfTotalPages = ref(0);
let pdfDoc: pdfjsLib.PDFDocumentProxy | null = null;

// Word / Text state
const docLoading = ref(false);
const docHtml = ref('');
const docText = ref('');
const textViewerRef = ref<HTMLElement | null>(null);

const visibleComments = computed(() => props.attachment.comments ?? []);
const solvedCount = computed(() => visibleComments.value.filter((c) => c.resolved).length);
const annotatedComments = computed(() => {
  let regionIndex = 0;
  return visibleComments.value.map((c) => {
    const hasRegion = c.anchor_type === 'region' && c.x !== null && c.y !== null && c.width !== null && c.height !== null;
    const pinNumber = hasRegion ? ++regionIndex : null;
    return { ...c, pinNumber };
  });
});
const visibleOverlayComments = computed(() =>
  annotatedComments.value.filter((c) => {
    if (c.pinNumber === null) {
      return false;
    }
    if (hideSolved.value && c.resolved) {
      return false;
    }
    if (isPdf.value) {
      return (c.page_number ?? 1) === pdfPage.value;
    }
    return true;
  }),
);

function sanitizeHtml(raw: string): string {
  const doc = new DOMParser().parseFromString(raw, 'text/html');
  doc.querySelectorAll('script, iframe, object, embed, link, style').forEach((el) => el.remove());
  doc.querySelectorAll('*').forEach((el) => {
    for (const attr of Array.from(el.attributes)) {
      if (attr.name.toLowerCase().startsWith('on') || attr.value.trim().toLowerCase().startsWith('javascript:')) {
        el.removeAttribute(attr.name);
      }
    }
  });
  return doc.body.innerHTML;
}

async function loadDocumentContent() {
  draftBox.value = null;
  selectedQuote.value = '';
  errorMsg.value = '';
  pdfTotalPages.value = 0;
  pdfPage.value = 1;
  docHtml.value = '';
  docText.value = '';

  if (isPdf.value) {
    pdfLoading.value = true;
    try {
      const res = await fetch(streamUrl.value);
      if (!res.ok) throw new Error('Failed to load PDF');
      const data = await res.arrayBuffer();
      pdfDoc = await pdfjsLib.getDocument({ data }).promise;
      pdfTotalPages.value = pdfDoc.numPages;
      pdfLoading.value = false;
      await nextTick();
      await renderPdfPage(1);
    } catch {
      errorMsg.value = 'Unable to render PDF preview.';
    } finally {
      pdfLoading.value = false;
    }
  } else if (isDocx.value) {
    docLoading.value = true;
    try {
      const res = await fetch(streamUrl.value);
      if (!res.ok) throw new Error('Failed to load Word document');
      const arrayBuffer = await res.arrayBuffer();
      const result = await mammoth.convertToHtml({ arrayBuffer });
      docHtml.value = sanitizeHtml(result.value);
    } catch {
      errorMsg.value = 'Unable to render Word (.docx) preview.';
    } finally {
      docLoading.value = false;
    }
  } else if (isText.value) {
    docLoading.value = true;
    try {
      const res = await fetch(streamUrl.value);
      if (!res.ok) throw new Error('Failed to load text document');
      docText.value = await res.text();
    } catch {
      errorMsg.value = 'Unable to load text preview.';
    } finally {
      docLoading.value = false;
    }
  }
}

async function renderPdfPage(pageNum: number) {
  if (!pdfDoc || !pdfCanvasRef.value) return;
  const page = await pdfDoc.getPage(pageNum);
  const viewport = page.getViewport({ scale: 1.5 });
  const canvas = pdfCanvasRef.value;
  const ctx = canvas.getContext('2d');
  if (!ctx) return;
  canvas.width = viewport.width;
  canvas.height = viewport.height;
  await page.render({ canvasContext: ctx, canvas, viewport }).promise;
}

async function changePdfPage(delta: number) {
  const next = pdfPage.value + delta;
  if (next < 1 || next > pdfTotalPages.value) return;
  pdfPage.value = next;
  draftBox.value = null;
  await renderPdfPage(next);
}

function getRelativePercent(event: PointerEvent): { x: number; y: number } | null {
  const el = overlayRef.value;
  if (!el) return null;
  const rect = el.getBoundingClientRect();
  if (rect.width <= 0 || rect.height <= 0) return null;
  const x = Math.max(0, Math.min(100, ((event.clientX - rect.left) / rect.width) * 100));
  const y = Math.max(0, Math.min(100, ((event.clientY - rect.top) / rect.height) * 100));
  return { x, y };
}

function onPointerDown(event: PointerEvent) {
  if (!drawMode.value || (!isImage.value && !isPdf.value)) return;
  const pt = getRelativePercent(event);
  if (!pt) return;
  (event.currentTarget as HTMLElement)?.setPointerCapture?.(event.pointerId);
  dragStart.value = pt;
  draftBox.value = { x: pt.x, y: pt.y, width: 0, height: 0 };
}

function onPointerMove(event: PointerEvent) {
  if (!dragStart.value) return;
  const pt = getRelativePercent(event);
  if (!pt) return;
  const x = Math.min(dragStart.value.x, pt.x);
  const y = Math.min(dragStart.value.y, pt.y);
  const width = Math.abs(pt.x - dragStart.value.x);
  const height = Math.abs(pt.y - dragStart.value.y);
  draftBox.value = { x, y, width, height };
}

function onPointerUp() {
  if (!dragStart.value) return;
  dragStart.value = null;
  if (draftBox.value && (draftBox.value.width < 2 || draftBox.value.height < 2)) {
    // Small tap/click: create a standard 8% pin box around click
    draftBox.value = {
      x: Math.max(0, Math.min(92, draftBox.value.x - 4)),
      y: Math.max(0, Math.min(92, draftBox.value.y - 4)),
      width: 8,
      height: 8,
    };
  }
}

function captureTextSelection() {
  const sel = window.getSelection();
  const txt = sel?.toString().trim() ?? '';
  if (txt.length > 0 && textViewerRef.value && sel?.anchorNode && textViewerRef.value.contains(sel.anchorNode)) {
    selectedQuote.value = txt.slice(0, 500);
  }
}

function focusComment(c: AttachmentComment) {
  activeCommentId.value = c.id;
  if (isPdf.value && c.page_number && c.page_number !== pdfPage.value) {
    pdfPage.value = c.page_number;
    void renderPdfPage(c.page_number);
  }
}

async function submitComment() {
  if (!commentText.value.trim()) return;
  saving.value = true;
  errorMsg.value = '';

  const payload: Record<string, unknown> = {
    comment: commentText.value.trim(),
    anchor_type: draftBox.value ? 'region' : selectedQuote.value ? 'text' : 'page',
    page_number: isPdf.value ? pdfPage.value : null,
  };

  if (draftBox.value) {
    payload.x = Number(draftBox.value.x.toFixed(2));
    payload.y = Number(draftBox.value.y.toFixed(2));
    payload.width = Number(draftBox.value.width.toFixed(2));
    payload.height = Number(draftBox.value.height.toFixed(2));
  }
  if (selectedQuote.value) {
    payload.quoted_text = selectedQuote.value;
  }

  try {
    const res = await fetch(
      `/api/approvals/${encodeURIComponent(props.approvalId)}/attachments/${encodeURIComponent(props.attachment.id)}/comments`,
      {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      },
    );
    const data = await res.json();
    if (!res.ok) {
      errorMsg.value = data.detail || 'Failed to save annotation comment.';
      return;
    }
    commentText.value = '';
    draftBox.value = null;
    selectedQuote.value = '';
    emit('updated');
  } catch {
    errorMsg.value = 'Network error while saving annotation.';
  } finally {
    saving.value = false;
  }
}

async function submitReply(parent: AttachmentComment) {
  if (!replyText.value.trim()) return;
  savingReply.value = true;
  errorMsg.value = '';
  try {
    const res = await fetch(
      `/api/approvals/${encodeURIComponent(props.approvalId)}/attachments/${encodeURIComponent(props.attachment.id)}/comments`,
      {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          comment: replyText.value.trim(),
          parent_id: parent.id,
          anchor_type: parent.anchor_type,
          page_number: parent.page_number,
        }),
      },
    );
    const data = await res.json();
    if (!res.ok) {
      errorMsg.value = data.detail || 'Failed to post reply.';
      return;
    }
    replyText.value = '';
    replyingToId.value = null;
    emit('updated');
  } catch {
    errorMsg.value = 'Network error while posting reply.';
  } finally {
    savingReply.value = false;
  }
}

async function toggleResolve(commentId: string) {
  try {
    const res = await fetch(
      `/api/approvals/${encodeURIComponent(props.approvalId)}/attachments/${encodeURIComponent(props.attachment.id)}/comments/${encodeURIComponent(commentId)}/resolve`,
      { method: 'PATCH' },
    );
    if (res.ok) emit('updated');
  } catch {
    // ignore
  }
}

async function deleteComment(commentId: string) {
  try {
    const res = await fetch(
      `/api/approvals/${encodeURIComponent(props.approvalId)}/attachments/${encodeURIComponent(props.attachment.id)}/comments/${encodeURIComponent(commentId)}`,
      { method: 'DELETE' },
    );
    if (res.ok) emit('updated');
  } catch {
    // ignore
  }
}

watch(() => props.attachment.id, () => {
  void loadDocumentContent();
});

onMounted(() => {
  void loadDocumentContent();
});
</script>

<template>
  <div class="space-y-4">
    <!-- Toolbar -->
    <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-secondary/20 px-3 py-2 text-xs">
      <div class="flex items-center gap-2 min-w-0">
        <span class="truncate font-semibold text-foreground">{{ attachment.original_name }}</span>
        <Badge v-if="isPdf && pdfTotalPages > 0" variant="secondary">
          Page {{ pdfPage }} / {{ pdfTotalPages }}
        </Badge>
      </div>

      <div class="flex items-center gap-1.5">
        <template v-if="isPdf && pdfTotalPages > 1">
          <Button size="sm" variant="outline" :disabled="pdfPage <= 1" @click="changePdfPage(-1)">
            <ChevronLeft class="h-3.5 w-3.5" />
          </Button>
          <Button size="sm" variant="outline" :disabled="pdfPage >= pdfTotalPages" @click="changePdfPage(1)">
            <ChevronRight class="h-3.5 w-3.5" />
          </Button>
        </template>

        <Button
          v-if="isImage || isPdf"
          size="sm"
          :variant="drawMode ? 'default' : 'outline'"
          @click="drawMode = !drawMode"
        >
          <MousePointerSquareDashed class="h-3.5 w-3.5 mr-1" />
          {{ drawMode ? 'Select Area: ON' : 'Select Area' }}
        </Button>

        <Button
          v-if="(isImage || isPdf) && solvedCount > 0"
          size="sm"
          :variant="hideSolved ? 'secondary' : 'outline'"
          @click="hideSolved = !hideSolved"
        >
          <EyeOff v-if="!hideSolved" class="h-3.5 w-3.5 mr-1" />
          <Eye v-else class="h-3.5 w-3.5 mr-1" />
          {{ hideSolved ? `Show Solved (${solvedCount})` : `Hide Solved (${solvedCount})` }}
        </Button>

        <a
          :href="streamUrl"
          target="_blank"
          rel="noopener"
          class="inline-flex items-center gap-1 rounded-md border border-border px-2.5 py-1.5 font-medium hover:bg-secondary"
        >
          <Download class="h-3.5 w-3.5" />
          Open
        </a>
      </div>
    </div>

    <div v-if="errorMsg" class="rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-xs text-red-400">
      {{ errorMsg }}
    </div>

    <div class="grid gap-4 lg:grid-cols-12">
      <!-- Interactive Document Canvas / Viewer -->
      <div class="lg:col-span-8 space-y-3">
        <!-- Image or PDF Canvas with Region Overlay -->
        <div
          v-if="isImage || isPdf"
          class="relative overflow-hidden rounded-xl border border-border bg-black/20 flex items-center justify-center min-h-[260px]"
        >
          <div v-if="pdfLoading" class="p-8 text-xs text-muted-foreground">Rendering PDF page...</div>

          <div
            v-show="!pdfLoading"
            ref="overlayRef"
            class="relative inline-block select-none"
            :class="drawMode ? 'cursor-crosshair touch-none' : ''"
            @pointerdown="onPointerDown"
            @pointermove="onPointerMove"
            @pointerup="onPointerUp"
          >
            <img
              v-if="isImage"
              :src="streamUrl"
              :alt="attachment.original_name"
              draggable="false"
              class="block max-h-[520px] w-auto object-contain"
            />
            <canvas
              v-else-if="isPdf"
              ref="pdfCanvasRef"
              class="block max-w-full h-auto"
            />

            <!-- Existing Region Boxes -->
            <button
              v-for="c in visibleOverlayComments"
              :key="c.id"
              type="button"
              class="absolute border-2 rounded transition-all"
              :class="[
                c.resolved
                  ? 'border-emerald-400 bg-emerald-400/15'
                  : activeCommentId === c.id
                    ? 'border-amber-400 bg-amber-400/25 ring-2 ring-amber-400/50'
                    : 'border-primary bg-primary/15 hover:bg-primary/25',
              ]"
              :style="{
                left: `${c.x}%`,
                top: `${c.y}%`,
                width: `${c.width}%`,
                height: `${c.height}%`,
              }"
              @pointerdown.stop
              @click.stop="focusComment(c)"
            >
              <span
                class="absolute -top-2.5 -left-2.5 flex h-5 w-5 items-center justify-center rounded-full text-[10px] font-bold text-white shadow"
                :class="c.resolved ? 'bg-emerald-600' : 'bg-primary'"
              >
                {{ c.pinNumber }}
              </span>
            </button>

            <!-- Draft Selection Box -->
            <div
              v-if="draftBox"
              class="pointer-events-none absolute border-2 border-dashed border-amber-400 bg-amber-400/20 rounded"
              :style="{
                left: `${draftBox.x}%`,
                top: `${draftBox.y}%`,
                width: `${draftBox.width}%`,
                height: `${draftBox.height}%`,
              }"
            />
          </div>
        </div>

        <!-- Word (.docx) or Text/CSV Viewer with Text Highlighting -->
        <div
          v-else-if="isDocx || isText"
          class="rounded-xl border border-border bg-background p-4 max-h-[480px] overflow-y-auto space-y-2"
          @mouseup="captureTextSelection"
          @touchend="captureTextSelection"
        >
          <div class="flex items-center justify-between text-[11px] text-muted-foreground border-b border-border pb-2">
            <span>Highlight / select any text below to attach a comment to that excerpt.</span>
          </div>
          <div v-if="docLoading" class="py-8 text-center text-xs text-muted-foreground">Loading document...</div>
          <div
            v-else-if="isDocx"
            ref="textViewerRef"
            class="prose prose-sm dark:prose-invert max-w-none text-sm leading-relaxed select-text"
            v-html="docHtml"
          />
          <pre
            v-else
            ref="textViewerRef"
            class="text-xs font-mono whitespace-pre-wrap break-words select-text"
          >{{ docText }}</pre>
        </div>

        <!-- Fallback for XLSX / Other binary formats -->
        <div v-else class="rounded-xl border border-border bg-secondary/20 p-6 text-center text-xs text-muted-foreground">
          Inline region/text selection is available for Images, PDF, Word (.docx), TXT, and CSV. You can still add file-level comments on the right or download the file.
        </div>

        <p v-if="isImage || isPdf" class="text-[11px] text-muted-foreground">
          Tip: Drag on the {{ isPdf ? 'PDF page' : 'image' }} to highlight the exact area you want to comment on.
        </p>
      </div>

      <!-- Annotation Comments Thread + Composer -->
      <div class="lg:col-span-4 flex flex-col gap-3">
        <div class="rounded-xl border border-border bg-secondary/15 p-3 space-y-2.5">
          <div class="flex items-center justify-between text-xs font-semibold">
            <span class="flex items-center gap-1.5">
              <MessageSquarePlus class="h-3.5 w-3.5 text-primary" />
              Add Annotation
            </span>
            <button
              v-if="draftBox || selectedQuote"
              type="button"
              class="text-[11px] text-muted-foreground hover:text-foreground inline-flex items-center gap-0.5"
              @click="draftBox = null; selectedQuote = ''"
            >
              <X class="h-3 w-3" />
              Clear selection
            </button>
          </div>

          <div v-if="draftBox" class="rounded bg-amber-500/15 border border-amber-500/30 px-2.5 py-1.5 text-[11px] text-amber-300">
            Selected area{{ isPdf ? ` (Page ${pdfPage})` : '' }}: {{ Math.round(draftBox.width) }}% &times; {{ Math.round(draftBox.height) }}%
          </div>
          <div v-else-if="selectedQuote" class="rounded bg-primary/10 border border-primary/30 px-2.5 py-1.5 text-[11px] italic line-clamp-3">
            "{{ selectedQuote }}"
          </div>
          <div v-else class="text-[11px] text-muted-foreground">
            {{ isImage || isPdf ? 'Drag on the preview to pin a box, or write a general note.' : isDocx || isText ? 'Select text in the document to quote it, or write a general note.' : 'Write a note for this document.' }}
          </div>

          <textarea
            v-model="commentText"
            rows="2"
            placeholder="Write your review comment on this section..."
            class="w-full rounded-lg border border-border bg-background px-2.5 py-2 text-base md:text-xs text-foreground focus:outline-none focus:ring-2 focus:ring-primary/40"
          />
          <Button size="sm" class="w-full" :disabled="saving || !commentText.trim()" @click="submitComment">
            {{ saving ? 'Saving...' : 'Post Annotation' }}
          </Button>
        </div>

        <!-- Existing Annotations List -->
        <div class="space-y-2 max-h-[340px] overflow-y-auto pr-0.5">
          <p v-if="visibleComments.length === 0" class="text-xs text-muted-foreground text-center py-4">
            No annotations on this document yet.
          </p>
          <div
            v-for="c in annotatedComments"
            :key="c.id"
            class="rounded-lg border p-3 text-xs space-y-1.5 transition-colors cursor-pointer"
            :class="[
              c.resolved ? 'border-emerald-500/30 bg-emerald-500/5 opacity-80' : activeCommentId === c.id ? 'border-amber-400 bg-amber-400/10' : 'border-border bg-background/60',
            ]"
            @click="focusComment(c)"
          >
            <div class="flex items-center justify-between gap-2">
              <div class="flex items-center gap-1.5 min-w-0">
                <span
                  v-if="c.pinNumber !== null"
                  class="flex h-4 w-4 shrink-0 items-center justify-center rounded-full text-[10px] font-bold text-white"
                  :class="c.resolved ? 'bg-emerald-600' : 'bg-primary'"
                >
                  {{ c.pinNumber }}
                </span>
                <span class="truncate font-semibold">{{ c.author?.full_name || c.author?.email || 'User' }}</span>
                <Badge v-if="c.page_number" variant="secondary">P{{ c.page_number }}</Badge>
              </div>
              <div class="flex items-center gap-1 shrink-0">
                <button
                  type="button"
                  class="rounded p-1 text-muted-foreground hover:bg-secondary hover:text-foreground"
                  :title="c.resolved ? 'Reopen' : 'Mark resolved'"
                  @click.stop="toggleResolve(c.id)"
                >
                  <RotateCcw v-if="c.resolved" class="h-3.5 w-3.5" />
                  <CheckCircle2 v-else class="h-3.5 w-3.5 text-emerald-400" />
                </button>
                <button
                  v-if="c.author?.id === currentUserId"
                  type="button"
                  class="rounded p-1 text-muted-foreground hover:bg-destructive/15 hover:text-red-400"
                  title="Delete annotation"
                  @click.stop="deleteComment(c.id)"
                >
                  <Trash2 class="h-3.5 w-3.5" />
                </button>
              </div>
            </div>

            <blockquote v-if="c.quoted_text" class="border-l-2 border-primary/60 pl-2 italic text-[11px] text-muted-foreground line-clamp-2">
              "{{ c.quoted_text }}"
            </blockquote>

            <p class="text-foreground whitespace-pre-wrap">{{ c.comment }}</p>

            <!-- Threaded Conversation Replies -->
            <div v-if="c.replies && c.replies.length > 0" class="mt-2 space-y-1.5 border-l-2 border-border pl-2.5">
              <div
                v-for="reply in c.replies"
                :key="reply.id"
                class="rounded bg-secondary/25 px-2.5 py-1.5 space-y-0.5"
              >
                <div class="flex items-center justify-between gap-2">
                  <span class="font-semibold text-[11px] truncate">{{ reply.author?.full_name || reply.author?.email || 'User' }}</span>
                  <button
                    v-if="reply.author?.id === currentUserId"
                    type="button"
                    class="rounded p-0.5 text-muted-foreground hover:text-red-400"
                    title="Delete reply"
                    @click.stop="deleteComment(reply.id)"
                  >
                    <Trash2 class="h-3 w-3" />
                  </button>
                </div>
                <p class="text-[11px] text-foreground whitespace-pre-wrap">{{ reply.comment }}</p>
              </div>
            </div>

            <!-- Reply Action / Inline Composer -->
            <div class="pt-1" @click.stop>
              <button
                v-if="replyingToId !== c.id"
                type="button"
                class="text-[11px] font-medium text-primary hover:underline"
                @click="replyingToId = c.id; replyText = ''"
              >
                Reply{{ c.replies?.length ? ` (${c.replies.length})` : '' }}
              </button>
              <form v-else class="flex items-center gap-1.5 pt-1" @submit.prevent="submitReply(c)">
                <input
                  v-model="replyText"
                  type="text"
                  placeholder="Reply in this thread..."
                  class="h-8 flex-1 rounded-md border border-border bg-background px-2 text-base md:text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-primary"
                />
                <Button size="sm" type="submit" :disabled="savingReply || !replyText.trim()">
                  {{ savingReply ? '...' : 'Send' }}
                </Button>
                <button
                  type="button"
                  class="rounded p-1 text-muted-foreground hover:text-foreground"
                  @click="replyingToId = null"
                >
                  <X class="h-3.5 w-3.5" />
                </button>
              </form>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
