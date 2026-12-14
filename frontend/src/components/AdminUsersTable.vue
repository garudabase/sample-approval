<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import {
  AlertCircle,
  CheckCircle2,
  KeyRound,
  Pencil,
  Plus,
  Search,
  ShieldOff,
  Trash2,
  Users,
} from '@lucide/vue';
import Alert from './ui/Alert.vue';
import Badge from './ui/Badge.vue';
import Button from './ui/Button.vue';
import Card from './ui/Card.vue';
import Dialog from './ui/Dialog.vue';
import Input from './ui/Input.vue';
import Skeleton from './ui/Skeleton.vue';

interface AdminUserItem {
  id: string;
  email: string;
  full_name: string | null;
  status: string;
  mfa_enabled: boolean;
  email_verified: boolean;
  roles: string[];
}

const props = defineProps<{
  labels: {
    usersTitle: string;
    resetMfa: string;
    forcePasswordReset: string;
    resetMfaConfirm: string;
    forceResetConfirm: string;
    actionSuccess: string;
    cancel: string;
    confirm: string;
    prev: string;
    next: string;
  };
}>();

const users = ref<AdminUserItem[]>([]);
const availableRoles = ref<string[]>([]);
const page = ref(1);
const totalPages = ref(1);
const loading = ref(true);
const acting = ref(false);
const errorMsg = ref('');
const successMsg = ref('');
const searchQuery = ref('');

const modalOpen = ref(false);
const pendingAction = ref<{ user: AdminUserItem; type: 'reset-mfa' | 'force-password-reset' | 'delete' } | null>(null);

const showCreateModal = ref(false);
const newEmail = ref('');
const newFullName = ref('');
const newPassword = ref('');
const newRoles = ref<string[]>([]);
const creating = ref(false);

const editingUser = ref<AdminUserItem | null>(null);
const editFullName = ref('');
const editStatus = ref<'active' | 'suspended'>('active');
const editRoles = ref<string[]>([]);
const savingEdit = ref(false);

const filteredUsers = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return users.value;
  return users.value.filter(
    (u) =>
      u.email.toLowerCase().includes(q) ||
      (u.full_name && u.full_name.toLowerCase().includes(q)) ||
      u.roles.some((r) => r.toLowerCase().includes(q)),
  );
});

function toggleRole(list: string[], roleName: string) {
  const idx = list.indexOf(roleName);
  if (idx >= 0) list.splice(idx, 1);
  else list.push(roleName);
}

async function loadUsers(targetPage: number) {
  loading.value = true;
  errorMsg.value = '';
  try {
    const res = await fetch(`/api/admin/users?page=${targetPage}&per_page=20`);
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
      users?: AdminUserItem[];
      available_roles?: string[];
      meta?: { page: number; total_pages: number };
    };
    users.value = data.users ?? [];
    availableRoles.value = data.available_roles ?? [];
    page.value = data.meta?.page ?? 1;
    totalPages.value = data.meta?.total_pages ?? 1;
  } finally {
    loading.value = false;
  }
}

async function createUser() {
  creating.value = true;
  errorMsg.value = '';
  successMsg.value = '';
  try {
    const res = await fetch('/api/admin/users', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        email: newEmail.value,
        full_name: newFullName.value,
        password: newPassword.value,
        roles: newRoles.value,
      }),
    });
    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string };
      errorMsg.value = err.detail ?? `Failed (${res.status})`;
      return;
    }
    successMsg.value = `Created user ${newEmail.value}.`;
    showCreateModal.value = false;
    newEmail.value = '';
    newFullName.value = '';
    newPassword.value = '';
    newRoles.value = [];
    await loadUsers(1);
  } finally {
    creating.value = false;
  }
}

function openEditModal(u: AdminUserItem) {
  editingUser.value = u;
  editFullName.value = u.full_name ?? '';
  editStatus.value = u.status === 'suspended' ? 'suspended' : 'active';
  editRoles.value = u.roles.filter((r) => r !== 'ROLE_USER');
}

