<script setup lang="ts">
import type { Ticket, TicketComment, TicketPriority, TicketStatus } from '~/types/api'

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
    updateSuccess.value = 'Chamado atualizado com sucesso.'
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

function formatDate(iso: string | null): string {
  if (!iso) return '—'
  return new Date(iso).toLocaleString('pt-BR')
}

onMounted(loadTicket)
</script>

<template>
  <div>
    <div class="mb-5">
      <NuxtLink to="/tickets" class="text-sm font-medium text-blue-600 hover:text-blue-700">
        &larr; Voltar para Chamados
      </NuxtLink>
    </div>

    <div v-if="loading" class="bg-white rounded-xl border border-slate-200 p-10 text-center text-sm text-slate-500">
      Carregando detalhes do chamado...
    </div>

    <div v-else-if="error && !ticket" class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
      {{ error }}
    </div>

    <div v-else-if="ticket" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <!-- Conteúdo principal + Comentários -->
      <div class="lg:col-span-2 space-y-6">
        <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
          <div class="flex items-center gap-2.5 flex-wrap mb-3">
            <span class="font-mono text-xs font-semibold text-blue-600 bg-blue-50 px-2.5 py-1 rounded">
              {{ ticket.code }}
            </span>
            <TicketStatusBadge :status="ticket.status" />
            <TicketPriorityBadge :priority="ticket.priority" />
          </div>

          <h1 class="text-xl font-bold text-slate-900">{{ ticket.title }}</h1>
          <p class="mt-4 text-sm text-slate-700 whitespace-pre-line leading-relaxed">
            {{ ticket.description }}
          </p>
        </div>

        <!-- Thread de comentários -->
        <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
          <h2 class="text-base font-semibold text-slate-900 mb-4">
            Comentários ({{ ticket.comments?.length ?? 0 }})
          </h2>

          <div v-if="!ticket.comments || ticket.comments.length === 0" class="text-sm text-slate-400 mb-6">
            Ainda não há comentários neste chamado.
          </div>

          <div v-else class="space-y-3 mb-6">
            <div
              v-for="comment in ticket.comments"
              :key="comment.id"
              class="rounded-xl p-4 border text-sm"
              :class="
                comment.is_internal
                  ? 'bg-amber-50/70 border-amber-200'
                  : 'bg-slate-50 border-slate-200'
              "
            >
              <div class="flex items-center justify-between gap-2 mb-1.5">
                <div class="flex items-center gap-2">
                  <strong class="text-slate-900">{{ comment.author?.name || 'Usuário' }}</strong>
                  <span
                    v-if="comment.is_internal"
                    class="text-[11px] px-2 py-0.5 rounded-full bg-amber-200/70 text-amber-900 font-medium"
                  >
                    Nota interna
                  </span>
                </div>
                <span class="text-xs text-slate-400">{{ formatDate(comment.created_at) }}</span>
              </div>
              <p class="text-slate-700 whitespace-pre-line">{{ comment.body }}</p>
            </div>
          </div>

          <form class="space-y-3" @submit.prevent="addComment">
            <textarea
              v-model="commentBody"
              rows="3"
              required
              minlength="2"
              placeholder="Escreva uma atualização ou resposta..."
              class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none"
            />

            <div class="flex items-center justify-between gap-3">
              <label v-if="auth.isStaff.value" class="inline-flex items-center gap-2 text-xs text-slate-600">
                <input v-model="commentInternal" type="checkbox" class="rounded border-slate-300">
                Marcar como nota interna (visível apenas para agentes/admins)
              </label>
              <span v-else />

              <button
                type="submit"
                :disabled="sendingComment"
                class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold disabled:opacity-60"
              >
                {{ sendingComment ? 'Publicando...' : 'Adicionar Comentário' }}
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Painel lateral de status e metadados -->
      <div class="space-y-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
          <h2 class="text-sm font-semibold text-slate-900 uppercase tracking-wider">Gerenciar Chamado</h2>

          <div v-if="updateSuccess" class="p-2.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs">
            {{ updateSuccess }}
          </div>

          <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Status</label>
            <select
              v-model="selectedStatus"
              class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white"
            >
              <option value="open">Aberto</option>
              <option value="in_progress">Em andamento</option>
              <option value="waiting_customer">Aguardando cliente</option>
              <option value="resolved">Resolvido</option>
              <option value="closed">Fechado</option>
            </select>
          </div>

          <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Prioridade</label>
            <select
              v-model="selectedPriority"
              class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white"
            >
              <option value="low">Baixa</option>
              <option value="medium">Média</option>
              <option value="high">Alta</option>
              <option value="urgent">Urgente</option>
            </select>
          </div>

          <button
            type="button"
            :disabled="updating"
            class="w-full py-2 px-4 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold disabled:opacity-60"
            @click="updateTicket"
          >
            {{ updating ? 'Salvando...' : 'Salvar Alterações' }}
          </button>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm text-xs space-y-2.5 text-slate-600">
          <h2 class="text-sm font-semibold text-slate-900 uppercase tracking-wider mb-3">Detalhes</h2>
          <div class="flex justify-between">
            <span class="text-slate-400">Solicitante</span>
            <span class="font-medium text-slate-800">{{ ticket.requester?.name || '—' }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-400">Responsável</span>
            <span class="font-medium text-slate-800">{{ ticket.assignee?.name || 'Não atribuído' }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-400">Aberto em</span>
            <span>{{ formatDate(ticket.created_at) }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-400">Resolvido em</span>
            <span>{{ formatDate(ticket.resolved_at) }}</span>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
