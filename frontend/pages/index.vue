<script setup lang="ts">
const auth = useAuth()
auth.hydrateFromStorage()

if (auth.isAuthenticated.value) {
  await navigateTo('/tickets', { replace: true })
} else {
  await navigateTo('/login', { replace: true })
}
</script>

<template>
  <div class="p-8 text-center text-sm text-zinc-500 dark:text-zinc-400">Redirecionando...</div>
</template>
