<script setup lang="ts">
import type { AiRagResponse, Ticket, TicketComment, TicketPriority, TicketStatus } from '~/types/api'

const route = useRoute()
const auth = useAuth()
const { apiFetch } = useApi()

const ticket = ref<Ticket | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)

const selectedStatus = ref<TicketStatus>('open')
const selectedPriority = ref<TicketPriority>('medium')
const updating = ref(false)
const updateSuccess = ref<string | null>(null)

const commentBody = ref('')
const commentInternal = ref(false)
const sendingComment = ref(false)

const aiSuggestion = ref<AiRagResponse | null>(null)
const aiLoading = ref(false)
const aiError = ref<string | null>(null)
const aiFinopsExpanded = ref(false)

const categoryLabels: Record<string, string> = {
  infrastructure: 'Infraestrutura',
  access: 'Acesso / SSO',
  software: 'Software',
  billing: 'Faturamento',
  other: 'Outros',
}

async function loadTicket(): Promise<void> {
  loading.value = true
  error.value = null
  try {
    const res = await apiFetch<{ data: Ticket }>(`/api/v1/tickets/${route.params.id}`)
    ticket.value = res.data
    selectedStatus.value = res.data.status
    selectedPriority.value = res.data.priority
  } catch (err: any) {
    error.value = err?.data?.message || 'Não foi possível carregar o chamado.'
  } finally {
    loading.value = false
  }
}

async function updateTicket(): Promise<void> {
  if (!ticket.value) return
  updating.value = true
  updateSuccess.value = null
  try {
    const res = await apiFetch<{ data: Ticket }>(`/api/v1/tickets/${ticket.value.id}`, {
      method: 'PATCH',
      body: {
        status: selectedStatus.value,
        priority: selectedPriority.value,
      },
    })
    ticket.value = {
      ...res.data,
      comments: ticket.value.comments,
    }
    updateSuccess.value = 'Alterações salvas.'
  } catch (err: any) {
    error.value = err?.data?.message || 'Erro ao atualizar o chamado.'
  } finally {
    updating.value = false
  }
}

async function addComment(): Promise<void> {
  if (!ticket.value || !commentBody.value.trim()) return
  sendingComment.value = true
  try {
    const res = await apiFetch<{ data: TicketComment }>(`/api/v1/tickets/${ticket.value.id}/comments`, {
      method: 'POST',
      body: {
        body: commentBody.value.trim(),
        is_internal: auth.isStaff.value ? commentInternal.value : false,
      },
    })
    ticket.value.comments = [...(ticket.value.comments ?? []), res.data]
    commentBody.value = ''
    commentInternal.value = false
  } catch (err: any) {
    error.value = err?.data?.message || 'Erro ao adicionar comentário.'
  } finally {
    sendingComment.value = false
  }
}

async function generateAiSuggestion(): Promise<void> {
  if (!ticket.value) return
  aiLoading.value = true
  aiError.value = null
  aiFinopsExpanded.value = false
  try {
    const res = await apiFetch<{ data: AiRagResponse }>(`/api/v1/tickets/${ticket.value.id}/ai-suggest`, {
      method: 'POST',
      body: { provider: 'auto', top_k: 4 },
    })
    aiSuggestion.value = res.data
  } catch (err: any) {
    aiError.value = err?.data?.message || 'Não foi possível gerar a sugestão com IA.'
  } finally {
    aiLoading.value = false
  }
}

function applyAiSuggestionToComment(): void {
  if (!aiSuggestion.value) return
  commentBody.value = aiSuggestion.value.answer
}

