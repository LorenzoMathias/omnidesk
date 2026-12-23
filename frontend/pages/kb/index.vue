<script setup lang="ts">
import type { KbArticle, KbArticleStatus, PaginatedResponse } from '~/types/api'

const auth = useAuth()
const { apiFetch } = useApi()

const articles = ref<KbArticle[]>([])
const loading = ref(true)
const error = ref<string | null>(null)
const search = ref('')

const selectedArticle = ref<KbArticle | null>(null)
const showCreateModal = ref(false)

const newTitle = ref('')
const newCategory = ref('general')
const newStatus = ref<KbArticleStatus>('published')
const newContent = ref('')
const creating = ref(false)
const createError = ref<string | null>(null)

const statusLabels: Record<KbArticleStatus, string> = {
  published: 'Publicado',
  draft: 'Rascunho',
  archived: 'Arquivado',
}

const categoryLabels: Record<string, string> = {
  security: 'Segurança',
  access: 'Acesso',
  infrastructure: 'Infraestrutura',
  software: 'Software',
  billing: 'Faturamento',
  general: 'Geral',
}

function formatCategory(category: string): string {
  const key = category.trim().toLowerCase()
  if (categoryLabels[key]) return categoryLabels[key]
  return category.charAt(0).toUpperCase() + category.slice(1)
}

function cleanUserName(name?: string): string {
  if (!name) return 'Equipe OmniDesk'
  return name.replace(/\s*\([^)]*\)\s*/g, ' ').trim() || name
}

