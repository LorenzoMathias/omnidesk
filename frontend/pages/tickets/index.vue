<script setup lang="ts">
import type { PaginatedResponse, Ticket } from '~/types/api'

const { apiFetch } = useApi()

const tickets = ref<Ticket[]>([])
const meta = ref<PaginatedResponse<Ticket>['meta'] | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)
const showCreateModal = ref(false)

const search = ref('')
const statusFilter = ref('')
const priorityFilter = ref('')
const page = ref(1)

const categoryLabels: Record<string, string> = {
  infrastructure: 'Infraestrutura',
  access: 'Acesso / SSO',
  software: 'Software',
  billing: 'Faturamento',
  other: 'Outros',
}

async function fetchTickets(): Promise<void> {
  loading.value = true
  error.value = null

  try {
    const query = new URLSearchParams()
    query.set('page', String(page.value))
    if (search.value.trim()) query.set('search', search.value.trim())
    if (statusFilter.value) query.set('status', statusFilter.value)
    if (priorityFilter.value) query.set('priority', priorityFilter.value)

    const res = await apiFetch<PaginatedResponse<Ticket>>(`/api/v1/tickets?${query.toString()}`)
    tickets.value = res.data
    meta.value = res.meta
  } catch (err: any) {
    error.value = err?.data?.message || 'Erro ao carregar chamados.'
  } finally {
    loading.value = false
  }
}

function applyFilters(): void {
  page.value = 1
  fetchTickets()
}

function formatDate(iso: string): string {
  return new Date(iso).toLocaleString('pt-BR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

function handleCreated(): void {
  page.value = 1
  fetchTickets()
}

onMounted(fetchTickets)
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">Chamados (Tickets)</h1>
        <p class="text-sm text-slate-500 mt-0.5">
          Acompanhe solicitações de suporte, incidentes e comentários em tempo real.
        </p>
      </div>

      <button
        type="button"
        class="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold shadow-sm transition"
        @click="showCreateModal = true"
      >
        + Novo Chamado
      </button>
    </div>

    <!-- Filtros -->
    <div class="bg-white rounded-xl border border-slate-200 p-4 mb-6 shadow-sm">
      <form class="grid grid-cols-1 md:grid-cols-4 gap-3" @submit.prevent="applyFilters">
        <input
          v-model="search"
          type="search"
          placeholder="Buscar por código, título ou descrição..."
          class="md:col-span-2 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none"
        >

        <select
          v-model="statusFilter"
          class="rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white focus:border-blue-500 outline-none"
          @change="applyFilters"
        >
          <option value="">Todos os status</option>
          <option value="open">Aberto</option>
          <option value="in_progress">Em andamento</option>
          <option value="waiting_customer">Aguardando cliente</option>
          <option value="resolved">Resolvido</option>
          <option value="closed">Fechado</option>
        </select>

        <div class="flex gap-2">
          <select
            v-model="priorityFilter"
            class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white focus:border-blue-500 outline-none"
            @change="applyFilters"
          >
            <option value="">Todas prioridades</option>
            <option value="low">Baixa</option>
            <option value="medium">Média</option>
            <option value="high">Alta</option>
            <option value="urgent">Urgente</option>
          </select>

          <button
            type="submit"
            class="px-3.5 py-2 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-sm font-medium"
          >
            Filtrar
          </button>
        </div>
      </form>
    </div>

    <div v-if="error" class="mb-4 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
      {{ error }}
    </div>

    <!-- Lista de chamados -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
      <div v-if="loading" class="p-10 text-center text-sm text-slate-500">
        Carregando chamados...
      </div>

      <div v-else-if="tickets.length === 0" class="p-12 text-center">
        <p class="text-slate-600 font-medium">Nenhum chamado encontrado.</p>
        <p class="text-xs text-slate-400 mt-1">Ajuste os filtros ou abra um novo chamado.</p>
      </div>

      <div v-else class="divide-y divide-slate-100">
        <NuxtLink
          v-for="ticket in tickets"
          :key="ticket.id"
          :to="`/tickets/${ticket.id}`"
          class="block px-6 py-4 hover:bg-slate-50 transition-colors"
        >
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex-1">
              <div class="flex items-center gap-2.5 flex-wrap">
                <span class="font-mono text-xs font-semibold text-blue-600 bg-blue-50 px-2 py-0.5 rounded">
                  {{ ticket.code }}
                </span>
                <TicketStatusBadge :status="ticket.status" />
                <TicketPriorityBadge :priority="ticket.priority" />
                <span class="text-xs text-slate-400">
                  {{ categoryLabels[ticket.category] || ticket.category }}
                </span>
              </div>

              <h3 class="mt-2 text-base font-semibold text-slate-900 truncate">
                {{ ticket.title }}
              </h3>

              <p class="mt-1 text-sm text-slate-500 line-clamp-2">
                {{ ticket.description }}
              </p>
            </div>

            <div class="text-right text-xs text-slate-500 shrink-0 space-y-1">
              <div v-if="ticket.requester">Solicitante: <strong class="text-slate-700">{{ ticket.requester.name }}</strong></div>
              <div v-if="ticket.assignee">Responsável: <strong class="text-slate-700">{{ ticket.assignee.name }}</strong></div>
              <div class="text-slate-400">{{ formatDate(ticket.created_at) }}</div>
              <div v-if="typeof ticket.comments_count === 'number'" class="text-slate-400">
                {{ ticket.comments_count }} comentário(s)
              </div>
            </div>
          </div>
        </NuxtLink>
      </div>

      <!-- Paginação -->
      <div
        v-if="meta && meta.last_page > 1"
        class="px-6 py-3 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs text-slate-600"
      >
        <span>Página {{ meta.current_page }} de {{ meta.last_page }} ({{ meta.total }} chamados)</span>
        <div class="flex gap-2">
          <button
            type="button"
            :disabled="page <= 1"
            class="px-3 py-1.5 rounded border border-slate-300 bg-white disabled:opacity-40"
            @click="page--; fetchTickets()"
          >
            Anterior
          </button>
          <button
            type="button"
            :disabled="page >= meta.last_page"
            class="px-3 py-1.5 rounded border border-slate-300 bg-white disabled:opacity-40"
            @click="page++; fetchTickets()"
          >
            Próxima
          </button>
        </div>
      </div>
    </div>

    <CreateTicketModal
      v-if="showCreateModal"
      @close="showCreateModal = false"
      @created="handleCreated"
    />
  </div>
</template>
