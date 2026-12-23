<script setup lang="ts">
const { isDark, initTheme, toggleTheme } = useTheme()

onMounted(() => {
  initTheme()
})
</script>

<template>
  <button
    type="button"
    class="fixed top-4 right-5 z-40 h-9 w-9 rounded-md border border-zinc-200/90 bg-white/95 text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50 hover:border-zinc-300 dark:border-zinc-800 dark:bg-zinc-900/95 dark:text-zinc-400 dark:hover:text-zinc-100 dark:hover:bg-zinc-800 dark:hover:border-zinc-700 backdrop-blur-sm shadow-sm inline-flex items-center justify-center transition-colors"
    :aria-label="isDark ? 'Alternar para modo claro' : 'Alternar para modo escuro'"
    :title="isDark ? 'Modo claro' : 'Modo escuro'"
    @click="toggleTheme"
  >
    <!-- Sun icon (shown in dark mode) -->
    <svg
      v-if="isDark"
      class="w-4 h-4"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      stroke-width="1.75"
      stroke-linecap="round"
      stroke-linejoin="round"
    >
      <circle cx="12" cy="12" r="4" />
      <path d="M12 2v2" />
      <path d="M12 20v2" />
      <path d="m4.93 4.93 1.41 1.41" />
      <path d="m17.66 17.66 1.41 1.41" />
      <path d="M2 12h2" />
      <path d="M20 12h2" />
      <path d="m6.34 17.66-1.41 1.41" />
      <path d="m19.07 4.93-1.41 1.41" />
    </svg>

    <!-- Moon icon (shown in light mode) -->
    <svg
      v-else
      class="w-4 h-4"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      stroke-width="1.75"
      stroke-linecap="round"
      stroke-linejoin="round"
    >
      <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z" />
    </svg>
  </button>
</template>
