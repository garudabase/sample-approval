<script setup lang="ts">
import { onMounted, onUnmounted } from 'vue';
import { cn } from '@/lib/utils';

const props = withDefaults(
  defineProps<{
    open: boolean;
    title?: string;
    side?: 'left' | 'right' | 'bottom';
    class?: string;
  }>(),
  {
    side: 'left',
  },
);

const emit = defineEmits<{
  close: [];
}>();

function onKeydown(e: KeyboardEvent) {
  if (e.key === 'Escape' && props.open) {
    emit('close');
  }
}

onMounted(() => {
  if (typeof window !== 'undefined') {
    window.addEventListener('keydown', onKeydown);
  }
});

onUnmounted(() => {
  if (typeof window !== 'undefined') {
    window.removeEventListener('keydown', onKeydown);
  }
});

const sideClasses: Record<'left' | 'right' | 'bottom', string> = {
  left: 'inset-y-0 left-0 w-72 max-w-[85vw] border-r',
  right: 'inset-y-0 right-0 w-72 max-w-[85vw] border-l',
  bottom: 'inset-x-0 bottom-0 max-h-[85vh] rounded-t-2xl border-t pb-[env(safe-area-inset-bottom)]',
};
</script>

<template>
  <div
    v-if="open"
    class="fixed inset-0 z-50 bg-black/60 backdrop-blur-xs gb-animate-fade"
    role="dialog"
    aria-modal="true"
    :aria-label="title || 'Drawer'"
    @click.self="emit('close')"
  >
    <div
      :class="cn(
        'fixed flex flex-col border-border bg-card text-foreground shadow-2xl',
        sideClasses[side],
        props.class,
      )"
    >
      <div v-if="title" class="flex items-center justify-between border-b border-border px-4 py-3.5">
        <h2 class="text-sm font-semibold">{{ title }}</h2>
        <button
          type="button"
          aria-label="Close drawer"
          class="cursor-pointer rounded-md p-1 text-muted-foreground hover:bg-secondary hover:text-foreground"
          @click="emit('close')"
        >
          ✕
        </button>
      </div>
      <div class="flex-1 overflow-y-auto p-4">
        <slot />
      </div>
    </div>
  </div>
</template>
