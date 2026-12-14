<script setup lang="ts">
import { cn } from '@/lib/utils';

export interface BottomNavItem {
  key: string;
  label: string;
  href?: string;
  badge?: string | number;
}

const props = defineProps<{
  items: BottomNavItem[];
  active?: string;
  class?: string;
}>();

const emit = defineEmits<{
  select: [key: string];
}>();
</script>

<template>
  <nav
    aria-label="Mobile navigation"
    :class="cn(
      'fixed inset-x-0 bottom-0 z-40 border-t border-border bg-card/95 backdrop-blur-md pb-[env(safe-area-inset-bottom)] md:hidden',
      props.class,
    )"
  >
    <div class="flex items-stretch justify-around">
      <template v-for="item in items" :key="item.key">
        <a
          v-if="item.href"
          :href="item.href"
          :class="cn(
            'relative flex min-h-14 flex-1 flex-col items-center justify-center gap-0.5 px-2 py-1.5 text-[11px] font-medium transition-colors',
            active === item.key ? 'text-primary' : 'text-muted-foreground hover:text-foreground',
          )"
        >
          <slot :name="`icon-${item.key}`" />
          <span class="truncate max-w-full">{{ item.label }}</span>
          <span
            v-if="item.badge !== undefined"
            class="absolute top-1.5 right-1/4 rounded-full bg-primary px-1.5 text-[10px] font-bold text-primary-foreground"
          >
            {{ item.badge }}
          </span>
        </a>
        <button
          v-else
          type="button"
          :class="cn(
            'relative flex min-h-14 flex-1 cursor-pointer flex-col items-center justify-center gap-0.5 px-2 py-1.5 text-[11px] font-medium transition-colors',
            active === item.key ? 'text-primary' : 'text-muted-foreground hover:text-foreground',
          )"
          @click="emit('select', item.key)"
        >
          <slot :name="`icon-${item.key}`" />
          <span class="truncate max-w-full">{{ item.label }}</span>
          <span
            v-if="item.badge !== undefined"
            class="absolute top-1.5 right-1/4 rounded-full bg-primary px-1.5 text-[10px] font-bold text-primary-foreground"
          >
            {{ item.badge }}
          </span>
        </button>
      </template>
    </div>
  </nav>
</template>