function formatDate(iso: string | null): string {
  if (!iso) return '—'
  return new Date(iso).toLocaleString('pt-BR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

function formatCost(cost: number): string {
  if (cost <= 0) return '$0.00'
  return `$${cost.toFixed(6)}`
}

function getInitials(name?: string): string {
  const cleanedRaw = name?.trim()
  if (!cleanedRaw) return 'U'
  const withoutParens = cleanedRaw.replace(/\([^)]*\)/g, ' ')
  const cleaned = withoutParens.replace(/[^\p{L}\p{N}\s]/gu, ' ').trim()
  const parts = cleaned.split(/\s+/).filter(Boolean)
  if (parts.length >= 2) {
    return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase()
  }
  if (parts.length === 1) {
    return parts[0].slice(0, 2).toUpperCase()
  }
  const fallback = cleanedRaw.replace(/[^\p{L}\p{N}]/gu, '')
  return fallback ? fallback.slice(0, 2).toUpperCase() : 'U'
}

onMounted(loadTicket)
</script>

<template>
  <div class="space-y-5">
    <!-- Breadcrumb -->
    <div class="flex items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
      <NuxtLink
        to="/tickets"
        class="inline-flex items-center gap-1.5 font-medium text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-zinc-100 transition-colors"
      >
        <svg
          class="w-3.5 h-3.5"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="1.75"
          stroke-linecap="round"
          stroke-linejoin="round"
        >
          <path d="m12 19-7-7 7-7" />
          <path d="M19 12H5" />
        </svg>
        <span>Chamados</span>
      </NuxtLink>
      <span v-if="ticket" class="text-zinc-300 dark:text-zinc-700">/</span>
      <span v-if="ticket" class="font-mono tabular-nums text-zinc-600 dark:text-zinc-300">{{ ticket.code }}</span>
    </div>

    <div
      v-if="loading"
      class="bg-white dark:bg-zinc-900 rounded-lg border border-zinc-200/80 dark:border-zinc-800 p-12 text-center text-sm text-zinc-500 dark:text-zinc-400"
    >
      Carregando detalhes do chamado...
    </div>

    <div
      v-else-if="error && !ticket"
      class="px-4 py-3 rounded-lg bg-rose-50/80 dark:bg-rose-950/50 border border-rose-200/80 dark:border-rose-800/60 text-rose-800 dark:text-rose-300 text-sm"
    >
      {{ error }}
    </div>

    <div v-else-if="ticket" class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
      <!-- Conteúdo principal + Comentários -->
      <div class="lg:col-span-2 space-y-5">
        <div
          v-if="error"
          class="px-4 py-3 rounded-lg bg-rose-50/80 dark:bg-rose-950/50 border border-rose-200/80 dark:border-rose-800/60 text-rose-800 dark:text-rose-300 text-xs"
        >
          {{ error }}
        </div>

        <div class="bg-white dark:bg-zinc-900 rounded-lg border border-zinc-200/80 dark:border-zinc-800 p-6">
          <div class="flex items-center gap-2 flex-wrap mb-3">
            <span class="font-mono tabular-nums text-xs font-medium text-zinc-600 dark:text-zinc-300 bg-zinc-100 dark:bg-zinc-800 border border-zinc-200/70 dark:border-zinc-700 px-2 py-0.5 rounded-md">
              {{ ticket.code }}
            </span>
            <TicketStatusBadge :status="ticket.status" />
            <TicketPriorityBadge :priority="ticket.priority" />
          </div>

          <h1 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">
            {{ ticket.title }}
          </h1>

          <div class="mt-4 pt-4 border-t border-zinc-200/70 dark:border-zinc-800 text-sm text-zinc-700 dark:text-zinc-300 whitespace-pre-line leading-relaxed">
            {{ ticket.description }}
          </div>
        </div>

        <!-- Thread de comentários -->
        <div class="bg-white dark:bg-zinc-900 rounded-lg border border-zinc-200/80 dark:border-zinc-800 overflow-hidden">
          <div class="px-5 py-3.5 border-b border-zinc-200/80 dark:border-zinc-800 flex items-center justify-between">
            <h2 class="text-sm font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">
              Atividade e comentários
            </h2>
            <span class="text-xs text-zinc-500 dark:text-zinc-400 tabular-nums">
              {{ ticket.comments?.length ?? 0 }}
            </span>
          </div>

          <div class="p-5">
            <div v-if="!ticket.comments || ticket.comments.length === 0" class="py-4 text-center text-xs text-zinc-400 dark:text-zinc-500">
              Ainda não há comentários neste chamado.
            </div>

            <div v-else class="space-y-3">
              <div
                v-for="comment in ticket.comments"
                :key="comment.id"
                class="rounded-lg p-4 border text-sm"
                :class="
                  comment.is_internal
                    ? 'bg-amber-50/50 dark:bg-amber-950/25 border-amber-200/80 dark:border-amber-900/60'
                    : 'bg-white dark:bg-zinc-950/50 border-zinc-200/80 dark:border-zinc-800'
                "
              >
                <div class="flex items-center justify-between gap-2 mb-2">
                  <div class="flex items-center gap-2 min-w-0">
                    <span
                      class="w-6 h-6 rounded-md flex items-center justify-center text-[11px] font-medium shrink-0 border"
                      :class="
                        comment.is_internal
                          ? 'bg-amber-100/70 dark:bg-amber-950/60 border-amber-200/80 dark:border-amber-800/60 text-amber-900 dark:text-amber-300'
                          : 'bg-zinc-100 dark:bg-zinc-800 border-zinc-200/80 dark:border-zinc-700 text-zinc-700 dark:text-zinc-300'
                      "
                    >
                      {{ getInitials(comment.author?.name) }}
                    </span>
                    <span class="text-xs font-medium text-zinc-900 dark:text-zinc-100 truncate">
                      {{ comment.author?.name || 'Usuário' }}
                    </span>
                    <span
                      v-if="comment.is_internal"
                      class="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded-md bg-amber-100/80 dark:bg-amber-950/60 text-amber-900 dark:text-amber-300 border border-amber-200/80 dark:border-amber-800/60 font-medium shrink-0"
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
                        <rect width="18" height="11" x="3" y="11" rx="2" ry="2" />
                        <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                      </svg>
                      <span>Nota interna</span>
                    </span>
                  </div>
                  <span class="text-[11px] text-zinc-400 dark:text-zinc-500 tabular-nums shrink-0">
                    {{ formatDate(comment.created_at) }}
                  </span>
                </div>
                <p class="text-sm text-zinc-700 dark:text-zinc-300 whitespace-pre-line leading-relaxed pl-8">
                  {{ comment.body }}
                </p>
              </div>
            </div>
          </div>

          <form
            class="p-5 bg-zinc-50/50 dark:bg-zinc-950/60 border-t border-zinc-200/80 dark:border-zinc-800 space-y-3"
            @submit.prevent="addComment"
          >
            <textarea
              v-model="commentBody"
              rows="3"
              required
              minlength="2"
              :placeholder="
                commentInternal
                  ? 'Escreva uma nota interna visível apenas para agentes e administradores...'
                  : 'Escreva uma atualização ou resposta pública...'
              "
              class="w-full rounded-md border px-3 py-2 text-sm text-zinc-900 dark:text-zinc-100 placeholder:text-zinc-400 dark:placeholder:text-zinc-500 focus:ring-2 outline-none transition resize-y"
              :class="
                commentInternal
                  ? 'border-amber-300 dark:border-amber-800/80 bg-amber-50/40 dark:bg-amber-950/20 focus:border-amber-400 focus:ring-amber-500/10'
                  : 'border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 focus:border-zinc-400 dark:focus:border-zinc-600 focus:ring-zinc-900/5 dark:focus:ring-zinc-100/10'
              "
            />

            <div class="flex flex-wrap items-center justify-between gap-3">
              <label
                v-if="auth.isStaff.value"
                class="inline-flex items-center gap-2 text-xs text-zinc-600 dark:text-zinc-400 cursor-pointer select-none"
              >
                <input
                  v-model="commentInternal"
                  type="checkbox"
                  class="rounded border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 focus:ring-zinc-900/20"
                >
                <span>Nota interna (apenas agentes/admins)</span>
              </label>
              <span v-else />

              <button
                type="submit"
                :disabled="sendingComment"
                class="h-9 px-4 rounded-md bg-zinc-900 hover:bg-zinc-800 dark:bg-zinc-100 dark:hover:bg-zinc-200 text-white dark:text-zinc-900 text-xs font-medium disabled:opacity-50 transition-colors"
              >
                {{
                  sendingComment
                    ? 'Publicando...'
                    : commentInternal
                      ? 'Salvar nota interna'
                      : 'Adicionar comentário'
                }}
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Painel lateral de status, metadados e sugestão KB -->
      <div class="space-y-5">
        <div class="bg-white dark:bg-zinc-900 rounded-lg border border-zinc-200/80 dark:border-zinc-800 p-5 space-y-4">
          <h2 class="text-xs font-semibold text-zinc-900 dark:text-zinc-100 uppercase tracking-wider">
            Propriedades
          </h2>

          <div
            v-if="updateSuccess"
            class="px-3 py-2 rounded-md bg-emerald-50/80 dark:bg-emerald-950/50 border border-emerald-200/80 dark:border-emerald-800/60 text-emerald-800 dark:text-emerald-300 text-xs"
          >
            {{ updateSuccess }}
          </div>

          <div class="space-y-3">
            <div>
              <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1.5">Status</label>
              <select
                v-model="selectedStatus"
                class="w-full h-9 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 px-2.5 text-sm text-zinc-900 dark:text-zinc-100 focus:border-zinc-400 dark:focus:border-zinc-600 outline-none"
              >
                <option value="open">Aberto</option>
                <option value="in_progress">Em andamento</option>
                <option value="waiting_customer">Aguardando cliente</option>
                <option value="resolved">Resolvido</option>
                <option value="closed">Fechado</option>
              </select>
            </div>

            <div>
              <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1.5">Prioridade</label>
              <select
                v-model="selectedPriority"
                class="w-full h-9 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 px-2.5 text-sm text-zinc-900 dark:text-zinc-100 focus:border-zinc-400 dark:focus:border-zinc-600 outline-none"
              >
                <option value="low">Baixa</option>
                <option value="medium">Média</option>
                <option value="high">Alta</option>
                <option value="urgent">Urgente</option>
              </select>
            </div>
          </div>

          <button
            type="button"
            :disabled="updating"
            class="w-full h-9 px-4 rounded-md bg-zinc-900 hover:bg-zinc-800 dark:bg-zinc-100 dark:hover:bg-zinc-200 text-white dark:text-zinc-900 text-xs font-medium disabled:opacity-50 transition-colors"
            @click="updateTicket"
          >
            {{ updating ? 'Salvando...' : 'Salvar alterações' }}
          </button>
        </div>

        <div class="bg-white dark:bg-zinc-900 rounded-lg border border-zinc-200/80 dark:border-zinc-800 p-5">
          <h2 class="text-xs font-semibold text-zinc-900 dark:text-zinc-100 uppercase tracking-wider mb-3">
            Detalhes
          </h2>
          <dl class="divide-y divide-zinc-100 dark:divide-zinc-800/80 text-xs">
            <div class="py-2 flex items-center justify-between gap-2">
              <dt class="text-zinc-500 dark:text-zinc-400">Categoria</dt>
              <dd class="font-medium text-zinc-800 dark:text-zinc-200">
                {{ categoryLabels[ticket.category] || ticket.category }}
              </dd>
            </div>
            <div class="py-2 flex items-center justify-between gap-2">
              <dt class="text-zinc-500 dark:text-zinc-400">Solicitante</dt>
              <dd class="font-medium text-zinc-800 dark:text-zinc-200 truncate">
                {{ ticket.requester?.name || '—' }}
              </dd>
            </div>
            <div class="py-2 flex items-center justify-between gap-2">
              <dt class="text-zinc-500 dark:text-zinc-400">Responsável</dt>
              <dd class="font-medium text-zinc-800 dark:text-zinc-200 truncate">
                {{ ticket.assignee?.name || 'Não atribuído' }}
              </dd>
            </div>
            <div class="py-2 flex items-center justify-between gap-2">
              <dt class="text-zinc-500 dark:text-zinc-400">Aberto em</dt>
              <dd class="text-zinc-700 dark:text-zinc-300 tabular-nums">{{ formatDate(ticket.created_at) }}</dd>
            </div>
            <div class="pt-2 flex items-center justify-between gap-2">
              <dt class="text-zinc-500 dark:text-zinc-400">Resolvido em</dt>
              <dd class="text-zinc-700 dark:text-zinc-300 tabular-nums">{{ formatDate(ticket.resolved_at) }}</dd>
            </div>
          </dl>
        </div>

        <!-- Sugestão via Base de Conhecimento (RAG) -->
        <div class="bg-white dark:bg-zinc-900 rounded-lg border border-zinc-200/80 dark:border-zinc-800 overflow-hidden">
          <div class="p-5 space-y-3">
            <div class="flex items-center justify-between gap-2">
              <h2 class="text-xs font-semibold text-zinc-900 dark:text-zinc-100 uppercase tracking-wider">
                Sugestão via KB
              </h2>
              <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-zinc-100 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400 border border-zinc-200/70 dark:border-zinc-700">
                RAG
              </span>
            </div>

            <p class="text-xs text-zinc-500 dark:text-zinc-400 leading-relaxed">
              Gere um rascunho de resposta fundamentado nos artigos da Base de Conhecimento.
            </p>

            <button
              type="button"
              :disabled="aiLoading"
              class="w-full h-9 px-3 rounded-md bg-zinc-900 hover:bg-zinc-800 dark:bg-zinc-100 dark:hover:bg-zinc-200 text-white dark:text-zinc-900 text-xs font-medium disabled:opacity-50 transition-colors"
              @click="generateAiSuggestion"
            >
              {{ aiLoading ? 'Consultando KB...' : 'Gerar rascunho de resposta' }}
            </button>

            <div
              v-if="aiError"
              class="px-3 py-2 rounded-md bg-rose-50/80 dark:bg-rose-950/50 border border-rose-200/80 dark:border-rose-800/60 text-rose-800 dark:text-rose-300 text-xs"
            >
              {{ aiError }}
            </div>

            <div v-if="aiSuggestion" class="space-y-3 pt-1">
              <div class="rounded-md border border-zinc-200/80 dark:border-zinc-800 bg-zinc-50/70 dark:bg-zinc-950 p-3 text-xs text-zinc-700 dark:text-zinc-300 whitespace-pre-line leading-relaxed max-h-60 overflow-y-auto">
                {{ aiSuggestion.answer }}
              </div>

              <button
                type="button"
                class="w-full h-8 px-3 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 hover:bg-zinc-50 dark:hover:bg-zinc-800 text-zinc-800 dark:text-zinc-200 text-xs font-medium transition-colors"
                @click="applyAiSuggestionToComment"
              >
                Usar no comentário
              </button>

              <!-- Fontes citadas como chips discretos -->
              <div v-if="aiSuggestion.sources.length > 0" class="space-y-1.5 pt-1">
                <div class="text-[11px] font-medium text-zinc-500 dark:text-zinc-400 tabular-nums">
                  Fontes ({{ aiSuggestion.sources.length }})
                </div>
                <div class="flex flex-wrap gap-1.5">
                  <span
                    v-for="(source, idx) in aiSuggestion.sources"
                    :key="`${source.article_id}-${source.chunk_index}`"
                    class="inline-flex items-center gap-1 max-w-full px-2 py-1 rounded-md border border-zinc-200/80 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-950 text-[11px] text-zinc-700 dark:text-zinc-300"
                    :title="`${source.article_title} (${source.article_category})`"
                  >
                    <span class="font-mono text-[10px] text-zinc-400 dark:text-zinc-500 shrink-0">[{{ idx + 1 }}]</span>
                    <span class="truncate font-medium">{{ source.article_title }}</span>
                    <span class="font-mono tabular-nums text-[10px] text-zinc-400 dark:text-zinc-500 shrink-0">
                      {{ Math.round(source.score * 100) }}%
                    </span>
                  </span>
                </div>
              </div>
            </div>
          </div>

          <!-- FinOps compacto e recolhível no rodapé -->
          <div
            v-if="aiSuggestion"
            class="border-t border-zinc-200/70 dark:border-zinc-800 bg-zinc-50/60 dark:bg-zinc-950/60 px-4 py-2"
          >
            <button
              type="button"
              class="w-full flex items-center justify-between gap-2 text-[11px] text-zinc-500 dark:text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 transition-colors tabular-nums"
              @click="aiFinopsExpanded = !aiFinopsExpanded"
            >
              <span class="truncate font-mono">
                {{ aiSuggestion.finops.total_tokens }} tok &middot; {{ aiSuggestion.finops.latency_ms }} ms &middot; {{ formatCost(aiSuggestion.finops.estimated_cost_usd) }}
              </span>
              <svg
                class="w-3.5 h-3.5 text-zinc-400 dark:text-zinc-500 shrink-0 transition-transform"
                :class="aiFinopsExpanded ? 'rotate-180' : ''"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.75"
                stroke-linecap="round"
                stroke-linejoin="round"
              >
                <path d="m6 9 6 6 6-6" />
              </svg>
            </button>

            <div
              v-if="aiFinopsExpanded"
              class="mt-2 pt-2 border-t border-zinc-200/70 dark:border-zinc-800 space-y-1 text-[11px] text-zinc-500 dark:text-zinc-400 tabular-nums"
            >
              <div class="flex justify-between gap-2">
                <span>Modelo</span>
                <span class="font-mono text-zinc-700 dark:text-zinc-200 truncate">
                  {{ aiSuggestion.finops.provider }}/{{ aiSuggestion.finops.model }}
                </span>
              </div>
              <div class="flex justify-between gap-2">
                <span>Tokens (in / out)</span>
                <span class="font-mono text-zinc-700 dark:text-zinc-200">
                  {{ aiSuggestion.finops.prompt_tokens }} / {{ aiSuggestion.finops.completion_tokens }}
                </span>
              </div>
              <div v-if="aiSuggestion.finops.cache_hit" class="flex justify-between gap-2">
                <span>Cache</span>
                <span class="font-medium text-emerald-700 dark:text-emerald-400">Hit</span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
