<script setup lang="ts">
import {
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogOverlay,
  DialogPortal,
  DialogRoot,
  DialogTitle,
} from 'reka-ui';

defineProps<{
  open: boolean;
  title: string;
  description?: string;
}>();

const emit = defineEmits<{
  'update:open': [value: boolean];
  close: [];
}>();

function handleOpenChange(val: boolean) {
  emit('update:open', val);
  if (!val) {
    emit('close');
  }
}
</script>

<template>
  <DialogRoot :open="open" @update:open="handleOpenChange">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-50 bg-black/60 backdrop-blur-xs" />
      <DialogContent
        class="fixed top-1/2 left-1/2 z-50 w-[92vw] max-w-md -translate-x-1/2 -translate-y-1/2 rounded-xl border border-border bg-card p-6 text-card-foreground shadow-xl focus:outline-none"
      >
        <div class="flex items-start justify-between gap-3">
          <DialogTitle class="text-lg font-semibold">{{ title }}</DialogTitle>
          <DialogClose
            aria-label="Close dialog"
            class="cursor-pointer rounded-md p-1 text-muted-foreground transition-colors hover:bg-secondary hover:text-foreground"
            @click="handleOpenChange(false)"
          >
            ✕
          </DialogClose>
        </div>
        <DialogDescription v-if="description" class="mt-2 text-sm text-muted-foreground">
          {{ description }}
        </DialogDescription>
        <div class="mt-5">
          <slot />
        </div>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
