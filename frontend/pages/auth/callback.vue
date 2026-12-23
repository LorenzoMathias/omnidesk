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
  <div class="min-h-screen bg-[#FAFAFA] dark:bg-[#09090B] text-zinc-900 dark:text-zinc-100 flex items-center justify-center p-6">
    <div class="w-full max-w-sm bg-white dark:bg-zinc-900 border border-zinc-200/80 dark:border-zinc-800 rounded-lg p-6 text-center">
      <template v-if="!error">
        <div class="w-7 h-7 mx-auto mb-4 rounded-full border-2 border-zinc-900 dark:border-zinc-100 border-t-transparent dark:border-t-transparent animate-spin" />
        <h1 class="text-sm font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">
          Validando autenticação SSO...
        </h1>
        <p class="mt-1.5 text-xs text-zinc-500 dark:text-zinc-400 leading-relaxed">
          Verificando state CSRF e trocando o código PKCE pelos tokens de acesso.
        </p>
      </template>

      <template v-else>
        <div class="w-8 h-8 mx-auto mb-3 rounded-md bg-rose-50 dark:bg-rose-950/50 border border-rose-200/80 dark:border-rose-800/60 text-rose-700 dark:text-rose-400 flex items-center justify-center">
          <svg
            class="w-4 h-4"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <circle cx="12" cy="12" r="10" />
            <line x1="12" y1="8" x2="12" y2="12" />
            <line x1="12" y1="16" x2="12.01" y2="16" />
          </svg>
        </div>
        <h1 class="text-sm font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">
          Erro na autenticação SSO
        </h1>
        <p class="mt-1.5 text-xs text-zinc-600 dark:text-zinc-400 leading-relaxed">{{ error }}</p>
        <NuxtLink
          to="/login"
          class="inline-flex items-center justify-center mt-5 h-9 px-4 rounded-md bg-zinc-900 hover:bg-zinc-800 dark:bg-zinc-100 dark:hover:bg-zinc-200 text-white dark:text-zinc-900 text-xs font-medium transition-colors"
        >
          Voltar ao login
        </NuxtLink>
      </template>
    </div>
  </div>
</template>
