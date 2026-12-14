<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { AlertCircle, CheckCircle2, Pencil, Plus, Search, Shield, Trash2 } from '@lucide/vue';
import Alert from './ui/Alert.vue';
import Badge from './ui/Badge.vue';
import Button from './ui/Button.vue';
import Card from './ui/Card.vue';
import Dialog from './ui/Dialog.vue';
import Input from './ui/Input.vue';
import Skeleton from './ui/Skeleton.vue';

interface RoleItem {
  id: string;
  name: string;
  description: string;
  is_system: boolean;
  permissions: string[];
}

interface PermissionItem {
  code: string;
  description: string;
}

const props = defineProps<{
  labels: {
    rolesTitle: string;
    createRole: string;
    roleName: string;
    roleDesc: string;
    roleCreatedOk: string;
  };
}>();

const roles = ref<RoleItem[]>([]);
const availablePermissions = ref<PermissionItem[]>([]);
const loading = ref(true);
const errorMsg = ref('');
const successMsg = ref('');
const searchQuery = ref('');

const showCreateModal = ref(false);
const name = ref('');
const description = ref('');
const selectedPermissions = ref<string[]>([]);
const creating = ref(false);

const editingRole = ref<RoleItem | null>(null);
const editDescription = ref('');
const editPermissions = ref<string[]>([]);
const savingEdit = ref(false);

const deletingRole = ref<RoleItem | null>(null);
const deleting = ref(false);

const filteredRoles = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return roles.value;
  return roles.value.filter(
    (r) =>
      r.name.toLowerCase().includes(q) ||
      r.description.toLowerCase().includes(q) ||
      r.permissions.some((p) => p.toLowerCase().includes(q)),
  );
});

function togglePerm(list: string[], code: string) {
  const idx = list.indexOf(code);
  if (idx >= 0) list.splice(idx, 1);
  else list.push(code);
}

async function loadRoles() {
  loading.value = true;
  errorMsg.value = '';
  try {
    const res = await fetch('/api/roles');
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
      roles?: RoleItem[];
      available_permissions?: PermissionItem[];
    };
    roles.value = data.roles ?? [];
    availablePermissions.value = data.available_permissions ?? [];
  } finally {
    loading.value = false;
  }
}

async function createRole() {
  creating.value = true;
  errorMsg.value = '';
  successMsg.value = '';
  try {
    const res = await fetch('/api/roles', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        name: name.value,
        description: description.value,
        permissions: selectedPermissions.value,
      }),
    });
    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string };
      errorMsg.value = err.detail ?? `Failed (${res.status})`;
      return;
    }
    successMsg.value = props.labels.roleCreatedOk;
    showCreateModal.value = false;
    name.value = '';
    description.value = '';
    selectedPermissions.value = [];
    await loadRoles();
  } finally {
    creating.value = false;
  }
}

function openEditModal(role: RoleItem) {
  editingRole.value = role;
  editDescription.value = role.description;
  editPermissions.value = [...role.permissions];
}

async function saveRoleEdit() {
  if (!editingRole.value) return;
  savingEdit.value = true;
  errorMsg.value = '';
  successMsg.value = '';
  try {
    const res = await fetch(`/api/roles/${encodeURIComponent(editingRole.value.id)}`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        description: editDescription.value,
        permissions: editPermissions.value,
      }),
    });
    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string };
      errorMsg.value = err.detail ?? `Failed (${res.status})`;
      return;
    }
    successMsg.value = `Updated role ${editingRole.value.name}.`;
    editingRole.value = null;
    await loadRoles();
  } finally {
    savingEdit.value = false;
  }
}

async function confirmDeleteRole() {
  if (!deletingRole.value) return;
  deleting.value = true;
  errorMsg.value = '';
  successMsg.value = '';
  try {
    const res = await fetch(`/api/roles/${encodeURIComponent(deletingRole.value.id)}`, {
      method: 'DELETE',
    });
    if (!res.ok) {
      const err = (await res.json().catch(() => ({}))) as { detail?: string };
      errorMsg.value = err.detail ?? `Failed (${res.status})`;
      return;
    }
    successMsg.value = `Deleted role ${deletingRole.value.name}.`;
    deletingRole.value = null;
    await loadRoles();
  } finally {
    deleting.value = false;
  }
}

