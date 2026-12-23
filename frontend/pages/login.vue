<script setup lang="ts">
definePageMeta({
  layout: false,
})

const auth = useAuth()
const route = useRoute()
const loading = ref(false)
const error = ref<string | null>(null)

const reason = computed(() => String(route.query.reason ?? ''))

async function handleLogin(): Promise<void> {
  loading.value = true
  error.value = null
  try {
    await auth.startSsoLogin()
  } catch (err: any) {
    error.value = err?.message || 'Falha ao iniciar o fluxo SSO.'
    loading.value = false
  }
}
</script>

<template>
  <div class="min-h-screen bg-[#FAFAFA] dark:bg-[#09090B] text-zinc-900 dark:text-zinc-100 flex flex-col items-center justify-center p-6">
    <div class="w-full max-w-sm space-y-6">
      <!-- Brand -->
      <div class="flex flex-col items-center text-center">
        <div class="w-9 h-9 rounded-md bg-zinc-900 dark:bg-zinc-100 text-white dark:text-zinc-900 flex items-center justify-center text-xs font-semibold tracking-tight mb-3">
          OD
        </div>
        <h1 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">
          Entrar no OmniDesk
        </h1>
        <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-1">
          Help Desk Corporativo &amp; Base de Conhecimento
        </p>
      </div>

      <!-- Card principal -->
      <div class="bg-white dark:bg-zinc-900 border border-zinc-200/80 dark:border-zinc-800 rounded-lg p-6 space-y-4">
        <div
          v-if="reason === 'session_revoked'"
          class="px-3 py-2.5 rounded-md bg-amber-50/80 dark:bg-amber-950/50 border border-amber-200/80 dark:border-amber-800/60 text-amber-900 dark:text-amber-300 text-xs leading-relaxed"
        >
          Sua sessão foi encerrada por expiração ou revogação remota. Autentique-se novamente para continuar.
        </div>

        <div
          v-else-if="reason === 'logged_out'"
          class="px-3 py-2.5 rounded-md bg-emerald-50/80 dark:bg-emerald-950/50 border border-emerald-200/80 dark:border-emerald-800/60 text-emerald-800 dark:text-emerald-300 text-xs"
        >
          Logout SSO concluído com segurança.
        </div>

        <div
          v-if="error"
          class="px-3 py-2.5 rounded-md bg-rose-50/80 dark:bg-rose-950/50 border border-rose-200/80 dark:border-rose-800/60 text-rose-800 dark:text-rose-300 text-xs"
        >
          {{ error }}
        </div>

        <p class="text-xs text-zinc-500 dark:text-zinc-400 leading-relaxed">
          A autenticação utiliza
          <code class="font-mono text-[11px] bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 px-1 py-0.5 rounded">OAuth 2.1 + PKCE S256</code>
          com descoberta via
          <code class="font-mono text-[11px] bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 px-1 py-0.5 rounded">/.well-known/openid-configuration</code>.
        </p>

        <button
          type="button"
          :disabled="loading"
          class="w-full h-10 px-4 rounded-md bg-zinc-900 hover:bg-zinc-800 dark:bg-zinc-100 dark:hover:bg-zinc-200 text-white dark:text-zinc-900 text-sm font-medium transition-colors disabled:opacity-50"
          @click="handleLogin"
        >
          {{ loading ? 'Redirecionando ao OmniDesk...' : 'Continuar com OmniDesk SSO' }}
        </button>
      </div>

      <!-- Credenciais de demonstração -->
      <div class="border border-zinc-200/80 dark:border-zinc-800 rounded-lg bg-white/60 dark:bg-zinc-900/60 px-4 py-3.5 text-xs text-zinc-500 dark:text-zinc-400 space-y-1.5">
        <div class="flex items-center justify-between gap-2">
          <span class="font-medium text-zinc-700 dark:text-zinc-300">Contas de demonstração</span>
          <span class="font-mono text-[11px] text-zinc-600 dark:text-zinc-300">OmniDesk@2026</span>
        </div>
        <div class="pt-1 border-t border-zinc-200/70 dark:border-zinc-800 space-y-1 font-mono text-[11px]">
          <div class="flex justify-between gap-2">
            <span class="font-sans text-zinc-400 dark:text-zinc-500">Admin</span>
            <span class="text-zinc-700 dark:text-zinc-300">admin@omnidesk.local</span>
          </div>
          <div class="flex justify-between gap-2">
            <span class="font-sans text-zinc-400 dark:text-zinc-500">Agente</span>
            <span class="text-zinc-700 dark:text-zinc-300">agent@omnidesk.local</span>
          </div>
          <div class="flex justify-between gap-2">
            <span class="font-sans text-zinc-400 dark:text-zinc-500">Usuário</span>
            <span class="text-zinc-700 dark:text-zinc-300">user@omnidesk.local</span>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
