<script setup lang="ts">
import type { AiProviderOption, AiProvidersPayload, AiRagResponse } from '~/types/api'

const props = defineProps<{
  open: boolean
}>()

const emit = defineEmits<{
  close: []
}>()

const { apiFetch } = useApi()

const question = ref('')
const provider = ref<AiProviderOption>('auto')
const loading = ref(false)
const error = ref<string | null>(null)
const result = ref<AiRagResponse | null>(null)
const providersInfo = ref<AiProvidersPayload | null>(null)

const quickPrompts = [
  'Como resolver erro na VPN após trocar senha?',
  'Como funciona a autenticação SSO OAuth 2.1 + PKCE?',
]

watch(
  () => props.open,
  async (isOpen) => {
    if (isOpen && !providersInfo.value) {
      try {
        const res = await apiFetch<{ data: AiProvidersPayload }>('/api/v1/ai/providers')
        providersInfo.value = res.data
      } catch {
        // Silencioso: a lista de provedores padrão continua funcionando
      }
    }
  },
)

async function askAssistant(customQuestion?: string): Promise<void> {
  const q = (customQuestion ?? question.value).trim()
  if (q.length < 3) return
  question.value = q
  loading.value = true
  error.value = null

  try {
    const res = await apiFetch<{ data: AiRagResponse }>('/api/v1/ai/ask', {
      method: 'POST',
      body: {
        question: q,
        provider: provider.value,
        top_k: 4,
      },
    })
    result.value = res.data
  } catch (err: any) {
    error.value = err?.data?.message || 'Não foi possível consultar o assistente de IA.'
  } finally {
    loading.value = false
  }
}