async function saveUserEdit() {
  if (!editingUser.value) return;
  savingEdit.value = true;
  errorMsg.value = '';
  successMsg.value = '';
  try {
    const res = await fetch(`/api/admin/users/${encodeURIComponent(editingUser.value.id)}`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        full_name: editFullName.value,
        status: editStatus.value,
        roles: editRoles.value,
      }),
    });
    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string };
      errorMsg.value = err.detail ?? `Failed (${res.status})`;
      return;
    }
    successMsg.value = `Updated user ${editingUser.value.email}.`;
    editingUser.value = null;
    await loadUsers(page.value);
  } finally {
    savingEdit.value = false;
  }
}

function askAction(user: AdminUserItem, type: 'reset-mfa' | 'force-password-reset' | 'delete') {
  pendingAction.value = { user, type };
  modalOpen.value = true;
}

async function runAction() {
  if (!pendingAction.value) return;
  acting.value = true;
  errorMsg.value = '';
  successMsg.value = '';
  try {
    const { user, type } = pendingAction.value;
    const res =
      type === 'delete'
        ? await fetch(`/api/admin/users/${encodeURIComponent(user.id)}`, { method: 'DELETE' })
        : await fetch(`/api/admin/users/${encodeURIComponent(user.id)}/${type}`, { method: 'POST' });

    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string };
      errorMsg.value = err.detail ?? `Failed (${res.status})`;
      return;
    }
    successMsg.value = type === 'delete' ? `Deleted user ${user.email}.` : props.labels.actionSuccess;
    modalOpen.value = false;
    await loadUsers(page.value);
  } finally {
    acting.value = false;
  }
}

onMounted(() => loadUsers(1));
</script>

