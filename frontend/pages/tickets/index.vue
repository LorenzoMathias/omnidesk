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

function formatShortDate(iso: string): string {
  const date = new Date(iso)
  const day = date.toLocaleDateString('pt-BR', { day: '2-digit', month: 'short' }).replace('.', '')
  const time = date.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })
  return `${day}, ${time}`
}

function cleanUserName(name?: string): string {
  if (!name) return ''
  return name.replace(/\s*\([^)]*\)\s*/g, ' ').trim() || name
}

function handleCreated(): void {
  page.value = 1
  fetchTickets()
}

onMounted(fetchTickets)
</script>

<template>
  <div class="space-y-5">
    <!-- Header -->
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Chamados</h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400 mt-0.5">
          Acompanhe solicitações de suporte, incidentes e comentários.
        </p>
      </div>

      <button
        type="button"
        class="h-9 px-3.5 rounded-md bg-zinc-900 hover:bg-zinc-800 dark:bg-zinc-100 dark:hover:bg-zinc-200 text-white dark:text-zinc-900 text-sm font-medium inline-flex items-center gap-1.5 transition-colors"
        @click="showCreateModal = true"
      >
        <svg
          class="w-4 h-4"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-linejoin="round"
        >
          <path d="M5 12h14" />
          <path d="M12 5v14" />
        </svg>
        <span>Novo chamado</span>
      </button>
    </div>

    <!-- Filtros -->
    <div class="bg-white dark:bg-zinc-900 rounded-lg border border-zinc-200/80 dark:border-zinc-800 p-3">
      <form class="flex flex-col md:flex-row gap-2.5" @submit.prevent="applyFilters">
        <div class="relative flex-1 min-w-0">
          <svg
            class="w-4 h-4 text-zinc-400 dark:text-zinc-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <circle cx="11" cy="11" r="8" />
            <path d="m21 21-4.3-4.3" />
          </svg>
          <input
            v-model="search"
            type="search"
            placeholder="Buscar por código, título ou descrição..."
            class="w-full h-9 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 pl-9 pr-3 text-sm text-zinc-900 dark:text-zinc-100 placeholder:text-zinc-400 dark:placeholder:text-zinc-500 focus:border-zinc-400 dark:focus:border-zinc-600 focus:ring-2 focus:ring-zinc-900/5 dark:focus:ring-zinc-100/10 outline-none transition"
          >
        </div>

        <select
          v-model="statusFilter"
          class="md:w-44 h-9 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 px-2.5 text-sm text-zinc-700 dark:text-zinc-200 focus:border-zinc-400 dark:focus:border-zinc-600 outline-none shrink-0"
          @change="applyFilters"
        >
          <option value="">Todos os status</option>
          <option value="open">Aberto</option>
          <option value="in_progress">Em andamento</option>
          <option value="waiting_customer">Aguardando cliente</option>
          <option value="resolved">Resolvido</option>
          <option value="closed">Fechado</option>
        </select>

        <select
          v-model="priorityFilter"
          class="md:w-44 h-9 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 px-2.5 text-sm text-zinc-700 dark:text-zinc-200 focus:border-zinc-400 dark:focus:border-zinc-600 outline-none shrink-0"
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
          class="h-9 px-4 rounded-md border border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-950 hover:bg-zinc-100 dark:hover:bg-zinc-800 text-zinc-800 dark:text-zinc-200 text-sm font-medium transition-colors shrink-0"
        >
          Filtrar
        </button>
      </form>
    </div>

    <div
      v-if="error"
      class="px-4 py-3 rounded-lg bg-rose-50/80 dark:bg-rose-950/50 border border-rose-200/80 dark:border-rose-800/60 text-rose-800 dark:text-rose-300 text-sm"
    >
      {{ error }}
    </div>

    <!-- Tabela de chamados -->
    <div class="bg-white dark:bg-zinc-900 rounded-lg border border-zinc-200/80 dark:border-zinc-800 overflow-hidden">
      <!-- Cabeçalho -->
      <div
        v-if="!loading && tickets.length > 0"
        class="hidden md:flex items-center gap-4 px-4 py-2.5 bg-zinc-50/80 dark:bg-zinc-950/60 border-b border-zinc-200/80 dark:border-zinc-800 text-[11px] font-medium text-zinc-500 dark:text-zinc-400 uppercase tracking-wider"
      >
        <div class="w-24 shrink-0">ID</div>
        <div class="flex-1 min-w-0">Assunto</div>
        <div class="w-40 shrink-0">Status</div>
        <div class="w-24 shrink-0">Prioridade</div>
        <div class="w-28 shrink-0 text-right">Criado em</div>
      </div>

      <div v-if="loading" class="p-12 text-center text-sm text-zinc-500 dark:text-zinc-400">
        Carregando chamados...
      </div>

      <div v-else-if="tickets.length === 0" class="p-12 text-center">
        <p class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Nenhum chamado encontrado.</p>
        <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-1">Ajuste os filtros ou abra um novo chamado.</p>
      </div>

      <div v-else class="divide-y divide-zinc-200/70 dark:divide-zinc-800/80">
        <NuxtLink
          v-for="ticket in tickets"
          :key="ticket.id"
          :to="`/tickets/${ticket.id}`"
          class="group flex flex-col md:flex-row md:items-center gap-2.5 md:gap-4 px-4 py-3.5 hover:bg-zinc-50/80 dark:hover:bg-zinc-800/40 transition-colors"
        >
          <!-- ID -->
          <div class="md:w-24 shrink-0 flex items-center justify-between md:block">
            <span class="font-mono tabular-nums text-xs text-zinc-500 dark:text-zinc-400">
              {{ ticket.code }}
            </span>
            <span class="md:hidden text-xs text-zinc-400 dark:text-zinc-500 tabular-nums">
              {{ formatShortDate(ticket.created_at) }}
            </span>
          </div>

          <!-- Assunto + metadado discreto em 1 linha -->
          <div class="flex-1 min-w-0">
            <h3 class="text-sm font-medium text-zinc-900 dark:text-zinc-100 truncate group-hover:text-zinc-950 dark:group-hover:text-white">
              {{ ticket.title }}
            </h3>

            <div class="mt-1 flex items-center gap-1.5 text-xs text-zinc-500 dark:text-zinc-400 truncate">
              <span class="shrink-0">{{ categoryLabels[ticket.category] || ticket.category }}</span>
              <template v-if="ticket.requester">
                <span class="text-zinc-300 dark:text-zinc-700">&middot;</span>
                <span class="truncate">{{ cleanUserName(ticket.requester.name) }}</span>
              </template>
              <template v-if="ticket.assignee">
                <span class="text-zinc-400 dark:text-zinc-600">&rarr;</span>
                <span class="truncate text-zinc-600 dark:text-zinc-300">{{ cleanUserName(ticket.assignee.name) }}</span>
              </template>
            </div>
          </div>

          <!-- Badges (mobile lado a lado, desktop colunas fixas) -->
          <div class="flex items-center gap-2 md:contents">
            <div class="md:w-40 shrink-0">
              <TicketStatusBadge :status="ticket.status" />
            </div>

            <div class="md:w-24 shrink-0">
              <TicketPriorityBadge :priority="ticket.priority" />
            </div>
          </div>

          <!-- Data e comentários (desktop) -->
          <div class="hidden md:flex md:w-28 shrink-0 flex-col items-end gap-0.5 tabular-nums">
            <span class="text-xs text-zinc-500 dark:text-zinc-400 whitespace-nowrap">
              {{ formatShortDate(ticket.created_at) }}
            </span>
            <span
              v-if="ticket.comments_count && ticket.comments_count > 0"
              class="inline-flex items-center gap-1 text-[11px] text-zinc-400 dark:text-zinc-500"
              :title="`${ticket.comments_count} comentário(s)`"
            >
              <svg
                class="w-3 h-3"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.75"
                stroke-linecap="round"
                stroke-linejoin="round"
              >
                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />
              </svg>
              <span>{{ ticket.comments_count }}</span>
            </span>
          </div>
        </NuxtLink>
      </div>

      <!-- Paginação -->
      <div
        v-if="meta && meta.last_page > 1"
        class="px-4 py-2.5 bg-zinc-50/70 dark:bg-zinc-950/60 border-t border-zinc-200/80 dark:border-zinc-800 flex items-center justify-between text-xs text-zinc-500 dark:text-zinc-400 tabular-nums"
      >
        <span>Página {{ meta.current_page }} de {{ meta.last_page }} &middot; {{ meta.total }} chamados</span>
        <div class="flex gap-1.5">
          <button
            type="button"
            :disabled="page <= 1"
            class="h-8 px-3 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 text-zinc-700 dark:text-zinc-300 hover:bg-zinc-50 dark:hover:bg-zinc-800 font-medium disabled:opacity-40 transition-colors"
            @click="page--; fetchTickets()"
          >
            Anterior
          </button>
          <button
            type="button"
            :disabled="page >= meta.last_page"
            class="h-8 px-3 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 text-zinc-700 dark:text-zinc-300 hover:bg-zinc-50 dark:hover:bg-zinc-800 font-medium disabled:opacity-40 transition-colors"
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
