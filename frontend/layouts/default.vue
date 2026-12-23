<script setup lang="ts">
const auth = useAuth()
const config = useRuntimeConfig()
const route = useRoute()

const docsUrl = computed(() => `${config.public.apiBase.replace(/\/$/, '')}/docs/api`)
const aiDrawerOpen = ref(false)
const isMac = ref(false)

const navItems = [
  { label: 'Chamados', to: '/tickets', icon: 'ticket' as const },
  { label: 'Base de Conhecimento', to: '/kb', icon: 'book' as const },
  { label: 'Sessões Ativas', to: '/sessions', icon: 'shield' as const },
]

function isActive(path: string): boolean {
  return route.path === path || route.path.startsWith(`${path}/`)
}

const roleLabel = computed(() => {
  switch (auth.user.value?.role) {
    case 'admin':
      return 'Administrador'
    case 'agent':
      return 'Agente'
    default:
      return 'Usuário'
  }
})

const userInitials = computed(() => {
  const name = auth.user.value?.name?.trim()
  if (!name) return 'U'
  const withoutParens = name.replace(/\([^)]*\)/g, ' ')
  const cleaned = withoutParens.replace(/[^\p{L}\p{N}\s]/gu, ' ').trim()
  const parts = cleaned.split(/\s+/).filter(Boolean)
  if (parts.length >= 2) {
    return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase()
  }
  if (parts.length === 1) {
    return parts[0].slice(0, 2).toUpperCase()
  }
  const fallback = name.replace(/[^\p{L}\p{N}]/gu, '')
  return fallback ? fallback.slice(0, 2).toUpperCase() : 'U'
})

function handleGlobalKeydown(event: KeyboardEvent): void {
  if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
    event.preventDefault()
    aiDrawerOpen.value = !aiDrawerOpen.value
    return
  }
  if (event.key === 'Escape' && aiDrawerOpen.value) {
    aiDrawerOpen.value = false
  }
}

onMounted(() => {
  isMac.value = /Mac|iPhone|iPad|iPod/i.test(navigator.platform || navigator.userAgent)
  window.addEventListener('keydown', handleGlobalKeydown)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleGlobalKeydown)
})
</script>

