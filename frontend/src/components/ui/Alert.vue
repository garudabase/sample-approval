<script setup lang="ts">
import { cva, type VariantProps } from 'class-variance-authority';
import { cn } from '@/lib/utils';

const alertVariants = cva('rounded-lg border px-4 py-3 text-sm flex items-start gap-2.5', {
  variants: {
    variant: {
      default: 'border-border bg-secondary/50 text-foreground',
      destructive: 'border-destructive/50 bg-destructive/10 text-red-700 dark:text-red-300',
      success: 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    },
  },
  defaultVariants: {
    variant: 'default',
  },
});

type AlertVariants = VariantProps<typeof alertVariants>;

const props = defineProps<{
  variant?: AlertVariants['variant'];
  class?: string;
}>();
</script>

<template>
  <div role="alert" :class="cn(alertVariants({ variant }), props.class)">
    <slot />
  </div>
</template>
