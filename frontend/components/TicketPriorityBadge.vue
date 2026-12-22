<script setup lang="ts">
import type { TicketPriority } from '~/types/api'

const props = defineProps<{ priority: TicketPriority }>()

const config = computed(() => {
  const map: Record<TicketPriority, { label: string; classes: string }> = {
    low: { label: 'Baixa', classes: 'bg-slate-100 text-slate-600' },
    medium: { label: 'Média', classes: 'bg-sky-100 text-sky-700' },
    high: { label: 'Alta', classes: 'bg-orange-100 text-orange-700' },
    urgent: { label: 'Urgente', classes: 'bg-rose-100 text-rose-700 font-semibold' },
  }
  return map[props.priority] ?? { label: props.priority, classes: 'bg-slate-100 text-slate-600' }
})
</script>

<template>
  <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium" :class="config.classes">
    {{ config.label }}
  </span>
</template>
