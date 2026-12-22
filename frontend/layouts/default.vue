<script setup lang="ts">
const auth = useAuth()
const config = useRuntimeConfig()
const route = useRoute()

const docsUrl = computed(() => `${config.public.apiBase.replace(/\/$/, '')}/docs/api`)
const aiDrawerOpen = ref(false)

const navItems = [
  { label: 'Chamados', to: '/tickets', icon: 'ticket' },
  { label: 'Base de Conhecimento', to: '/kb', icon: 'book' },
  { label: 'Sessões Ativas', to: '/sessions', icon: 'shield' },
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
</script>

<template>
  <div class="min-h-screen flex bg-slate-50">
    <!-- Sidebar -->
    <aside class="w-64 bg-slate-900 text-slate-100 flex flex-col shrink-0">
      <div class="px-6 py-5 border-b border-slate-800 flex items-center gap-3">
        <div class="w-9 h-9 rounded-lg bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center font-bold text-white shadow">
          OD
        </div>
        <div>
          <div class="font-semibold text-base leading-tight">OmniDesk</div>
          <div class="text-xs text-slate-400">Help Desk &amp; SSO</div>
        </div>
      </div>

      <nav class="flex-1 p-4 space-y-1">
        <NuxtLink
          v-for="item in navItems"
          :key="item.to"
          :to="item.to"
          class="flex items-center gap-3 px-3.5 py-2.5 rounded-lg text-sm font-medium transition-colors"
          :class="
            isActive(item.to)
              ? 'bg-blue-600 text-white shadow-sm'
              : 'text-slate-300 hover:bg-slate-800 hover:text-white'
          "
        >
          <span>{{ item.label }}</span>
        </NuxtLink>

        <div class="pt-4 mt-4 border-t border-slate-800 space-y-1.5">
          <button
            type="button"
            class="w-full flex items-center justify-between px-3.5 py-2 rounded-lg text-xs font-medium text-blue-200 bg-slate-800/80 hover:bg-blue-600 hover:text-white transition-colors"
            @click="aiDrawerOpen = true"
          >
            <span>Assistente IA (KB)</span>
            <span class="text-[10px] px-1.5 py-0.5 rounded bg-blue-500/20 text-blue-200">RAG</span>
          </button>

          <a
            :href="docsUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="flex items-center justify-between px-3.5 py-2 rounded-lg text-xs font-medium text-slate-400 hover:bg-slate-800 hover:text-slate-200 transition-colors"
          >
            <span>OpenAPI 3.1 Docs</span>
            <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-800 text-slate-300">↗</span>
          </a>
        </div>
      </nav>

      <div v-if="auth.user.value" class="p-4 border-t border-slate-800">
        <div class="mb-3">
          <div class="text-sm font-medium text-white truncate">{{ auth.user.value.name }}</div>
          <div class="text-xs text-slate-400 truncate">{{ auth.user.value.email }}</div>
          <span class="inline-block mt-1.5 text-[11px] px-2 py-0.5 rounded-full bg-slate-800 text-blue-300 border border-slate-700">
            {{ roleLabel }}
          </span>
        </div>
        <button
          type="button"
          class="w-full py-2 px-3 rounded-lg bg-slate-800 hover:bg-rose-600/90 text-slate-200 hover:text-white text-xs font-semibold transition-colors"
          @click="auth.logout()"
        >
          Sair (SSO Logout)
        </button>
      </div>
    </aside>

    <!-- Main content -->
    <main class="flex-1 min-w-0 flex flex-col">
      <div class="flex-1 max-w-6xl w-full mx-auto px-6 py-8">
        <slot />
      </div>
    </main>

    <AiAssistantDrawer :open="aiDrawerOpen" @close="aiDrawerOpen = false" />
  </div>
</template>