<template>
  <Card class="p-4 sm:p-6">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-2.5">
        <Users class="h-5 w-5 text-primary" />
        <h1 class="text-lg font-semibold">{{ labels.usersTitle }}</h1>
      </div>
      <div class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
        <Button size="sm" @click="showCreateModal = true">
          <Plus class="h-4 w-4" />
          New User
        </Button>
        <span>{{ page }} / {{ totalPages }}</span>
        <Button variant="outline" size="sm" :disabled="page <= 1 || loading" @click="loadUsers(page - 1)">
          {{ labels.prev }}
        </Button>
        <Button variant="outline" size="sm" :disabled="page >= totalPages || loading" @click="loadUsers(page + 1)">
          {{ labels.next }}
        </Button>
      </div>
    </div>

    <div class="relative mb-4">
      <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
      <Input v-model="searchQuery" type="search" placeholder="Filter by email, name, or role..." class="pl-9" />
    </div>

    <Alert v-if="errorMsg" variant="destructive" class="mb-4">
      <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
      <span>{{ errorMsg }}</span>
    </Alert>

    <Alert v-if="successMsg" variant="success" class="mb-4">
      <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0" />
      <span>{{ successMsg }}</span>
    </Alert>

    <div v-if="loading" class="space-y-3">
      <Skeleton class="h-16 w-full" />
      <Skeleton class="h-16 w-full" />
    </div>

    <div v-else-if="filteredUsers.length === 0" class="rounded-lg border border-dashed border-border p-8 text-center text-sm text-muted-foreground">
      No users match the current filter.
    </div>

    <div v-else>
      <!-- Mobile Cards -->
      <div class="space-y-3 md:hidden">
        <div
          v-for="u in filteredUsers"
          :key="u.id"
          class="flex flex-col gap-3 rounded-lg border border-border bg-background/60 p-4"
        >
          <div class="min-w-0">
            <div class="font-medium text-foreground break-all">
              {{ u.email }}
              <span v-if="u.full_name" class="text-xs text-muted-foreground">({{ u.full_name }})</span>
            </div>
            <div class="mt-1.5 flex flex-wrap gap-1.5">
              <Badge v-for="r in u.roles" :key="r">{{ r }}</Badge>
              <Badge :variant="u.status === 'active' ? 'success' : 'destructive'">{{ u.status }}</Badge>
              <Badge :variant="u.mfa_enabled ? 'default' : 'secondary'">
                MFA: {{ u.mfa_enabled ? 'ON' : 'OFF' }}
              </Badge>
            </div>
          </div>

          <div class="flex flex-wrap gap-2">
            <Button variant="outline" size="sm" type="button" @click="openEditModal(u)">
              <Pencil class="h-3.5 w-3.5" />
              Edit
            </Button>
            <Button
              v-if="u.mfa_enabled"
              variant="outline"
              size="sm"
              type="button"
              @click="askAction(u, 'reset-mfa')"
            >
              <ShieldOff class="h-3.5 w-3.5" />
              {{ labels.resetMfa }}
            </Button>
            <Button
              variant="outline"
              size="sm"
              type="button"
              @click="askAction(u, 'force-password-reset')"
            >
              <KeyRound class="h-3.5 w-3.5" />
              {{ labels.forcePasswordReset }}
            </Button>
            <Button
              variant="destructive"
              size="sm"
              type="button"
              @click="askAction(u, 'delete')"
            >
              <Trash2 class="h-3.5 w-3.5" />
              Delete
            </Button>
          </div>
        </div>
      </div>

      <!-- Desktop Table -->
      <div class="hidden md:block overflow-x-auto rounded-lg border border-border">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-border bg-secondary/40 text-xs uppercase text-muted-foreground">
            <tr>
              <th class="px-4 py-3">User</th>
              <th class="px-4 py-3">Roles</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3">MFA</th>
              <th class="px-4 py-3 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border">
            <tr v-for="u in filteredUsers" :key="u.id" class="hover:bg-secondary/20 transition-colors">
              <td class="px-4 py-3">
                <div class="font-medium text-foreground">{{ u.email }}</div>
                <div v-if="u.full_name" class="text-xs text-muted-foreground">{{ u.full_name }}</div>
              </td>
              <td class="px-4 py-3">
                <div class="flex flex-wrap gap-1">
                  <Badge v-for="r in u.roles" :key="r">{{ r }}</Badge>
                </div>
              </td>
              <td class="px-4 py-3">
                <Badge :variant="u.status === 'active' ? 'success' : 'destructive'">{{ u.status }}</Badge>
              </td>
              <td class="px-4 py-3">
                <Badge :variant="u.mfa_enabled ? 'default' : 'secondary'">
                  {{ u.mfa_enabled ? 'ON' : 'OFF' }}
                </Badge>
              </td>
              <td class="px-4 py-3">
                <div class="flex flex-wrap justify-end gap-1.5">
                  <Button variant="outline" size="sm" type="button" @click="openEditModal(u)">
                    <Pencil class="h-3.5 w-3.5" />
                    Edit
                  </Button>
                  <Button
                    v-if="u.mfa_enabled"
                    variant="outline"
                    size="sm"
                    type="button"
                    @click="askAction(u, 'reset-mfa')"
                  >
                    <ShieldOff class="h-3.5 w-3.5" />
                    {{ labels.resetMfa }}
                  </Button>
                  <Button
                    variant="outline"
                    size="sm"
                    type="button"
                    @click="askAction(u, 'force-password-reset')"
                  >
                    <KeyRound class="h-3.5 w-3.5" />
                    {{ labels.forcePasswordReset }}
                  </Button>
                  <Button
                    variant="destructive"
                    size="sm"
                    type="button"
                    @click="askAction(u, 'delete')"
                  >
                    <Trash2 class="h-3.5 w-3.5" />
                    Delete
                  </Button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Create User Modal -->
    <Dialog
      :open="showCreateModal"
      title="Create User"
      description="Provision an authenticated user account with assigned roles."
      @update:open="(v) => { if (!v) showCreateModal = false; }"
    >
      <form class="space-y-4" @submit.prevent="createUser">
        <div class="space-y-1.5">
          <label class="text-xs font-medium text-muted-foreground">Email</label>
          <Input v-model="newEmail" type="email" required placeholder="user@company.com" />
        </div>
        <div class="space-y-1.5">
          <label class="text-xs font-medium text-muted-foreground">Full Name</label>
          <Input v-model="newFullName" type="text" placeholder="Full Name" />
        </div>
        <div class="space-y-1.5">
          <label class="text-xs font-medium text-muted-foreground">Password (min 12 chars)</label>
          <Input v-model="newPassword" type="password" required minlength="12" placeholder="••••••••••••" />
        </div>
        <div v-if="availableRoles.length > 0" class="space-y-2">
          <div class="text-xs font-medium text-muted-foreground">Roles</div>
          <div class="flex flex-wrap gap-1.5">
            <button
              v-for="r in availableRoles"
              :key="r"
              type="button"
              :class="[
                'cursor-pointer rounded-full border px-2.5 py-1 text-xs font-medium transition-colors',
                newRoles.includes(r)
                  ? 'border-primary bg-primary/15 text-primary'
                  : 'border-border bg-secondary/40 text-muted-foreground',
              ]"
              @click="toggleRole(newRoles, r)"
            >
              {{ r }}
            </button>
          </div>
        </div>
        <div class="flex justify-end gap-2">
          <Button variant="outline" size="sm" type="button" @click="showCreateModal = false">Cancel</Button>
          <Button size="sm" type="submit" :disabled="creating">{{ creating ? 'Creating...' : 'Create User' }}</Button>
        </div>
      </form>
    </Dialog>

    <!-- Edit User Modal -->
    <Dialog
      :open="Boolean(editingUser)"
      :title="`Edit ${editingUser?.email ?? ''}`"
      description="Update user profile, status, and RBAC roles."
      @update:open="(v) => { if (!v) editingUser = null; }"
    >
      <form class="space-y-4" @submit.prevent="saveUserEdit">
        <div class="space-y-1.5">
          <label class="text-xs font-medium text-muted-foreground">Full Name</label>
          <Input v-model="editFullName" type="text" />
        </div>
        <div class="space-y-1.5">
          <label class="text-xs font-medium text-muted-foreground">Account Status</label>
          <select
            v-model="editStatus"
            class="h-10 w-full rounded-lg border border-border bg-background px-3 text-base md:text-sm text-foreground"
          >
            <option value="active">Active</option>
            <option value="suspended">Suspended</option>
          </select>
        </div>
        <div v-if="availableRoles.length > 0" class="space-y-2">
          <div class="text-xs font-medium text-muted-foreground">Assigned Roles</div>
          <div class="flex flex-wrap gap-1.5">
            <button
              v-for="r in availableRoles.filter((x) => x !== 'ROLE_USER')"
              :key="r"
              type="button"
              :class="[
                'cursor-pointer rounded-full border px-2.5 py-1 text-xs font-medium transition-colors',
                editRoles.includes(r)
                  ? 'border-primary bg-primary/15 text-primary'
                  : 'border-border bg-secondary/40 text-muted-foreground',
              ]"
              @click="toggleRole(editRoles, r)"
            >
              {{ r }}
            </button>
          </div>
        </div>
        <div class="flex justify-end gap-2">
          <Button variant="outline" size="sm" type="button" @click="editingUser = null">Cancel</Button>
          <Button size="sm" type="submit" :disabled="savingEdit">{{ savingEdit ? 'Saving...' : 'Save Changes' }}</Button>
        </div>
      </form>
    </Dialog>

    <!-- Action Confirmation Modal -->
    <Dialog
      v-model:open="modalOpen"
      :title="
        pendingAction?.type === 'reset-mfa'
          ? labels.resetMfa
          : pendingAction?.type === 'delete'
            ? `Delete ${pendingAction?.user.email ?? ''}`
            : labels.forcePasswordReset
      "
      :description="
        pendingAction?.type === 'reset-mfa'
          ? labels.resetMfaConfirm
          : pendingAction?.type === 'delete'
            ? 'This permanently deletes the user account and all associated sessions.'
            : labels.forceResetConfirm
      "
    >
      <div class="flex justify-end gap-2">
        <Button variant="outline" size="sm" type="button" @click="modalOpen = false">{{ labels.cancel }}</Button>
        <Button variant="destructive" size="sm" type="button" :disabled="acting" @click="runAction">
          {{ acting ? '...' : labels.confirm }}
        </Button>
      </div>
    </Dialog>
  </Card>
</template>
