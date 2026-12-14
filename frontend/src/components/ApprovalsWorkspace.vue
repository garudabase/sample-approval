<script setup lang="ts">
import { onMounted, ref } from 'vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import Input from '@/components/ui/Input.vue';
import Badge from '@/components/ui/Badge.vue';
import Alert from '@/components/ui/Alert.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Fab from '@/components/ui/Fab.vue';
import Skeleton from '@/components/ui/Skeleton.vue';
import { parseProblemDetails } from '@/lib/errors';

interface ApprovalItem {
  id: string;
  request_number: string;
  title: string;
  category: string;
  amount: string | null;
  currency: string;
  status: string;
  requester: { id: string; email: string; full_name: string | null };
  created_at: string;
}

const items = ref<ApprovalItem[]>([]);
const loading = ref(true);
const error = ref('');
const page = ref(1);
const totalPages = ref(1);
const total = ref(0);

const filterQ = ref('');
const filterStatus = ref('');
const filterCategory = ref('');

const showCreate = ref(false);
const creating = ref(false);
const createError = ref('');
const fieldErrors = ref<Record<string, string>>({});
const newTitle = ref('');
const newSummary = ref('');
const newCategory = ref<'procurement' | 'expense' | 'access' | 'change' | 'general'>('procurement');
const newAmount = ref('');

async function loadItems(targetPage = 1) {
  loading.value = true;
  error.value = '';
  try {
    const params = new URLSearchParams({ page: String(targetPage), limit: '15' });
    if (filterQ.value.trim()) params.set('q', filterQ.value.trim());
    if (filterStatus.value) params.set('status', filterStatus.value);
    if (filterCategory.value) params.set('category', filterCategory.value);

    const res = await fetch(`/api/approvals?${params.toString()}`);
    const data = await res.json();
    if (!res.ok) {
      error.value = data.detail || 'Failed to load approval requests.';
      return;
    }
    items.value = data.items ?? [];
    page.value = data.pagination?.page ?? 1;
    totalPages.value = data.pagination?.total_pages ?? 1;
    total.value = data.pagination?.total ?? items.value.length;
  } catch {
    error.value = 'Network error while fetching approval requests.';
  } finally {
    loading.value = false;
  }
}

async function submitRequest(submitNow: boolean) {
  creating.value = true;
  createError.value = '';
  fieldErrors.value = {};
  try {
    const res = await fetch('/api/approvals', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Idempotency-Key': typeof crypto !== 'undefined' && 'randomUUID' in crypto
          ? crypto.randomUUID()
          : `apr_${Date.now()}`,
      },
      body: JSON.stringify({
        title: newTitle.value,
        payload_summary: newSummary.value,
        category: newCategory.value,
        amount: newAmount.value.trim() || null,
        currency: 'IDR',
        submit: submitNow,
      }),
    });
    const data = await res.json();
    if (!res.ok) {
      const parsed = parseProblemDetails(data);
      fieldErrors.value = parsed.fieldErrors;
      createError.value = Object.keys(parsed.fieldErrors).length === 0 ? parsed.message : '';
      return;
    }
    showCreate.value = false;
    newTitle.value = '';
    newSummary.value = '';
    newAmount.value = '';
    await loadItems(1);
  } catch {
    createError.value = 'Network error while creating request.';
  } finally {
    creating.value = false;
  }
}

function statusVariant(status: string): 'success' | 'warning' | 'destructive' | 'default' | 'secondary' {
  if (status === 'approved') return 'success';
  if (status === 'rejected') return 'destructive';
  if (status === 'pending_approval' || status === 'revision_requested') return 'warning';
  if (status === 'submitted' || status === 'in_review') return 'default';
  return 'secondary';
}