function formatCost(cost: number): string {
  if (cost <= 0) return '$0.00'
  return `$${cost.toFixed(6)}`
}
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-50 flex justify-end bg-slate-900/50 backdrop-blur-[1px]"
      @click.self="emit('close')"
    >
      <aside class="w-full max-w-lg bg-white h-full shadow-2xl border-l border-slate-200 flex flex-col">
        <!-- Header -->
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-3">
          <div>
            <div class="flex items-center gap-2">
              <span class="inline-flex items-center justify-center w-6 h-6 rounded-md bg-blue-600 text-white text-xs font-bold">
                IA
              </span>
              <h2 class="text-base font-semibold text-slate-900">Assistente OmniDesk (RAG)</h2>
            </div>
            <p class="text-xs text-slate-500 mt-0.5">
              Respostas fundamentadas na Base de Conhecimento com rastreamento FinOps.
            </p>
          </div>
          <button
            type="button"
            class="text-slate-400 hover:text-slate-600 text-2xl leading-none px-1"
            aria-label="Fechar assistente"
            @click="emit('close')"
          >
            &times;
          </button>
        </div>

        <!-- Body -->
        <div class="flex-1 overflow-y-auto p-5 space-y-4">
          <form class="space-y-3" @submit.prevent="askAssistant()">
            <div>
              <label class="block text-xs font-medium text-slate-600 mb-1">Sua dúvida sobre a Base de Conhecimento</label>
              <textarea
                v-model="question"
                rows="3"
                required
                minlength="3"
                placeholder="Ex.: Como resolver falha de conexão na VPN após troca de senha?"
                class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none"
              />
            </div>

            <div class="flex items-center justify-between gap-3">
              <div class="flex items-center gap-2">
                <label class="text-xs text-slate-500">Provedor:</label>
                <select
                  v-model="provider"
                  class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700"
                >
                  <option value="auto">Automático ({{ providersInfo?.default_provider || 'mock' }})</option>
                  <option value="mock">Mock / Local</option>
                  <option value="openai">OpenAI</option>
                  <option value="anthropic">Anthropic</option>
                  <option value="gemini">Gemini</option>
                </select>
              </div>

              <button
                type="submit"
                :disabled="loading || question.trim().length < 3"
                class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold disabled:opacity-60 transition-colors"
              >
                {{ loading ? 'Consultando KB...' : 'Perguntar à IA' }}
              </button>
            </div>
          </form>

          <!-- Sugestões rápidas -->
          <div v-if="!result && !loading" class="space-y-1.5">
            <div class="text-[11px] font-medium text-slate-400 uppercase tracking-wider">Exemplos rápidos</div>
            <div class="flex flex-wrap gap-1.5">
              <button
                v-for="sample in quickPrompts"
                :key="sample"
                type="button"
                class="text-left text-xs px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-blue-50 hover:text-blue-700 text-slate-600 transition-colors"
                @click="askAssistant(sample)"
              >
                {{ sample }}
              </button>
            </div>
          </div>

          <div v-if="error" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs">
            {{ error }}
          </div>

          <!-- Resultado -->
          <div v-if="result" class="space-y-4 pt-1">
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
              <div class="flex items-center justify-between gap-2 mb-2">
                <span class="text-xs font-semibold text-slate-800">Resposta do Assistente</span>
                <span
                  v-if="result.finops.cache_hit"
                  class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700"
                >
                  Prompt Cache Hit
                </span>
              </div>
              <p class="text-sm text-slate-700 whitespace-pre-line leading-relaxed">
                {{ result.answer }}
              </p>
              <p
                v-if="result.finops.fallback_used && result.finops.fallback_reason"
                class="mt-2.5 text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5"
              >
                {{ result.finops.fallback_reason }}
              </p>
            </div>

            <!-- Fontes Citadas -->
            <div>
              <h3 class="text-xs font-semibold text-slate-700 uppercase tracking-wider mb-2">
                Fontes citadas da KB ({{ result.sources.length }})
              </h3>

              <div v-if="result.sources.length === 0" class="text-xs text-slate-400">
                Nenhuma fonte com relevância mínima encontrada na Base de Conhecimento.
              </div>

              <div v-else class="space-y-2">
                <div
                  v-for="(source, idx) in result.sources"
                  :key="`${source.article_id}-${source.chunk_index}`"
                  class="rounded-xl border border-slate-200 bg-white p-3 text-xs"
                >
                  <div class="flex items-center justify-between gap-2 mb-1">
                    <span class="font-semibold text-slate-900">
                      [Fonte {{ idx + 1 }}] {{ source.article_title }}
                    </span>
                    <span class="shrink-0 text-[10px] font-medium px-2 py-0.5 rounded bg-blue-50 text-blue-700">
                      {{ Math.round(source.score * 100) }}%
                    </span>
                  </div>
                  <div class="text-[11px] text-slate-400 mb-1.5">
                    Categoria: {{ source.article_category }} &middot; Trecho #{{ source.chunk_index + 1 }}
                  </div>
                  <p class="text-slate-600 line-clamp-3 whitespace-pre-line">{{ source.excerpt }}</p>
                </div>
              </div>
            </div>

            <!-- FinOps Telemetry -->
            <div class="rounded-xl border border-slate-200 bg-slate-900 text-slate-200 p-3 text-[11px] space-y-1">
              <div class="font-semibold text-slate-100">Telemetria FinOps</div>
              <div class="grid grid-cols-2 gap-x-3 gap-y-1 text-slate-300">
                <span>Provedor: <strong class="text-white">{{ result.finops.provider }}</strong></span>
                <span>Modelo: <strong class="text-white">{{ result.finops.model }}</strong></span>
                <span>Tokens: <strong class="text-white">{{ result.finops.total_tokens }}</strong> ({{ result.finops.prompt_tokens }} in / {{ result.finops.completion_tokens }} out)</span>
                <span>Latência: <strong class="text-white">{{ result.finops.latency_ms }} ms</strong></span>
                <span>Custo estimado: <strong class="text-emerald-300">{{ formatCost(result.finops.estimated_cost_usd) }}</strong></span>
                <span>Busca: <strong class="text-white">{{ result.retrieval.mode }}</strong></span>
              </div>
            </div>
          </div>
        </div>
      </aside>
    </div>
  </Teleport>
</template>
