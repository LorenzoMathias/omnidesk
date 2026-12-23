<script setup lang="ts">
import type { AiRagResponse, AiSource } from '~/types/api'

interface ChatMessage {
  id: number
  role: 'user' | 'assistant'
  text: string
  response?: AiRagResponse
  error?: boolean
}

const props = defineProps<{
  open: boolean
}>()

const emit = defineEmits<{
  close: []
}>()

const { apiFetch } = useApi()

const question = ref('')
const loading = ref(false)
const messages = ref<ChatMessage[]>([])
const activeSourceByMessage = ref<Record<number, string | null>>({})
const expandedFinopsByMessage = ref<Record<number, boolean>>({})

const chatPanel = ref<HTMLElement | null>(null)
const questionInput = ref<HTMLTextAreaElement | null>(null)
const messagesContainer = ref<HTMLDivElement | null>(null)

let nextMessageId = 1

const quickPrompts = [
  'Como resolver erro na VPN após trocar senha?',
  'Como funciona a autenticação SSO OAuth 2.1 + PKCE?',
]

function scrollToBottom(): void {
  nextTick(() => {
    const el = messagesContainer.value
    if (el) {
      el.scrollTop = el.scrollHeight
    }
  })
}

function handleDocumentPointerDown(event: PointerEvent): void {
  const target = event.target as HTMLElement | null
  if (!target) return
  if (chatPanel.value?.contains(target)) return
  if (target.closest('[data-ai-chat-trigger]')) return
  emit('close')
}

function handleDocumentKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape') {
    emit('close')
  }
}

function attachDismissListeners(): void {
  document.addEventListener('pointerdown', handleDocumentPointerDown)
  document.addEventListener('keydown', handleDocumentKeydown)
}

function detachDismissListeners(): void {
  document.removeEventListener('pointerdown', handleDocumentPointerDown)
  document.removeEventListener('keydown', handleDocumentKeydown)
}

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      attachDismissListeners()
      nextTick(() => {
        questionInput.value?.focus()
        scrollToBottom()
      })
    } else {
      detachDismissListeners()
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  detachDismissListeners()
})

function sourceKey(source: AiSource): string {
  return `${source.article_id}-${source.chunk_index}`
}

function getActiveSource(message: ChatMessage): AiSource | null {
  const key = activeSourceByMessage.value[message.id]
  if (!key || !message.response) return null
  return message.response.sources.find((s) => sourceKey(s) === key) ?? null
}

function toggleSource(messageId: number, source: AiSource): void {
  const key = sourceKey(source)
  activeSourceByMessage.value[messageId] =
    activeSourceByMessage.value[messageId] === key ? null : key
  scrollToBottom()
}

function toggleFinops(messageId: number): void {
  expandedFinopsByMessage.value[messageId] = !expandedFinopsByMessage.value[messageId]
}

function clearConversation(): void {
  messages.value = []
  activeSourceByMessage.value = {}
  expandedFinopsByMessage.value = {}
  nextTick(() => {
    questionInput.value?.focus()
  })
}

function handleInputKeydown(event: KeyboardEvent): void {
  if (event.key === 'Enter' && !event.shiftKey) {
    event.preventDefault()
    askAssistant()
  }
}

async function askAssistant(customQuestion?: string): Promise<void> {
  const q = (customQuestion ?? question.value).trim()
  if (q.length < 3 || loading.value) return

  question.value = ''
  messages.value.push({
    id: nextMessageId++,
    role: 'user',
    text: q,
  })
  loading.value = true
  scrollToBottom()

  try {
    const res = await apiFetch<{ data: AiRagResponse }>('/api/v1/ai/ask', {
      method: 'POST',
      body: {
        question: q,
        provider: 'auto',
        top_k: 4,
      },
    })
    messages.value.push({
      id: nextMessageId++,
      role: 'assistant',
      text: res.data.answer,
      response: res.data,
    })
  } catch (err: any) {
    messages.value.push({
      id: nextMessageId++,
      role: 'assistant',
      text: err?.data?.message || 'Não foi possível consultar o assistente de IA.',
      error: true,
    })
  } finally {
    loading.value = false
    scrollToBottom()
    nextTick(() => {
      questionInput.value?.focus()
    })
  }
}