onMounted(() => loadItems(1));
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h2 class="text-lg font-semibold">Approval Queue</h2>
        <p class="text-sm text-muted-foreground">
          {{ total }} request(s) &bull; Maker &rarr; Reviewer &rarr; Approver
        </p>
      </div>
      <Button @click="showCreate = true">+ New Request</Button>
    </div>

    <Card class="p-4">
      <form class="grid gap-3 md:grid-cols-4" @submit.prevent="loadItems(1)">
        <Input v-model="filterQ" placeholder="Search title or APR-..." />
        <select
          v-model="filterStatus"
          class="h-10 rounded-lg border border-border bg-background px-3 text-base md:text-sm text-foreground"
        >
          <option value="">All Statuses</option>
          <option value="draft">Draft</option>
          <option value="submitted">Submitted</option>
          <option value="in_review">In Review</option>
          <option value="pending_approval">Pending Approval</option>
          <option value="revision_requested">Revision Requested</option>
          <option value="approved">Approved</option>
          <option value="rejected">Rejected</option>
        </select>
        <select
          v-model="filterCategory"
          class="h-10 rounded-lg border border-border bg-background px-3 text-base md:text-sm text-foreground"
        >
          <option value="">All Categories</option>
          <option value="procurement">Procurement</option>
          <option value="expense">Expense</option>
          <option value="access">Access</option>
          <option value="change">Change</option>
          <option value="general">General</option>
        </select>
        <Button type="submit" variant="secondary">Apply Filters</Button>
      </form>
    </Card>

    <Alert v-if="error" variant="destructive">{{ error }}</Alert>

    <Card class="overflow-hidden">
      <div v-if="loading" class="space-y-3 p-6">
        <Skeleton class="h-10 w-full" />
        <Skeleton class="h-10 w-full" />
      </div>

      <div v-else-if="items.length === 0" class="p-10 text-center text-sm text-muted-foreground">
        No approval requests match the current filters.
      </div>

      <div v-else class="divide-y divide-border md:hidden">
        <a
          v-for="item in items"
          :key="item.id"
          :href="`/app/approvals/${item.id}`"
          class="block p-4 space-y-2 hover:bg-secondary/20 transition-colors"
        >
          <div class="flex items-center justify-between gap-2">
            <span class="font-mono text-xs font-semibold text-primary">{{ item.request_number }}</span>
            <Badge :variant="statusVariant(item.status)">{{ item.status }}</Badge>
          </div>
          <div class="font-medium text-sm text-foreground">{{ item.title }}</div>
          <div class="flex items-center justify-between text-xs text-muted-foreground">
            <span class="capitalize">{{ item.category }} &bull; {{ item.requester.full_name || item.requester.email }}</span>
            <span v-if="item.amount">{{ item.currency }} {{ Number(item.amount).toLocaleString() }}</span>
          </div>
        </a>
      </div>

      <div v-if="!loading && items.length > 0" class="hidden md:block overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-border bg-secondary/40 text-xs uppercase text-muted-foreground">
            <tr>
              <th class="px-4 py-3">Request</th>
              <th class="px-4 py-3">Title</th>
              <th class="px-4 py-3">Category</th>
              <th class="px-4 py-3">Amount</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3">Requester</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border">
            <tr v-for="item in items" :key="item.id" class="hover:bg-secondary/20 transition-colors">
              <td class="px-4 py-3 font-mono text-xs font-semibold text-primary">
                <a :href="`/app/approvals/${item.id}`" class="hover:underline">{{ item.request_number }}</a>
              </td>
              <td class="px-4 py-3 font-medium">
                <a :href="`/app/approvals/${item.id}`" class="hover:text-primary hover:underline">{{ item.title }}</a>
              </td>
              <td class="px-4 py-3 text-xs capitalize text-muted-foreground">{{ item.category }}</td>
              <td class="px-4 py-3 text-xs">
                <span v-if="item.amount">{{ item.currency }} {{ Number(item.amount).toLocaleString() }}</span>
                <span v-else class="text-muted-foreground">—</span>
              </td>
              <td class="px-4 py-3">
                <Badge :variant="statusVariant(item.status)">{{ item.status }}</Badge>
              </td>
              <td class="px-4 py-3 text-xs text-muted-foreground">
                {{ item.requester.full_name || item.requester.email }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="totalPages > 1" class="flex items-center justify-between border-t border-border px-4 py-3 text-xs">
        <span class="text-muted-foreground">Page {{ page }} of {{ totalPages }}</span>
        <div class="flex gap-2">
          <Button size="sm" variant="secondary" :disabled="page <= 1" @click="loadItems(page - 1)">Previous</Button>
          <Button size="sm" variant="secondary" :disabled="page >= totalPages" @click="loadItems(page + 1)">Next</Button>
        </div>
      </div>
    </Card>

    <Fab class="md:hidden" aria-label="Create approval request" label="New Request" @click="showCreate = true" />

    <Dialog :open="showCreate" title="New Approval Request" @close="showCreate = false">
      <form class="space-y-4" @submit.prevent="submitRequest(true)">
        <Alert v-if="createError" variant="destructive">{{ createError }}</Alert>
        <div class="space-y-1.5">
          <label class="text-xs font-medium text-muted-foreground">Title</label>
          <Input
            v-model="newTitle"
            placeholder="Brief title of the request"
            :class="fieldErrors.title ? 'border-destructive focus-visible:ring-destructive' : ''"
          />
          <p v-if="fieldErrors.title" class="text-xs text-red-400">{{ fieldErrors.title }}</p>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div class="space-y-1.5">
            <label class="text-xs font-medium text-muted-foreground">Category</label>
            <select
              v-model="newCategory"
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
            <label class="text-xs font-medium text-muted-foreground">Amount (IDR, optional)</label>
            <Input
              v-model="newAmount"
              type="number"
              min="0"
              placeholder="e.g. 15000000"
              :class="fieldErrors.amount ? 'border-destructive focus-visible:ring-destructive' : ''"
            />
            <p v-if="fieldErrors.amount" class="text-xs text-red-400">{{ fieldErrors.amount }}</p>
          </div>
        </div>
        <div class="space-y-1.5">
          <label class="text-xs font-medium text-muted-foreground">Business Justification</label>
          <textarea
            v-model="newSummary"
            rows="4"
            placeholder="Scope, budget code, business impact..."
            :class="[
              'w-full rounded-lg border bg-background px-3 py-2 text-base md:text-sm text-foreground focus:outline-none focus:ring-2',
              fieldErrors.payload_summary
                ? 'border-destructive focus:ring-destructive/40'
                : 'border-border focus:ring-primary/40',
            ]"
          />
          <p v-if="fieldErrors.payload_summary" class="text-xs text-red-400">{{ fieldErrors.payload_summary }}</p>
        </div>
        <div class="flex flex-wrap justify-end gap-2 pt-2">
          <Button type="button" variant="outline" @click="submitRequest(false)" :disabled="creating">Save Draft</Button>
          <Button type="submit" :disabled="creating">{{ creating ? 'Submitting...' : 'Submit for Review' }}</Button>
        </div>
      </form>
    </Dialog>
  </div>
</template>
