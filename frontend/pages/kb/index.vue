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
  <div>
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">Base de Conhecimento</h1>
        <p class="text-sm text-slate-500 mt-0.5">
          Guias operacionais, procedimentos de segurança e soluções documentadas.
        </p>
      </div>

      <button
        v-if="auth.isStaff.value"
        type="button"
        class="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold shadow-sm"
        @click="showCreateModal = true"
      >
        + Novo Artigo
      </button>
    </div>

    <form class="mb-6 flex gap-2" @submit.prevent="fetchArticles">
      <input
        v-model="search"
        type="search"
        placeholder="Pesquisar artigos por título ou conteúdo..."
        class="flex-1 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none"
      >
      <button
        type="submit"
        class="px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-medium"
      >
        Buscar
      </button>
    </form>

    <div v-if="error" class="mb-4 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
      {{ error }}
    </div>

    <div v-if="loading" class="p-10 text-center text-sm text-slate-500 bg-white rounded-xl border border-slate-200">
      Carregando artigos...
    </div>

    <div v-else-if="articles.length === 0" class="p-12 text-center bg-white rounded-xl border border-slate-200 text-sm text-slate-500">
      Nenhum artigo encontrado.
    </div>

    <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <article
        v-for="article in articles"
        :key="article.id"
        class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm hover:border-blue-300 transition cursor-pointer flex flex-col justify-between"
        @click="selectedArticle = article"
      >
        <div>
          <div class="flex items-center justify-between gap-2 mb-2">
            <span class="text-xs font-medium uppercase tracking-wide text-blue-600 bg-blue-50 px-2 py-0.5 rounded">
              {{ article.category }}
            </span>
            <span
              class="text-[11px] px-2 py-0.5 rounded-full"
              :class="
                article.status === 'published'
                  ? 'bg-emerald-50 text-emerald-700'
                  : 'bg-slate-100 text-slate-600'
              "
            >
              {{ article.status }}
            </span>
          </div>
          <h2 class="text-base font-semibold text-slate-900">{{ article.title }}</h2>
          <p class="mt-2 text-sm text-slate-500 line-clamp-3 whitespace-pre-line">
            {{ article.content }}
          </p>
        </div>

        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-400">
          <span>Por {{ article.author?.name || 'Equipe OmniDesk' }}</span>
          <span class="text-blue-600 font-medium">Ler artigo &rarr;</span>
        </div>
      </article>
    </div>

    <!-- Modal de leitura -->
    <div
      v-if="selectedArticle"
      class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
      @click.self="selectedArticle = null"
    >
      <div class="w-full max-w-2xl max-h-[85vh] flex flex-col rounded-2xl bg-white shadow-xl border border-slate-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex items-start justify-between gap-4">
          <div>
            <span class="text-xs font-medium uppercase text-blue-600">{{ selectedArticle.category }}</span>
            <h2 class="text-lg font-bold text-slate-900 mt-0.5">{{ selectedArticle.title }}</h2>
          </div>
          <button type="button" class="text-slate-400 hover:text-slate-600 text-2xl leading-none" @click="selectedArticle = null">
            &times;
          </button>
        </div>
        <div class="p-6 overflow-y-auto text-sm text-slate-700 whitespace-pre-line leading-relaxed">
          {{ selectedArticle.content }}
        </div>
      </div>
    </div>

    <!-- Modal de criação (Staff) -->
    <div
      v-if="showCreateModal"
      class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
      @click.self="showCreateModal = false"
    >
      <div class="w-full max-w-lg rounded-2xl bg-white shadow-xl border border-slate-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
          <h2 class="text-lg font-semibold text-slate-900">Novo Artigo na Base de Conhecimento</h2>
          <button type="button" class="text-slate-400 hover:text-slate-600 text-xl" @click="showCreateModal = false">&times;</button>
        </div>
        <form class="p-6 space-y-4" @submit.prevent="createArticle">
          <div v-if="createError" class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-sm">
            {{ createError }}
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Título</label>
            <input v-model="newTitle" type="text" required minlength="5" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-sm font-medium text-slate-700 mb-1">Categoria</label>
              <input v-model="newCategory" type="text" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
              <label class="block text-sm font-medium text-slate-700 mb-1">Status</label>
              <select v-model="newStatus" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm bg-white">
                <option value="published">Publicado</option>
                <option value="draft">Rascunho</option>
                <option value="archived">Arquivado</option>
              </select>
            </div>
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Conteúdo (Markdown / Texto)</label>
            <textarea v-model="newContent" rows="6" required minlength="20" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
          </div>

          <div class="flex justify-end gap-2 pt-2">
            <button type="button" class="px-4 py-2 rounded-lg border border-slate-300 text-sm" @click="showCreateModal = false">Cancelar</button>
            <button type="submit" :disabled="creating" class="px-4 py-2 rounded-lg bg-blue-600 text-white text-sm font-semibold disabled:opacity-60">
              {{ creating ? 'Salvando...' : 'Publicar Artigo' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>