onMounted(loadRoles);
</script>

<template>
  <Card class="p-4 sm:p-6">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-2.5">
        <Shield class="h-5 w-5 text-primary" />
        <h1 class="text-lg font-semibold">{{ labels.rolesTitle }}</h1>
      </div>
      <Button size="sm" @click="showCreateModal = true">
        <Plus class="h-4 w-4" />
        {{ labels.createRole }}
      </Button>
    </div>

    <div class="relative mb-4">
      <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
      <Input v-model="searchQuery" type="search" placeholder="Filter roles or permissions..." class="pl-9" />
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

    <div v-else-if="filteredRoles.length === 0" class="rounded-lg border border-dashed border-border p-8 text-center text-sm text-muted-foreground">
      No roles match the current filter.
    </div>

    <div v-else>
      <!-- Mobile Cards -->
      <div class="space-y-3 md:hidden">
        <div
          v-for="r in filteredRoles"
          :key="r.id"
          class="rounded-lg border border-border bg-background/60 p-4 space-y-3"
        >
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
              <div class="flex items-center gap-2">
                <span class="font-semibold text-foreground">{{ r.name }}</span>
                <Badge v-if="r.is_system" variant="default">System</Badge>
              </div>
              <p class="text-xs text-muted-foreground">{{ r.description || '—' }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
              <Button
                v-if="r.name !== 'ROLE_SUPER_ADMIN'"
                variant="outline"
                size="sm"
                type="button"
                @click="openEditModal(r)"
              >
                <Pencil class="h-3.5 w-3.5" />
                Edit
              </Button>
              <Button
                v-if="!r.is_system"
                variant="destructive"
                size="sm"
                type="button"
                @click="deletingRole = r"
              >
                <Trash2 class="h-3.5 w-3.5" />
                Delete
              </Button>
            </div>
          </div>
          <div v-if="r.permissions.length > 0" class="flex flex-wrap gap-1.5">
            <Badge v-for="perm in r.permissions" :key="perm" variant="secondary">{{ perm }}</Badge>
          </div>
          <div v-else class="text-xs text-muted-foreground">No explicit permissions assigned.</div>
        </div>
      </div>

      <!-- Desktop Table -->
      <div class="hidden md:block overflow-x-auto rounded-lg border border-border">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-border bg-secondary/40 text-xs uppercase text-muted-foreground">
            <tr>
              <th class="px-4 py-3">Role</th>
              <th class="px-4 py-3">Description</th>
              <th class="px-4 py-3">Permissions</th>
              <th class="px-4 py-3 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-border">
            <tr v-for="r in filteredRoles" :key="r.id" class="hover:bg-secondary/20 transition-colors align-top">
              <td class="px-4 py-3 whitespace-nowrap">
                <div class="flex items-center gap-2">
                  <span class="font-semibold text-foreground">{{ r.name }}</span>
                  <Badge v-if="r.is_system" variant="default">System</Badge>
                </div>
              </td>
              <td class="px-4 py-3 text-xs text-muted-foreground max-w-[240px]">
                {{ r.description || '—' }}
              </td>
              <td class="px-4 py-3">
                <div v-if="r.permissions.length > 0" class="flex flex-wrap gap-1">
                  <Badge v-for="perm in r.permissions" :key="perm" variant="secondary">{{ perm }}</Badge>
                </div>
                <span v-else class="text-xs text-muted-foreground">No explicit permissions</span>
              </td>
              <td class="px-4 py-3 whitespace-nowrap">
                <div class="flex justify-end gap-1.5">
                  <Button
                    v-if="r.name !== 'ROLE_SUPER_ADMIN'"
                    variant="outline"
                    size="sm"
                    type="button"
                    @click="openEditModal(r)"
                  >
                    <Pencil class="h-3.5 w-3.5" />
                    Edit
                  </Button>
                  <Button
                    v-if="!r.is_system"
                    variant="destructive"
                    size="sm"
                    type="button"
                    @click="deletingRole = r"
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

    <!-- Create Role Modal -->
    <Dialog
      :open="showCreateModal"
      :title="labels.createRole"
      description="Role names are auto-prefixed with ROLE_ (e.g. SUPPORT_LEAD)."
      @update:open="(v) => { if (!v) showCreateModal = false; }"
    >
      <form class="space-y-4" @submit.prevent="createRole">
        <div class="space-y-1.5">
          <label class="text-xs font-medium text-muted-foreground">{{ labels.roleName }}</label>
          <Input v-model="name" type="text" required placeholder="e.g. ROLE_AUDITOR" />
        </div>
        <div class="space-y-1.5">
          <label class="text-xs font-medium text-muted-foreground">{{ labels.roleDesc }}</label>
          <Input v-model="description" type="text" placeholder="Short description of responsibilities" />
        </div>
        <div v-if="availablePermissions.length > 0" class="space-y-2">
          <div class="text-xs font-medium text-muted-foreground">
            Permissions ({{ selectedPermissions.length }} selected)
          </div>
          <div class="flex flex-wrap gap-1.5 max-h-44 overflow-y-auto">
            <button
              v-for="perm in availablePermissions"
              :key="perm.code"
              type="button"
              :class="[
                'cursor-pointer rounded-full border px-2.5 py-1 text-xs font-medium transition-colors',
                selectedPermissions.includes(perm.code)
                  ? 'border-primary bg-primary/15 text-primary'
                  : 'border-border bg-secondary/40 text-muted-foreground',
              ]"
              @click="togglePerm(selectedPermissions, perm.code)"
            >
              {{ perm.code }}
            </button>
          </div>
        </div>
        <div class="flex justify-end gap-2">
          <Button type="button" variant="outline" size="sm" @click="showCreateModal = false">Cancel</Button>
          <Button type="submit" size="sm" :disabled="creating">{{ creating ? 'Saving...' : labels.createRole }}</Button>
        </div>
      </form>
    </Dialog>

    <!-- Edit Role Modal -->
    <Dialog
      :open="Boolean(editingRole)"
      :title="`Edit ${editingRole?.name ?? ''}`"
      description="Update description and granular permissions."
      @update:open="(v) => { if (!v) editingRole = null; }"
    >
      <form class="space-y-4" @submit.prevent="saveRoleEdit">
        <div class="space-y-1.5">
          <label class="text-xs font-medium text-muted-foreground">{{ labels.roleDesc }}</label>
          <Input v-model="editDescription" type="text" />
        </div>
        <div class="space-y-2">
          <div class="text-xs font-medium text-muted-foreground">Permissions</div>
          <div class="flex flex-wrap gap-1.5 max-h-44 overflow-y-auto">
            <button
              v-for="perm in availablePermissions"
              :key="perm.code"
              type="button"
              :class="[
                'cursor-pointer rounded-full border px-2.5 py-1 text-xs font-medium transition-colors',
                editPermissions.includes(perm.code)
                  ? 'border-primary bg-primary/15 text-primary'
                  : 'border-border bg-secondary/40 text-muted-foreground',
              ]"
              @click="togglePerm(editPermissions, perm.code)"
            >
              {{ perm.code }}
            </button>
          </div>
        </div>
        <div class="flex justify-end gap-2">
          <Button variant="outline" size="sm" type="button" @click="editingRole = null">Cancel</Button>
          <Button size="sm" type="submit" :disabled="savingEdit">{{ savingEdit ? 'Saving...' : 'Save Changes' }}</Button>
        </div>
      </form>
    </Dialog>

    <!-- Delete Role Confirmation Modal -->
    <Dialog
      :open="Boolean(deletingRole)"
      :title="`Delete ${deletingRole?.name ?? ''}`"
      description="This permanently removes the custom role. Users with this role will lose its permissions."
      @update:open="(v) => { if (!v) deletingRole = null; }"
    >
      <div class="flex justify-end gap-2">
        <Button variant="outline" size="sm" type="button" @click="deletingRole = null">Cancel</Button>
        <Button variant="destructive" size="sm" type="button" :disabled="deleting" @click="confirmDeleteRole">
          {{ deleting ? 'Deleting...' : 'Delete Role' }}
        </Button>
      </div>
    </Dialog>
  </Card>
</template>
