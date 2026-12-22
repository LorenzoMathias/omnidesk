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
  <div class="min-h-screen bg-gradient-to-br from-slate-950 via-slate-900 to-indigo-950 flex items-center justify-center p-6">
    <div class="w-full max-w-md bg-slate-900/90 border border-slate-800 rounded-2xl p-8 shadow-2xl text-slate-100">
      <div class="flex items-center gap-3 mb-6">
        <div class="w-11 h-11 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center font-extrabold text-lg text-white shadow-lg">
          OD
        </div>
        <div>
          <h1 class="text-xl font-bold tracking-tight">OmniDesk Portal</h1>
          <p class="text-xs text-slate-400">Help Desk Corporativo &amp; Base de Conhecimento</p>
        </div>
      </div>

      <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-blue-500/10 border border-blue-500/30 text-blue-300 text-xs font-medium mb-6">
        <span>OAuth 2.1 + PKCE (S256) • OpenID Connect</span>
      </div>

      <div
        v-if="reason === 'session_revoked'"
        class="mb-5 p-3.5 rounded-xl bg-amber-500/15 border border-amber-500/40 text-amber-200 text-sm"
      >
        Sua sessão foi encerrada (expiração ou revogação remota em outro dispositivo). Autentique-se novamente para continuar.
      </div>

      <div
        v-else-if="reason === 'logged_out'"
        class="mb-5 p-3.5 rounded-xl bg-emerald-500/15 border border-emerald-500/40 text-emerald-200 text-sm"
      >
        Logout SSO concluído com segurança.
      </div>

      <div
        v-if="error"
        class="mb-5 p-3.5 rounded-xl bg-rose-500/15 border border-rose-500/40 text-rose-200 text-sm"
      >
        {{ error }}
      </div>

      <p class="text-sm text-slate-300 leading-relaxed mb-6">
        Ao clicar abaixo, seu navegador gerará um par criptográfico <code class="text-blue-300">PKCE S256</code>,
        consultará o endpoint <code class="text-blue-300">/.well-known/openid-configuration</code> e iniciará
        o login seguro no provedor de identidade OmniDesk.
      </p>

      <button
        type="button"
        :disabled="loading"
        class="w-full py-3 px-4 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-500 hover:to-indigo-500 text-white font-semibold text-sm shadow-lg shadow-blue-900/40 transition disabled:opacity-60"
        @click="handleLogin"
      >
        {{ loading ? 'Redirecionando ao OmniDesk Identity...' : 'Entrar com OmniDesk SSO' }}
      </button>

      <div class="mt-6 pt-5 border-t border-slate-800 text-xs text-slate-400 space-y-1.5">
        <div class="font-semibold text-slate-300">Contas de demonstração (senha: <code class="text-slate-200">OmniDesk@2026</code>)</div>
        <div>Admin: <code class="text-slate-200">admin@omnidesk.local</code></div>
        <div>Agente: <code class="text-slate-200">agent@omnidesk.local</code></div>
        <div>Usuário: <code class="text-slate-200">user@omnidesk.local</code></div>
      </div>
    </div>
  </div>
</template>