function formatCost(cost: number): string {
  if (cost <= 0) return '$0.00'
  return `$${cost.toFixed(6)}`
}
</script>

<template>
  <Teleport to="body">
    <section
      v-if="open"
      ref="chatPanel"
      role="dialog"
      aria-label="Assistente KB"
      class="fixed bottom-20 right-5 z-40 w-[380px] max-w-[calc(100vw-2.5rem)] h-[520px] max-h-[75vh] rounded-xl border border-zinc-200/90 dark:border-zinc-800 bg-white dark:bg-zinc-950 shadow-lg flex flex-col overflow-hidden"
    >
      <!-- Cabeçalho compacto -->
      <header class="px-3.5 py-2.5 border-b border-zinc-200/80 dark:border-zinc-800 flex items-center justify-between gap-2 shrink-0 bg-white dark:bg-zinc-950">
        <div class="flex items-center gap-2 min-w-0">
          <h2 class="text-xs font-semibold tracking-tight text-zinc-900 dark:text-zinc-100 truncate">
            Assistente KB
          </h2>
        </div>

        <div class="flex items-center gap-0.5 shrink-0">
          <button
            v-if="messages.length > 0"
            type="button"
            class="w-7 h-7 rounded-md inline-flex items-center justify-center text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition-colors"
            title="Limpar conversa"
            aria-label="Limpar conversa"
            @click="clearConversation"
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
              <path d="M3 6h18" />
              <path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6" />
              <path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2" />
            </svg>
          </button>

          <button
            type="button"
            class="w-7 h-7 rounded-md inline-flex items-center justify-center text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition-colors"
            title="Fechar (Esc)"
            aria-label="Fechar assistente"
            @click="emit('close')"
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
              <path d="M18 6 6 18" />
              <path d="m6 6 12 12" />
            </svg>
          </button>
        </div>
      </header>

      <!-- Área de mensagens rolável -->
      <div
        ref="messagesContainer"
        class="flex-1 overflow-y-auto px-3.5 py-3.5 space-y-3 bg-[#FAFAFA]/60 dark:bg-[#09090B]/60"
      >
        <!-- Estado inicial centralizado com exemplos rápidos -->
        <div v-if="messages.length === 0 && !loading" class="min-h-full flex flex-col items-center justify-center text-center px-3 space-y-6">
          <div class="space-y-1.5 max-w-[260px]">
            <p class="text-sm font-medium tracking-tight text-zinc-900 dark:text-zinc-100">
              Tire dúvidas sobre a Base de Conhecimento
            </p>
            <p class="text-xs text-zinc-500 dark:text-zinc-400 leading-relaxed">
              Respostas fundamentadas nos guias e procedimentos internos.
            </p>
          </div>

          <div class="w-full max-w-[320px] space-y-2">
            <div class="text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">
              Exemplos rápidos
            </div>
            <div class="space-y-2">
              <button
                v-for="sample in quickPrompts"
                :key="sample"
                type="button"
                class="w-full text-center text-xs px-3 py-2.5 rounded-lg border border-zinc-200/80 dark:border-zinc-800 bg-white dark:bg-zinc-900 hover:bg-zinc-50 dark:hover:bg-zinc-800 hover:border-zinc-300 dark:hover:border-zinc-700 text-zinc-700 dark:text-zinc-300 transition-colors"
                @click="askAssistant(sample)"
              >
                {{ sample }}
              </button>
            </div>
          </div>
        </div>

        <!-- Histórico da conversa -->
        <template v-else>
          <div
            v-for="msg in messages"
            :key="msg.id"
            class="flex"
            :class="msg.role === 'user' ? 'justify-end' : 'justify-start'"
          >
            <!-- Balão do usuário -->
            <div
              v-if="msg.role === 'user'"
              class="max-w-[85%] rounded-lg rounded-br-sm bg-zinc-900 dark:bg-zinc-100 text-white dark:text-zinc-900 px-3 py-2 text-xs whitespace-pre-line leading-relaxed"
            >
              {{ msg.text }}
            </div>

            <!-- Balão de erro do assistente -->
            <div
              v-else-if="msg.error"
              class="max-w-[92%] rounded-lg rounded-bl-sm bg-rose-50/80 dark:bg-rose-950/50 border border-rose-200/80 dark:border-rose-800/60 text-rose-800 dark:text-rose-300 px-3 py-2 text-xs leading-relaxed"
            >
              {{ msg.text }}
            </div>

            <!-- Balão do assistente -->
            <div
              v-else
              class="max-w-[92%] rounded-lg rounded-bl-sm border border-zinc-200/80 dark:border-zinc-800 bg-white dark:bg-zinc-900 overflow-hidden"
            >
              <div class="px-3 py-2.5 space-y-2.5">
                <div class="flex items-start justify-between gap-2">
                  <p class="text-xs text-zinc-800 dark:text-zinc-200 whitespace-pre-line leading-relaxed">
                    {{ msg.text }}
                  </p>
                </div>

                <p
                  v-if="msg.response?.finops.fallback_used && msg.response.finops.fallback_reason"
                  class="text-[11px] text-amber-800 dark:text-amber-300 bg-amber-50/70 dark:bg-amber-950/40 border border-amber-200/80 dark:border-amber-800/60 rounded-md px-2 py-1.5 leading-snug"
                >
                  {{ msg.response.finops.fallback_reason }}
                </p>

                <!-- Fontes citadas como chips discretos -->
                <div
                  v-if="msg.response && msg.response.sources.length > 0"
                  class="pt-2 border-t border-zinc-100 dark:border-zinc-800 space-y-1.5"
                >
                  <div class="flex flex-wrap gap-1">
                    <button
                      v-for="(source, idx) in msg.response.sources"
                      :key="sourceKey(source)"
                      type="button"
                      class="inline-flex items-center gap-1 max-w-full px-1.5 py-0.5 rounded border text-[10px] transition-colors text-left"
                      :class="
                        activeSourceByMessage[msg.id] === sourceKey(source)
                          ? 'bg-zinc-900 dark:bg-zinc-100 text-white dark:text-zinc-900 border-zinc-900 dark:border-zinc-100'
                          : 'bg-zinc-50 dark:bg-zinc-950 text-zinc-600 dark:text-zinc-300 border-zinc-200/80 dark:border-zinc-800 hover:bg-zinc-100 dark:hover:bg-zinc-800'
                      "
                      @click="toggleSource(msg.id, source)"
                    >
                      <span
                        class="font-mono shrink-0"
                        :class="activeSourceByMessage[msg.id] === sourceKey(source) ? 'text-zinc-300 dark:text-zinc-600' : 'text-zinc-400 dark:text-zinc-500'"
                      >
                        [{{ idx + 1 }}]
                      </span>
                      <span class="truncate font-medium">{{ source.article_title }}</span>
                      <span
                        class="font-mono tabular-nums shrink-0"
                        :class="activeSourceByMessage[msg.id] === sourceKey(source) ? 'text-zinc-300 dark:text-zinc-600' : 'text-zinc-400 dark:text-zinc-500'"
                      >
                        {{ Math.round(source.score * 100) }}%
                      </span>
                    </button>
                  </div>

                  <div
                    v-if="getActiveSource(msg)"
                    class="rounded-md border border-zinc-200/80 dark:border-zinc-800 bg-zinc-50/80 dark:bg-zinc-950 p-2 text-[11px] space-y-1"
                  >
                    <div class="flex items-center justify-between gap-2 text-[10px] text-zinc-500 dark:text-zinc-400">
                      <span class="font-medium text-zinc-700 dark:text-zinc-200 truncate">
                        {{ getActiveSource(msg)?.article_title }}
                      </span>
                      <span class="tabular-nums shrink-0">
                        trecho #{{ (getActiveSource(msg)?.chunk_index ?? 0) + 1 }}
                      </span>
                    </div>
                    <p class="text-zinc-600 dark:text-zinc-300 whitespace-pre-line leading-relaxed line-clamp-4">
                      {{ getActiveSource(msg)?.excerpt }}
                    </p>
                  </div>
                </div>
              </div>

              <!-- FinOps compacto e recolhível no rodapé da resposta -->
              <div
                v-if="msg.response"
                class="border-t border-zinc-200/70 dark:border-zinc-800 bg-zinc-50/70 dark:bg-zinc-950/60 px-3 py-1.5"
              >
                <button
                  type="button"
                  class="w-full flex items-center justify-between gap-1.5 text-[10px] text-zinc-500 dark:text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 transition-colors tabular-nums"
                  @click="toggleFinops(msg.id)"
                >
                  <span class="truncate font-mono">
                    {{ msg.response.finops.provider }}/{{ msg.response.finops.model }} &middot; {{ msg.response.finops.total_tokens }} tok &middot; {{ msg.response.finops.latency_ms }} ms &middot; {{ formatCost(msg.response.finops.estimated_cost_usd) }}
                  </span>
                  <svg
                    class="w-3 h-3 text-zinc-400 dark:text-zinc-500 shrink-0 transition-transform"
                    :class="expandedFinopsByMessage[msg.id] ? 'rotate-180' : ''"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.75"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  >
                    <path d="m6 9 6 6 6-6" />
                  </svg>
                </button>

                <div
                  v-if="expandedFinopsByMessage[msg.id]"
                  class="mt-1.5 pt-1.5 border-t border-zinc-200/70 dark:border-zinc-800 grid grid-cols-2 gap-x-3 gap-y-0.5 text-[10px] text-zinc-500 dark:text-zinc-400 tabular-nums"
                >
                  <div>
                    In/Out:
                    <span class="font-mono text-zinc-700 dark:text-zinc-200">
                      {{ msg.response.finops.prompt_tokens }}/{{ msg.response.finops.completion_tokens }}
                    </span>
                  </div>
                  <div>
                    Busca:
                    <span class="font-mono text-zinc-700 dark:text-zinc-200">{{ msg.response.retrieval.mode }}</span>
                  </div>
                  <div v-if="msg.response.finops.cache_hit" class="col-span-2 text-emerald-700 dark:text-emerald-400 font-medium">
                    Prompt cache hit
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Indicador discreto de carregamento -->
          <div v-if="loading" class="flex justify-start">
            <div class="rounded-lg rounded-bl-sm border border-zinc-200/80 dark:border-zinc-800 bg-white dark:bg-zinc-900 px-3 py-2 text-xs text-zinc-500 dark:text-zinc-400 inline-flex items-center gap-2">
              <span class="w-3 h-3 rounded-full border-2 border-zinc-400 dark:border-zinc-500 border-t-transparent animate-spin" />
              <span>Consultando Base de Conhecimento...</span>
            </div>
          </div>
        </template>
      </div>

      <!-- Rodapé fixo com input e envio -->
      <form
        class="p-2.5 border-t border-zinc-200/80 dark:border-zinc-800 bg-white dark:bg-zinc-950 shrink-0"
        @submit.prevent="askAssistant()"
      >
        <div class="flex items-end gap-2">
          <textarea
            ref="questionInput"
            v-model="question"
            rows="1"
            minlength="3"
            placeholder="Digite sua dúvida..."
            class="flex-1 min-h-[36px] max-h-24 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 px-2.5 py-2 text-xs text-zinc-900 dark:text-zinc-100 placeholder:text-zinc-400 dark:placeholder:text-zinc-500 focus:border-zinc-400 dark:focus:border-zinc-600 focus:ring-2 focus:ring-zinc-900/5 dark:focus:ring-zinc-100/10 outline-none resize-none leading-snug transition"
            @keydown="handleInputKeydown"
          />

          <button
            type="submit"
            :disabled="loading || question.trim().length < 3"
            class="h-9 w-9 shrink-0 rounded-md bg-zinc-900 hover:bg-zinc-800 dark:bg-zinc-100 dark:hover:bg-zinc-200 text-white dark:text-zinc-900 inline-flex items-center justify-center disabled:opacity-40 transition-colors"
            aria-label="Enviar pergunta"
            title="Enviar (Enter)"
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
              <path d="m22 2-7 20-4-9-9-4Z" />
              <path d="M22 2 11 13" />
            </svg>
          </button>
        </div>
      </form>
    </section>
  </Teleport>
</template>
