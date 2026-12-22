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
    feedback.value = `Refresh Token rotacionado com sucesso! Novo JWT emitido (jti anterior ${oldJti} invalidado).`
    await fetchSessions()
  } catch (err: any) {
    error.value = err?.data?.error_description || 'Falha ao rotacionar o token.'
  } finally {
    rotatingToken.value = false
  }
}

function formatDate(iso: string | null): string {
  if (!iso) return '—'
  return new Date(iso).toLocaleString('pt-BR')
}

onMounted(fetchSessions)
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">Sessões Ativas &amp; Segurança SSO</h1>
        <p class="text-sm text-slate-500 mt-0.5">
          Gerencie dispositivos autenticados via OAuth 2.1 + PKCE e revogue acessos instantaneamente.
        </p>
      </div>

      <button
        type="button"
        :disabled="revokingOthers || otherSessionsCount === 0"
        class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-sm font-semibold shadow-sm transition disabled:opacity-50 disabled:cursor-not-allowed"
        @click="revokeOtherDevices"
      >
        {{
          revokingOthers
            ? 'Revogando outros dispositivos...'
            : `Desconectar outros dispositivos (${otherSessionsCount})`
        }}
      </button>
    </div>

    <!-- Card de telemetria JWT & Rotação de Refresh Token -->
    <div class="bg-white rounded-xl border border-slate-200 p-5 mb-6 shadow-sm flex flex-wrap items-center justify-between gap-4">
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 flex-1 text-sm">
        <div>
          <div class="text-xs text-slate-400">JWT Access Token (jti)</div>
          <div class="font-mono font-semibold text-slate-800 mt-0.5">{{ currentTokenJti }}</div>
        </div>
        <div>
          <div class="text-xs text-slate-400">Expira às</div>
          <div class="font-semibold text-slate-800 mt-0.5">{{ tokenExpiresLabel }}</div>
        </div>
        <div>
          <div class="text-xs text-slate-400">Última rotação</div>
          <div class="font-semibold text-slate-800 mt-0.5">{{ formatDate(auth.lastRotatedAt.value) }}</div>
        </div>
      </div>

      <button
        type="button"
        :disabled="rotatingToken"
        class="px-4 py-2 rounded-lg border border-blue-200 bg-blue-50 hover:bg-blue-100 text-blue-700 text-xs font-semibold transition disabled:opacity-60"
        @click="testRefreshRotation"
      >
        {{ rotatingToken ? 'Rotacionando...' : 'Rotacionar Refresh Token agora' }}
      </button>
    </div>

    <div v-if="feedback" class="mb-4 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">
      {{ feedback }}
    </div>

    <div v-if="error" class="mb-4 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
      {{ error }}
    </div>

    <!-- Lista de sessões -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
      <div v-if="loading" class="p-10 text-center text-sm text-slate-500">
        Carregando sessões ativas...
      </div>

      <div v-else-if="sessions.length === 0" class="p-10 text-center text-sm text-slate-500">
        Nenhuma sessão ativa encontrada.
      </div>

      <div v-else class="divide-y divide-slate-100">
        <div
          v-for="session in sessions"
          :key="session.id"
          class="px-6 py-4 flex flex-wrap items-center justify-between gap-4"
          :class="session.is_current ? 'bg-emerald-50/40' : ''"
        >
          <div class="min-w-0 flex-1">
            <div class="flex items-center gap-2.5 flex-wrap">
              <span class="font-semibold text-slate-900">{{ session.device_name }}</span>
              <span
                v-if="session.is_current"
                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800 border border-emerald-200"
              >
                Dispositivo atual
              </span>
            </div>

            <div class="mt-1.5 text-xs text-slate-500 flex flex-wrap gap-x-4 gap-y-1">
              <span>IP: <strong class="text-slate-700">{{ session.ip_address || '—' }}</strong></span>
              <span>Última atividade: <strong class="text-slate-700">{{ formatDate(session.last_active_at) }}</strong></span>
              <span>Iniciada em: {{ formatDate(session.created_at) }}</span>
            </div>

            <div v-if="session.user_agent" class="mt-1 text-[11px] text-slate-400 truncate max-w-2xl">
              {{ session.user_agent }}
            </div>
          </div>

          <div>
            <span v-if="session.is_current" class="text-xs font-medium text-emerald-700">
              Sessão protegida
            </span>
            <button
              v-else
              type="button"
              :disabled="revokingId === session.id"
              class="px-3.5 py-1.5 rounded-lg border border-rose-200 text-rose-700 hover:bg-rose-50 text-xs font-semibold transition disabled:opacity-50"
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
