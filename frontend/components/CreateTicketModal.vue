<script setup lang="ts">
import type { Ticket, TicketCategory, TicketPriority } from '~/types/api'

const emit = defineEmits<{
  close: []
  created: [ticket: Ticket]
}>()

const { apiFetch } = useApi()

const title = ref('')
const description = ref('')
const priority = ref<TicketPriority>('medium')
const category = ref<TicketCategory>('other')
const submitting = ref(false)
const errorMessage = ref<string | null>(null)

async function submit(): Promise<void> {
  errorMessage.value = null
  submitting.value = true

  try {
    const res = await apiFetch<{ data: Ticket }>('/api/v1/tickets', {
      method: 'POST',
      body: {
        title: title.value,
        description: description.value,
        priority: priority.value,
        category: category.value,
      },
    })
    emit('created', res.data)
    emit('close')
  } catch (err: any) {
    errorMessage.value =
      err?.data?.message || 'Não foi possível criar o chamado. Verifique os campos informados.'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div
    class="fixed inset-0 z-50 flex items-center justify-center bg-zinc-950/25 dark:bg-black/60 backdrop-blur-[1px] p-4"
    @click.self="emit('close')"
  >
    <div class="w-full max-w-lg rounded-lg bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 shadow-sm overflow-hidden">
      <div class="px-5 py-4 border-b border-zinc-200/80 dark:border-zinc-800 flex items-center justify-between gap-3">
        <div>
          <h2 class="text-sm font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Novo chamado</h2>
          <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">Registre um incidente ou solicitação para a equipe.</p>
        </div>
        <button
          type="button"
          class="w-7 h-7 rounded-md inline-flex items-center justify-center text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition-colors"
          aria-label="Fechar modal"
          @click="emit('close')"
        >
          <svg
            class="w-4 h-4"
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
        </button>
      </div>

      <form class="p-5 space-y-4" @submit.prevent="submit">
        <div
          v-if="errorMessage"
          class="px-3 py-2.5 rounded-md bg-rose-50/80 dark:bg-rose-950/50 border border-rose-200/80 dark:border-rose-800/60 text-rose-800 dark:text-rose-300 text-xs"
        >
          {{ errorMessage }}
        </div>

        <div>
          <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300 mb-1.5">Título</label>
          <input
            v-model="title"
            type="text"
            required
            minlength="5"
            maxlength="200"
            placeholder="Ex.: Erro de permissão no banco de staging"
            class="w-full h-9 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 px-3 text-sm text-zinc-900 dark:text-zinc-100 placeholder:text-zinc-400 dark:placeholder:text-zinc-500 focus:border-zinc-400 dark:focus:border-zinc-600 focus:ring-2 focus:ring-zinc-900/5 dark:focus:ring-zinc-100/10 outline-none transition"
          >
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300 mb-1.5">Prioridade</label>
            <select
              v-model="priority"
              class="w-full h-9 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 px-3 text-sm text-zinc-900 dark:text-zinc-100 focus:border-zinc-400 dark:focus:border-zinc-600 focus:ring-2 focus:ring-zinc-900/5 dark:focus:ring-zinc-100/10 outline-none transition"
            >
              <option value="low">Baixa</option>
              <option value="medium">Média</option>
              <option value="high">Alta</option>
              <option value="urgent">Urgente</option>
            </select>
          </div>

          <div>
            <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300 mb-1.5">Categoria</label>
            <select
              v-model="category"
              class="w-full h-9 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 px-3 text-sm text-zinc-900 dark:text-zinc-100 focus:border-zinc-400 dark:focus:border-zinc-600 focus:ring-2 focus:ring-zinc-900/5 dark:focus:ring-zinc-100/10 outline-none transition"
            >
              <option value="infrastructure">Infraestrutura</option>
              <option value="access">Acesso / SSO</option>
              <option value="software">Software</option>
              <option value="billing">Faturamento</option>
              <option value="other">Outros</option>
            </select>
          </div>
        </div>

        <div>
          <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300 mb-1.5">Descrição detalhada</label>
          <textarea
            v-model="description"
            rows="4"
            required
            minlength="10"
            placeholder="Descreva o problema, impacto e passos para reproduzir..."
            class="w-full rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 px-3 py-2 text-sm text-zinc-900 dark:text-zinc-100 placeholder:text-zinc-400 dark:placeholder:text-zinc-500 focus:border-zinc-400 dark:focus:border-zinc-600 focus:ring-2 focus:ring-zinc-900/5 dark:focus:ring-zinc-100/10 outline-none transition resize-y"
          />
        </div>

        <div class="pt-2 border-t border-zinc-200/70 dark:border-zinc-800 flex items-center justify-end gap-2">
          <button
            type="button"
            class="h-9 px-3.5 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 text-zinc-700 dark:text-zinc-300 text-sm font-medium hover:bg-zinc-50 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-zinc-100 transition-colors"
            @click="emit('close')"
          >
            Cancelar
          </button>
          <button
            type="submit"
            :disabled="submitting"
            class="h-9 px-4 rounded-md bg-zinc-900 hover:bg-zinc-800 dark:bg-zinc-100 dark:hover:bg-zinc-200 text-white dark:text-zinc-900 text-sm font-medium disabled:opacity-50 transition-colors"
          >
            {{ submitting ? 'Enviando...' : 'Criar chamado' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
