<script setup lang="ts">
definePageMeta({
  layout: false,
})

const route = useRoute()
const auth = useAuth()
const error = ref<string | null>(null)

onMounted(async () => {
  const oauthError = route.query.error as string | undefined
  if (oauthError) {
    error.value = (route.query.error_description as string) || `Autorização recusada: ${oauthError}`
    return
  }

  const code = route.query.code as string | undefined
  const state = route.query.state as string | undefined

  if (!code || !state) {
    error.value = 'Parâmetros code ou state ausentes no retorno do SSO.'
    return
  }

  try {
    await auth.handleOAuthCallback(code, state)
    await navigateTo('/tickets', { replace: true })
  } catch (err: any) {
    error.value =
      err?.data?.error_description ||
      err?.data?.message ||
      err?.message ||
      'Falha ao trocar o código PKCE pelos tokens JWT.'
  }
})
</script>

<template>
  <div class="min-h-screen bg-slate-950 flex items-center justify-center p-6 text-slate-100">
    <div class="w-full max-w-md bg-slate-900 border border-slate-800 rounded-2xl p-8 text-center">
      <template v-if="!error">
        <div class="w-10 h-10 mx-auto mb-4 rounded-full border-2 border-blue-500 border-t-transparent animate-spin" />
        <h1 class="text-lg font-semibold">Validando PKCE e emitindo JWT...</h1>
        <p class="mt-2 text-xs text-slate-400">
          Verificando state CSRF, trocando authorization code por Access Token + Refresh Token + ID Token OIDC.
        </p>
      </template>

      <template v-else>
        <h1 class="text-lg font-semibold text-rose-400">Erro na autenticação SSO</h1>
        <p class="mt-2 text-sm text-slate-300">{{ error }}</p>
        <NuxtLink
          to="/login"
          class="inline-block mt-6 px-5 py-2.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white text-sm font-semibold"
        >
          Voltar ao Login
        </NuxtLink>
      </template>
    </div>
  </div>
</template>
