<script setup lang="ts">
import { cn } from '@/lib/utils';

const props = withDefaults(
  defineProps<{
    ariaLabel: string;
    label?: string;
    variant?: 'primary' | 'gold';
    class?: string;
  }>(),
  {
    variant: 'primary',
  },
);

const emit = defineEmits<{
  click: [event: MouseEvent];
}>();

const variantClass: Record<'primary' | 'gold', string> = {
  primary: 'bg-primary text-primary-foreground hover:bg-primary/90',
  gold: 'bg-accent text-accent-foreground hover:bg-accent/90',
};
</script>

<template>
  <button
    type="button"
    :aria-label="ariaLabel"
    :class="cn(
      'fixed right-4 bottom-20 z-40 inline-flex h-13 cursor-pointer items-center justify-center gap-2 rounded-full shadow-lg transition-transform active:scale-95 md:bottom-6',
      label ? 'px-5 text-sm font-semibold' : 'w-13',
      variantClass[variant],
      props.class,
    )"
    @click="emit('click', $event)"
  >
    <slot>+</slot>
    <span v-if="label">{{ label }}</span>
  </button>
</template>
