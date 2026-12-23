<script setup lang="ts">
import type { TicketPriority } from '~/types/api'

const props = defineProps<{ priority: TicketPriority }>()

const config = computed(() => {
  const map: Record<TicketPriority, { label: string; badge: string; dot: string }> = {
    low: {
      label: 'Baixa',
      badge: 'bg-zinc-50 text-zinc-600 border-zinc-200/80 dark:bg-zinc-800/70 dark:text-zinc-400 dark:border-zinc-700/80',
      dot: 'bg-zinc-400 dark:bg-zinc-500',
    },
    medium: {
      label: 'Média',
      badge: 'bg-sky-50/70 text-sky-800 border-sky-200/70 dark:bg-sky-950/50 dark:text-sky-300 dark:border-sky-800/60',
      dot: 'bg-sky-500 dark:bg-sky-400',
    },
    high: {
      label: 'Alta',
      badge: 'bg-amber-50/80 text-amber-800 border-amber-200/80 dark:bg-amber-950/50 dark:text-amber-300 dark:border-amber-800/60',
      dot: 'bg-amber-500 dark:bg-amber-400',
    },
    urgent: {
      label: 'Urgente',
      badge: 'bg-rose-50/80 text-rose-800 border-rose-200/80 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-800/60',
      dot: 'bg-rose-500 dark:bg-rose-400',
    },
  }
  return (
    map[props.priority] ?? {
      label: props.priority,
      badge: 'bg-zinc-50 text-zinc-600 border-zinc-200/80 dark:bg-zinc-800/70 dark:text-zinc-400 dark:border-zinc-700/80',
      dot: 'bg-zinc-400 dark:bg-zinc-500',
    }
  )
})
</script>

<template>
  <span
    class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-xs font-medium border whitespace-nowrap"
    :class="config.badge"
  >
    <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="config.dot" />
    <span>{{ config.label }}</span>
  </span>
</template>
