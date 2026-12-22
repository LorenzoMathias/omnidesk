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
  <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
    <div class="w-full max-w-lg rounded-2xl bg-white shadow-xl border border-slate-200 overflow-hidden">
      <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
        <h2 class="text-lg font-semibold text-slate-900">Abrir Novo Chamado</h2>
        <button
          type="button"
          class="text-slate-400 hover:text-slate-600 text-xl leading-none"
          @click="emit('close')"
        >
          &times;
        </button>
      </div>

      <form class="p-6 space-y-4" @submit.prevent="submit">
        <div v-if="errorMessage" class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-sm">
          {{ errorMessage }}
        </div>

        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Título</label>
          <input
            v-model="title"
            type="text"
            required
            minlength="5"
            maxlength="200"
            placeholder="Ex.: Erro de permissão no banco de staging"
            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none"
          >
        </div>

        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Prioridade</label>
            <select
              v-model="priority"
              class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white focus:border-blue-500 outline-none"
            >
              <option value="low">Baixa</option>
              <option value="medium">Média</option>
              <option value="high">Alta</option>
              <option value="urgent">Urgente</option>
            </select>
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Categoria</label>
            <select
              v-model="category"
              class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white focus:border-blue-500 outline-none"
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
          <label class="block text-sm font-medium text-slate-700 mb-1">Descrição detalhada</label>
          <textarea
            v-model="description"
            rows="4"
            required
            minlength="10"
            placeholder="Descreva o problema, impacto e passos para reproduzir..."
            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-200 outline-none"
          />
        </div>

        <div class="pt-2 flex items-center justify-end gap-3">
          <button
            type="button"
            class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 text-sm font-medium hover:bg-slate-50"
            @click="emit('close')"
          >
            Cancelar
          </button>
          <button
            type="submit"
            :disabled="submitting"
            class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold disabled:opacity-60"
          >
            {{ submitting ? 'Enviando...' : 'Criar Chamado' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
