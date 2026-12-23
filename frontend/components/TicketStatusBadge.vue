<script setup lang="ts">
import type { TicketStatus } from '~/types/api'

const props = defineProps<{ status: TicketStatus }>()

const config = computed(() => {
  const map: Record<TicketStatus, { label: string; badge: string; dot: string }> = {
    open: {
      label: 'Aberto',
      badge: 'bg-sky-50/80 text-sky-800 border-sky-200/80 dark:bg-sky-950/50 dark:text-sky-300 dark:border-sky-800/60',
      dot: 'bg-sky-500 dark:bg-sky-400',
    },
    in_progress: {
      label: 'Em andamento',
      badge: 'bg-blue-50/70 text-blue-800 border-blue-200/80 dark:bg-blue-950/50 dark:text-blue-300 dark:border-blue-800/60',
      dot: 'bg-blue-500 dark:bg-blue-400',
    },
    waiting_customer: {
      label: 'Aguardando cliente',
      badge: 'bg-amber-50/80 text-amber-800 border-amber-200/80 dark:bg-amber-950/50 dark:text-amber-300 dark:border-amber-800/60',
      dot: 'bg-amber-500 dark:bg-amber-400',
    },
    resolved: {
      label: 'Resolvido',
      badge: 'bg-emerald-50/80 text-emerald-800 border-emerald-200/80 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800/60',
      dot: 'bg-emerald-500 dark:bg-emerald-400',
    },
    closed: {
      label: 'Fechado',
      badge: 'bg-zinc-100 text-zinc-600 border-zinc-200/80 dark:bg-zinc-800/80 dark:text-zinc-400 dark:border-zinc-700/80',
      dot: 'bg-zinc-400 dark:bg-zinc-500',
    },
  }
  return (
    map[props.status] ?? {
      label: props.status,
      badge: 'bg-zinc-100 text-zinc-700 border-zinc-200/80 dark:bg-zinc-800/80 dark:text-zinc-300 dark:border-zinc-700/80',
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