<template>
  <div class="min-h-screen flex bg-[#FAFAFA] text-zinc-900 dark:bg-[#09090B] dark:text-zinc-100">
    <!-- Sidebar -->
    <aside class="w-60 bg-white dark:bg-[#0E0E11] border-r border-zinc-200/80 dark:border-zinc-800/80 flex flex-col shrink-0">
      <div class="h-14 px-4 border-b border-zinc-200/80 dark:border-zinc-800/80 flex items-center gap-2.5">
        <div class="w-7 h-7 rounded-md bg-zinc-900 dark:bg-zinc-100 text-white dark:text-zinc-900 flex items-center justify-center text-xs font-semibold tracking-tight shrink-0">
          OD
        </div>
        <div class="min-w-0">
          <div class="font-semibold text-sm tracking-tight text-zinc-900 dark:text-zinc-100 leading-tight truncate">
            OmniDesk
          </div>
          <div class="text-[11px] text-zinc-500 dark:text-zinc-400 leading-tight truncate">
            Help Desk &amp; SSO
          </div>
        </div>
      </div>

      <nav class="flex-1 px-3 py-3 space-y-0.5 overflow-y-auto">
        <div class="px-2.5 pb-1.5 text-[11px] font-medium text-zinc-400 dark:text-zinc-500">
          Workspace
        </div>

        <NuxtLink
          v-for="item in navItems"
          :key="item.to"
          :to="item.to"
          class="flex items-center gap-2.5 px-2.5 py-2 rounded-md text-sm transition-colors"
          :class="
            isActive(item.to)
              ? 'bg-zinc-100 dark:bg-zinc-800/80 text-zinc-900 dark:text-zinc-100 font-medium'
              : 'text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100/60 dark:hover:bg-zinc-900 hover:text-zinc-900 dark:hover:text-zinc-100'
          "
        >
          <!-- Ticket icon -->
          <svg
            v-if="item.icon === 'ticket'"
            class="w-4 h-4 shrink-0"
            :class="isActive(item.to) ? 'text-zinc-900 dark:text-zinc-100' : 'text-zinc-400 dark:text-zinc-500'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z" />
            <path d="M13 5v2" />
            <path d="M13 17v2" />
            <path d="M13 11v2" />
          </svg>

          <!-- Book icon -->
          <svg
            v-else-if="item.icon === 'book'"
            class="w-4 h-4 shrink-0"
            :class="isActive(item.to) ? 'text-zinc-900 dark:text-zinc-100' : 'text-zinc-400 dark:text-zinc-500'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20" />
          </svg>

          <!-- Shield icon -->
          <svg
            v-else
            class="w-4 h-4 shrink-0"
            :class="isActive(item.to) ? 'text-zinc-900 dark:text-zinc-100' : 'text-zinc-400 dark:text-zinc-500'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
          </svg>

          <span class="truncate">{{ item.label }}</span>
        </NuxtLink>

        <div class="pt-4 mt-4 border-t border-zinc-200/70 dark:border-zinc-800/80 space-y-0.5">
          <div class="px-2.5 pb-1.5 text-[11px] font-medium text-zinc-400 dark:text-zinc-500">
            Referência
          </div>

          <a
            :href="docsUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="flex items-center justify-between gap-2 px-2.5 py-2 rounded-md text-sm text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100/70 dark:hover:bg-zinc-900 hover:text-zinc-900 dark:hover:text-zinc-100 transition-colors"
          >
            <span class="flex items-center gap-2.5 min-w-0">
              <svg
                class="w-4 h-4 text-zinc-400 dark:text-zinc-500 shrink-0"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.75"
                stroke-linecap="round"
                stroke-linejoin="round"
              >
                <polyline points="16 18 22 12 16 6" />
                <polyline points="8 6 2 12 8 18" />
              </svg>
              <span class="truncate">OpenAPI Docs</span>
            </span>
            <svg
              class="w-3.5 h-3.5 text-zinc-400 dark:text-zinc-500 shrink-0"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="1.75"
              stroke-linecap="round"
              stroke-linejoin="round"
            >
              <path d="M7 17 17 7" />
              <path d="M7 7h10v10" />
            </svg>
          </a>
        </div>
      </nav>

      <div v-if="auth.user.value" class="p-3 border-t border-zinc-200/80 dark:border-zinc-800/80 space-y-2.5">
        <div class="flex items-center gap-2.5 px-1">
          <div class="w-7 h-7 rounded-md bg-zinc-100 dark:bg-zinc-900 border border-zinc-200/80 dark:border-zinc-800 text-zinc-700 dark:text-zinc-300 flex items-center justify-center text-xs font-medium shrink-0">
            {{ userInitials }}
          </div>
          <div class="min-w-0 flex-1">
            <div class="text-xs font-medium text-zinc-900 dark:text-zinc-100 truncate">{{ auth.user.value.name }}</div>
            <div class="text-[11px] text-zinc-500 dark:text-zinc-400 truncate">{{ auth.user.value.email }}</div>
          </div>
        </div>

        <div class="flex items-center justify-between gap-2 px-1">
          <span class="inline-flex items-center text-[11px] px-2 py-0.5 rounded-md bg-zinc-100 dark:bg-zinc-900 text-zinc-600 dark:text-zinc-400 border border-zinc-200/70 dark:border-zinc-800 font-medium">
            {{ roleLabel }}
          </span>
          <button
            type="button"
            class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-xs text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-zinc-100 hover:bg-zinc-100 dark:hover:bg-zinc-900 transition-colors"
            @click="auth.logout()"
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
              <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
              <polyline points="16 17 21 12 16 7" />
              <line x1="21" y1="12" x2="9" y2="12" />
            </svg>
            <span>Sair</span>
          </button>
        </div>
      </div>
    </aside>

    <!-- Main content -->
    <main class="flex-1 min-w-0 flex flex-col">
      <div class="flex-1 max-w-5xl w-full mx-auto px-6 sm:px-16 xl:px-12 pt-16 sm:pt-12 pb-20">
        <slot />
      </div>
    </main>

    <!-- Botão flutuante circular para Assistente KB -->
    <button
      type="button"
      data-ai-chat-trigger
      class="fixed bottom-5 right-5 z-40 h-12 w-12 rounded-full border border-zinc-200/90 dark:border-zinc-800 bg-white/95 dark:bg-zinc-900/95 text-zinc-700 dark:text-zinc-200 hover:text-zinc-900 dark:hover:text-zinc-100 hover:bg-zinc-50 dark:hover:bg-zinc-800 hover:border-zinc-300 dark:hover:border-zinc-700 backdrop-blur-sm shadow-sm inline-flex items-center justify-center transition-colors"
      :aria-label="aiDrawerOpen ? 'Fechar Assistente de Dúvidas' : 'Abrir Assistente de Dúvidas'"
      :title="
        aiDrawerOpen
          ? 'Fechar assistente (Esc)'
          : `Assistente de Dúvidas (${isMac ? '⌘K' : 'Ctrl+K'})`
      "
      @click="aiDrawerOpen = !aiDrawerOpen"
    >
      <!-- Close icon when chat is open -->
      <svg
        v-if="aiDrawerOpen"
        class="w-5 h-5"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.75"
        stroke-linecap="round"
        stroke-linejoin="round"
      >
        <path d="M18 6 6 18" />
        <path d="m6 6 12 12" />
      </svg>

      <!-- Help chat bubble icon when chat is closed -->
      <svg
        v-else
        class="w-5 h-5"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.75"
        stroke-linecap="round"
        stroke-linejoin="round"
      >
        <path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z" />
        <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3" />
        <path d="M12 17h.01" />
      </svg>
    </button>

    <AiAssistantDrawer :open="aiDrawerOpen" @close="aiDrawerOpen = false" />
  </div>
</template>