function plainExcerpt(content: string): string {
  const lines = content
    .split('\n')
    .map((line) => line.trim())
    .filter((line) => line.length > 0 && !line.startsWith('#'))
  const source = lines.length > 0 ? lines.join(' ') : content
  return source
    .replace(/^#+\s*/gm, '')
    .replace(/\*\*(.*?)\*\*/g, '$1')
    .replace(/\*(.*?)\*/g, '$1')
    .replace(/`([^`]+)`/g, '$1')
    .replace(/\s+/g, ' ')
    .trim()
}

function formatShortDate(iso: string | null): string {
  if (!iso) return '—'
  return new Date(iso).toLocaleDateString('pt-BR', { day: '2-digit', month: 'short' }).replace('.', '')
}

async function fetchArticles(): Promise<void> {
  loading.value = true
  error.value = null
  try {
    const query = new URLSearchParams()
    if (search.value.trim()) query.set('search', search.value.trim())
    const res = await apiFetch<PaginatedResponse<KbArticle>>(`/api/v1/kb/articles?${query.toString()}`)
    articles.value = res.data
  } catch (err: any) {
    error.value = err?.data?.message || 'Erro ao carregar a Base de Conhecimento.'
  } finally {
    loading.value = false
  }
}

async function createArticle(): Promise<void> {
  creating.value = true
  createError.value = null
  try {
    await apiFetch<{ data: KbArticle }>('/api/v1/kb/articles', {
      method: 'POST',
      body: {
        title: newTitle.value,
        category: newCategory.value,
        status: newStatus.value,
        content: newContent.value,
      },
    })
    newTitle.value = ''
    newContent.value = ''
    showCreateModal.value = false
    await fetchArticles()
  } catch (err: any) {
    createError.value = err?.data?.message || 'Não foi possível criar o artigo.'
  } finally {
    creating.value = false
  }
}

onMounted(fetchArticles)
</script>

<template>
  <div class="space-y-5">
    <!-- Header -->
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">
          Base de Conhecimento
        </h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400 mt-0.5">
          Guias operacionais, procedimentos de segurança e soluções documentadas.
        </p>
      </div>

      <button
        v-if="auth.isStaff.value"
        type="button"
        class="h-9 px-3.5 rounded-md bg-zinc-900 hover:bg-zinc-800 dark:bg-zinc-100 dark:hover:bg-zinc-200 text-white dark:text-zinc-900 text-sm font-medium inline-flex items-center gap-1.5 transition-colors"
        @click="showCreateModal = true"
      >
        <svg
          class="w-4 h-4"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-linejoin="round"
        >
          <path d="M5 12h14" />
          <path d="M12 5v14" />
        </svg>
        <span>Novo artigo</span>
      </button>
    </div>

    <!-- Busca -->
    <div class="bg-white dark:bg-zinc-900 rounded-lg border border-zinc-200/80 dark:border-zinc-800 p-3">
      <form class="flex gap-2.5" @submit.prevent="fetchArticles">
        <div class="relative flex-1 min-w-0">
          <svg
            class="w-4 h-4 text-zinc-400 dark:text-zinc-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.75"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <circle cx="11" cy="11" r="8" />
            <path d="m21 21-4.3-4.3" />
          </svg>
          <input
            v-model="search"
            type="search"
            placeholder="Pesquisar artigos por título ou conteúdo..."
            class="w-full h-9 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 pl-9 pr-3 text-sm text-zinc-900 dark:text-zinc-100 placeholder:text-zinc-400 dark:placeholder:text-zinc-500 focus:border-zinc-400 dark:focus:border-zinc-600 focus:ring-2 focus:ring-zinc-900/5 dark:focus:ring-zinc-100/10 outline-none transition"
          >
        </div>
        <button
          type="submit"
          class="h-9 px-4 rounded-md border border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-950 hover:bg-zinc-100 dark:hover:bg-zinc-800 text-zinc-800 dark:text-zinc-200 text-sm font-medium transition-colors shrink-0"
        >
          Buscar
        </button>
      </form>
    </div>

    <div
      v-if="error"
      class="px-4 py-3 rounded-lg bg-rose-50/80 dark:bg-rose-950/50 border border-rose-200/80 dark:border-rose-800/60 text-rose-800 dark:text-rose-300 text-sm"
    >
      {{ error }}
    </div>

    <!-- Lista estruturada de artigos -->
    <div class="bg-white dark:bg-zinc-900 rounded-lg border border-zinc-200/80 dark:border-zinc-800 overflow-hidden">
      <div
        v-if="!loading && articles.length > 0"
        class="hidden md:flex items-center gap-4 px-4 py-2.5 bg-zinc-50/80 dark:bg-zinc-950/60 border-b border-zinc-200/80 dark:border-zinc-800 text-[11px] font-medium text-zinc-500 dark:text-zinc-400 uppercase tracking-wider"
      >
        <div class="flex-1 min-w-0">Artigo</div>
        <div class="w-32 shrink-0">Categoria</div>
        <div class="w-28 shrink-0">Status</div>
        <div class="w-32 shrink-0 text-right">Autor</div>
      </div>

      <div v-if="loading" class="p-12 text-center text-sm text-zinc-500 dark:text-zinc-400">
        Carregando artigos...
      </div>

      <div v-else-if="articles.length === 0" class="p-12 text-center">
        <p class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Nenhum artigo encontrado.</p>
        <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-1">Tente outro termo de busca ou crie um novo artigo.</p>
      </div>

      <div v-else class="divide-y divide-zinc-200/70 dark:divide-zinc-800/80">
        <button
          v-for="article in articles"
          :key="article.id"
          type="button"
          class="group w-full text-left flex flex-col md:flex-row md:items-center gap-2.5 md:gap-4 px-4 py-3.5 hover:bg-zinc-50/80 dark:hover:bg-zinc-800/40 transition-colors"
          @click="selectedArticle = article"
        >
          <!-- Título + resumo limpo (sem sintaxe Markdown) -->
          <div class="flex-1 min-w-0">
            <h2 class="text-sm font-medium text-zinc-900 dark:text-zinc-100 truncate group-hover:text-zinc-950 dark:group-hover:text-white">
              {{ article.title }}
            </h2>
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400 truncate">
              {{ plainExcerpt(article.content) }}
            </p>
          </div>

          <!-- Categoria + Status -->
          <div class="flex items-center gap-2 md:contents">
            <div class="md:w-32 shrink-0">
              <span class="inline-flex items-center text-xs font-medium text-zinc-600 dark:text-zinc-300 bg-zinc-100 dark:bg-zinc-800 border border-zinc-200/70 dark:border-zinc-700 px-2 py-0.5 rounded-md">
                {{ formatCategory(article.category) }}
              </span>
            </div>

            <div class="md:w-28 shrink-0">
              <span
                class="inline-flex items-center gap-1.5 text-xs font-medium px-2 py-0.5 rounded-md border whitespace-nowrap"
                :class="
                  article.status === 'published'
                    ? 'bg-emerald-50/80 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 border-emerald-200/70 dark:border-emerald-800/60'
                    : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-400 border-zinc-200/80 dark:border-zinc-700'
                "
              >
                <span
                  class="w-1.5 h-1.5 rounded-full shrink-0"
                  :class="article.status === 'published' ? 'bg-emerald-500 dark:bg-emerald-400' : 'bg-zinc-400 dark:bg-zinc-500'"
                />
                <span>{{ statusLabels[article.status] || article.status }}</span>
              </span>
            </div>
          </div>

          <!-- Autor e data -->
          <div class="hidden md:flex md:w-32 shrink-0 flex-col items-end gap-0.5 tabular-nums">
            <span class="text-xs text-zinc-600 dark:text-zinc-300 truncate max-w-full">
              {{ cleanUserName(article.author?.name) }}
            </span>
            <span class="text-[11px] text-zinc-400 dark:text-zinc-500">
              {{ formatShortDate(article.published_at || article.updated_at) }}
            </span>
          </div>
        </button>
      </div>
    </div>

    <!-- Modal de leitura -->
    <div
      v-if="selectedArticle"
      class="fixed inset-0 z-50 flex items-center justify-center bg-zinc-950/25 dark:bg-black/60 backdrop-blur-[1px] p-4"
      @click.self="selectedArticle = null"
    >
      <div class="w-full max-w-2xl max-h-[85vh] flex flex-col rounded-lg bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-zinc-200/80 dark:border-zinc-800 flex items-start justify-between gap-4">
          <div class="min-w-0">
            <div class="flex items-center gap-2 mb-1.5">
              <span class="text-[11px] font-medium text-zinc-600 dark:text-zinc-300 bg-zinc-100 dark:bg-zinc-800 border border-zinc-200/70 dark:border-zinc-700 px-2 py-0.5 rounded-md">
                {{ formatCategory(selectedArticle.category) }}
              </span>
              <span class="text-xs text-zinc-400 dark:text-zinc-500 tabular-nums">
                {{ cleanUserName(selectedArticle.author?.name) }} &middot; {{ formatShortDate(selectedArticle.published_at || selectedArticle.updated_at) }}
              </span>
            </div>
            <h2 class="text-base font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">
              {{ selectedArticle.title }}
            </h2>
          </div>
          <button
            type="button"
            class="w-7 h-7 rounded-md inline-flex items-center justify-center text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition-colors shrink-0"
            aria-label="Fechar artigo"
            @click="selectedArticle = null"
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
        <div class="p-6 overflow-y-auto text-sm text-zinc-700 dark:text-zinc-300 whitespace-pre-line leading-relaxed">
          {{ selectedArticle.content }}
        </div>
      </div>
    </div>

    <!-- Modal de criação (Staff) -->
    <div
      v-if="showCreateModal"
      class="fixed inset-0 z-50 flex items-center justify-center bg-zinc-950/25 dark:bg-black/60 backdrop-blur-[1px] p-4"
      @click.self="showCreateModal = false"
    >
      <div class="w-full max-w-lg rounded-lg bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-zinc-200/80 dark:border-zinc-800 flex items-center justify-between gap-3">
          <div>
            <h2 class="text-sm font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">
              Novo artigo na Base de Conhecimento
            </h2>
            <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-0.5">
              Artigos publicados ficam disponíveis na busca e no assistente RAG.
            </p>
          </div>
          <button
            type="button"
            class="w-7 h-7 rounded-md inline-flex items-center justify-center text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition-colors"
            aria-label="Fechar modal"
            @click="showCreateModal = false"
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
        <form class="p-5 space-y-4" @submit.prevent="createArticle">
          <div
            v-if="createError"
            class="px-3 py-2.5 rounded-md bg-rose-50/80 dark:bg-rose-950/50 border border-rose-200/80 dark:border-rose-800/60 text-rose-800 dark:text-rose-300 text-xs"
          >
            {{ createError }}
          </div>

          <div>
            <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300 mb-1.5">Título</label>
            <input
              v-model="newTitle"
              type="text"
              required
              minlength="5"
              class="w-full h-9 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 px-3 text-sm text-zinc-900 dark:text-zinc-100 focus:border-zinc-400 dark:focus:border-zinc-600 focus:ring-2 focus:ring-zinc-900/5 dark:focus:ring-zinc-100/10 outline-none transition"
            >
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300 mb-1.5">Categoria</label>
              <input
                v-model="newCategory"
                type="text"
                required
                class="w-full h-9 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 px-3 text-sm text-zinc-900 dark:text-zinc-100 focus:border-zinc-400 dark:focus:border-zinc-600 focus:ring-2 focus:ring-zinc-900/5 dark:focus:ring-zinc-100/10 outline-none transition"
              >
            </div>
            <div>
              <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300 mb-1.5">Status</label>
              <select
                v-model="newStatus"
                class="w-full h-9 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 px-2.5 text-sm text-zinc-900 dark:text-zinc-100 focus:border-zinc-400 dark:focus:border-zinc-600 outline-none"
              >
                <option value="published">Publicado</option>
                <option value="draft">Rascunho</option>
                <option value="archived">Arquivado</option>
              </select>
            </div>
          </div>

          <div>
            <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300 mb-1.5">
              Conteúdo (Markdown / Texto)
            </label>
            <textarea
              v-model="newContent"
              rows="6"
              required
              minlength="20"
              class="w-full rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 px-3 py-2 text-sm text-zinc-900 dark:text-zinc-100 focus:border-zinc-400 dark:focus:border-zinc-600 focus:ring-2 focus:ring-zinc-900/5 dark:focus:ring-zinc-100/10 outline-none transition resize-y"
            />
          </div>

          <div class="pt-2 border-t border-zinc-200/70 dark:border-zinc-800 flex justify-end gap-2">
            <button
              type="button"
              class="h-9 px-3.5 rounded-md border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 text-zinc-700 dark:text-zinc-300 text-sm font-medium hover:bg-zinc-50 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-zinc-100 transition-colors"
              @click="showCreateModal = false"
            >
              Cancelar
            </button>
            <button
              type="submit"
              :disabled="creating"
              class="h-9 px-4 rounded-md bg-zinc-900 hover:bg-zinc-800 dark:bg-zinc-100 dark:hover:bg-zinc-200 text-white dark:text-zinc-900 text-sm font-medium disabled:opacity-50 transition-colors"
            >
              {{ creating ? 'Salvando...' : 'Publicar artigo' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>
