<script setup lang="ts">
import type { UserSession } from '~/types/api'
import { decodeJwtPayload } from '~/utils/pkce'

const auth = useAuth()
const { apiFetch } = useApi()

const sessions = ref<UserSession[]>([])
const loading = ref(true)
const error = ref<string | null>(null)
const feedback = ref<string | null>(null)

const revokingOthers = ref(false)
const revokingId = ref<string | null>(null)
const rotatingToken = ref(false)

const otherSessionsCount = computed(() => sessions.value.filter((s) => !s.is_current).length)

const currentTokenJti = computed(() => {
  if (!auth.accessToken.value) return '—'
  const claims = decodeJwtPayload<{ jti?: string }>(auth.accessToken.value)
  return claims?.jti ? `${claims.jti.slice(0, 14)}...` : '—'
})

const tokenExpiresLabel = computed(() => {
  if (!auth.expiresAt.value) return '—'
  return new Date(auth.expiresAt.value).toLocaleTimeString('pt-BR')
})

async function fetchSessions(): Promise<void> {
  loading.value = true
  error.value = null
  try {
    const res = await apiFetch<{ data: UserSession[] }>('/api/v1/sessions')
    sessions.value = res.data
  } catch (err: any) {
    error.value = err?.data?.message || 'Erro ao carregar sessões ativas.'
  } finally {
    loading.value = false
  }
}

async function revokeSession(session: UserSession): Promise<void> {
  revokingId.value = session.id
  feedback.value = null
  error.value = null
  try {
    await apiFetch(`/api/v1/sessions/${session.id}`, {
      method: 'DELETE',
    })
    feedback.value = `Sessão "${session.device_name}" encerrada imediatamente.`
    await fetchSessions()
  } catch (err: any) {
    error.value = err?.data?.message || 'Erro ao encerrar a sessão selecionada.'
  } finally {
    revokingId.value = null
  }
}

async function revokeOtherDevices(): Promise<void> {
  revokingOthers.value = true
  feedback.value = null
  error.value = null
  try {
    const res = await apiFetch<{ message: string; revoked_count: number }>(
      '/api/v1/sessions/revoke-others',
      { method: 'POST' },
    )
    feedback.value = res.message
    await fetchSessions()
  } catch (err: any) {
    error.value = err?.data?.message || 'Erro ao desconectar outros dispositivos.'
  } finally {
    revokingOthers.value = false
  }
}

