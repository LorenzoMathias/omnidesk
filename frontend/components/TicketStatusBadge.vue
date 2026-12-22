<script setup lang="ts">
import type { TicketStatus } from '~/types/api'

const props = defineProps<{ status: TicketStatus }>()

const config = computed(() => {
  const map: Record<TicketStatus, { label: string; classes: string }> = {
    open: { label: 'Aberto', classes: 'bg-blue-50 text-blue-700 border-blue-200' },
    in_progress: { label: 'Em andamento', classes: 'bg-indigo-50 text-indigo-700 border-indigo-200' },
    waiting_customer: { label: 'Aguardando cliente', classes: 'bg-amber-50 text-amber-700 border-amber-200' },
    resolved: { label: 'Resolvido', classes: 'bg-emerald-50 text-emerald-700 border-emerald-200' },
    closed: { label: 'Fechado', classes: 'bg-slate-100 text-slate-600 border-slate-200' },
  }
  return map[props.status] ?? { label: props.status, classes: 'bg-slate-100 text-slate-700 border-slate-200' }
})
</script>

<template>
  <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border" :class="config.classes">
    {{ config.label }}
  </span>
</template>