async function testRefreshRotation(): Promise<void> {
  rotatingToken.value = true
  feedback.value = null
  error.value = null
  try {
    const oldJti = currentTokenJti.value
    await auth.refreshTokens()
    feedback.value = `Refresh Token rotacionado com sucesso. Novo JWT emitido (jti anterior ${oldJti} invalidado).`
    await fetchSessions()
  } catch (err: any) {
    error.value = err?.data?.error_description || 'Falha ao rotacionar o token.'
  } finally {
    rotatingToken.value = false
  }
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

onMounted(fetchSessions)
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">
          Sessões ativas e segurança SSO
        </h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400 mt-0.5">
          Gerencie dispositivos autenticados via OAuth 2.1 + PKCE e revogue acessos.
        </p>
      </div>

      <button
        type="button"
        :disabled="revokingOthers || otherSessionsCount === 0"
        class="h-9 px-3.5 rounded-md border border-rose-200 dark:border-rose-900/70 bg-white dark:bg-zinc-900 hover:bg-rose-50 dark:hover:bg-rose-950/50 text-rose-700 dark:text-rose-400 text-xs font-medium transition-colors disabled:opacity-40 disabled:cursor-not-allowed tabular-nums"
        @click="revokeOtherDevices"
      >
        {{
          revokingOthers
            ? 'Revogando outros dispositivos...'
            : `Desconectar outros dispositivos (${otherSessionsCount})`
        }}
      </button>
    </div>

    <!-- Telemetria JWT & Rotação de Refresh Token -->
    <div class="bg-white dark:bg-zinc-900 rounded-lg border border-zinc-200/80 dark:border-zinc-800 p-5 flex flex-wrap items-center justify-between gap-4">
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-5 flex-1">
        <div>
          <div class="text-[11px] font-medium text-zinc-400 dark:text-zinc-500">JWT Access Token (jti)</div>
          <div class="font-mono text-sm font-medium text-zinc-900 dark:text-zinc-100 mt-0.5 tabular-nums">
            {{ currentTokenJti }}
          </div>
        </div>
        <div>
          <div class="text-[11px] font-medium text-zinc-400 dark:text-zinc-500">Expira às</div>
          <div class="text-sm font-medium text-zinc-900 dark:text-zinc-100 mt-0.5 tabular-nums">
            {{ tokenExpiresLabel }}
          </div>
        </div>
        <div>
          <div class="text-[11px] font-medium text-zinc-400 dark:text-zinc-500">Última rotação</div>
          <div class="text-sm font-medium text-zinc-900 dark:text-zinc-100 mt-0.5 tabular-nums">
            {{ formatDate(auth.lastRotatedAt.value) }}
          </div>
        </div>
      </div>

      <button
        type="button"
        :disabled="rotatingToken"
        class="h-9 px-3.5 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 hover:bg-zinc-50 dark:hover:bg-zinc-800 text-zinc-800 dark:text-zinc-200 text-xs font-medium transition-colors disabled:opacity-50"
        @click="testRefreshRotation"
      >
        {{ rotatingToken ? 'Rotacionando...' : 'Rotacionar Refresh Token' }}
      </button>
    </div>

    <div
      v-if="feedback"
      class="px-4 py-3 rounded-lg bg-emerald-50/80 dark:bg-emerald-950/50 border border-emerald-200/80 dark:border-emerald-800/60 text-emerald-800 dark:text-emerald-300 text-xs"
    >
      {{ feedback }}
    </div>

    <div
      v-if="error"
      class="px-4 py-3 rounded-lg bg-rose-50/80 dark:bg-rose-950/50 border border-rose-200/80 dark:border-rose-800/60 text-rose-800 dark:text-rose-300 text-xs"
    >
      {{ error }}
    </div>

    <!-- Lista de sessões -->
    <div class="bg-white dark:bg-zinc-900 rounded-lg border border-zinc-200/80 dark:border-zinc-800 overflow-hidden">
      <div class="px-5 py-3 bg-zinc-50/70 dark:bg-zinc-950/60 border-b border-zinc-200/80 dark:border-zinc-800 flex items-center justify-between">
        <span class="text-[11px] font-medium text-zinc-500 dark:text-zinc-400 uppercase tracking-wider">
          Dispositivos conectados
        </span>
        <span class="text-xs text-zinc-500 dark:text-zinc-400 tabular-nums">
          {{ sessions.length }}
        </span>
      </div>

      <div v-if="loading" class="p-12 text-center text-sm text-zinc-500 dark:text-zinc-400">
        Carregando sessões ativas...
      </div>

      <div v-else-if="sessions.length === 0" class="p-12 text-center text-sm text-zinc-500 dark:text-zinc-400">
        Nenhuma sessão ativa encontrada.
      </div>

      <div v-else class="divide-y divide-zinc-200/70 dark:divide-zinc-800/80">
        <div
          v-for="session in sessions"
          :key="session.id"
          class="px-5 py-4 flex flex-wrap items-center justify-between gap-4"
        >
          <div class="min-w-0 flex-1">
            <div class="flex items-center gap-2 flex-wrap">
              <span class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ session.device_name }}</span>
              <span
                v-if="session.is_current"
                class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[11px] font-medium bg-emerald-50/80 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-800/60"
              >
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 dark:bg-emerald-400" />
                <span>Dispositivo atual</span>
              </span>
            </div>

            <div class="mt-1.5 text-xs text-zinc-500 dark:text-zinc-400 flex flex-wrap gap-x-4 gap-y-1 tabular-nums">
              <span>
                IP: <span class="font-mono text-zinc-700 dark:text-zinc-300">{{ session.ip_address || '—' }}</span>
              </span>
              <span>
                Última atividade: <span class="text-zinc-700 dark:text-zinc-300">{{ formatDate(session.last_active_at) }}</span>
              </span>
              <span>Iniciada em: {{ formatDate(session.created_at) }}</span>
            </div>

            <div v-if="session.user_agent" class="mt-1 text-[11px] text-zinc-400 dark:text-zinc-500 truncate max-w-2xl">
              {{ session.user_agent }}
            </div>
          </div>

          <div class="shrink-0">
            <span v-if="session.is_current" class="text-xs text-zinc-400 dark:text-zinc-500">
              Sessão atual
            </span>
            <button
              v-else
              type="button"
              :disabled="revokingId === session.id"
              class="h-8 px-3 rounded-md border border-rose-200 dark:border-rose-900/70 bg-white dark:bg-zinc-950 text-rose-700 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/50 text-xs font-medium transition-colors disabled:opacity-50"
              @click="revokeSession(session)"
            >
              {{ revokingId === session.id ? 'Encerrando...' : 'Encerrar sessão' }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
