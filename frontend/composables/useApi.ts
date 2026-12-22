import type { NitroFetchOptions, NitroFetchRequest } from 'nitropack'

export function useApi() {
  const config = useRuntimeConfig()
  const apiBase = config.public.apiBase.replace(/\/$/, '')
  const auth = useAuth()

  async function apiFetch<T>(
    path: string,
    options: NitroFetchOptions<NitroFetchRequest> = {},
  ): Promise<T> {
    const url = path.startsWith('http') ? path : `${apiBase}${path.startsWith('/') ? path : `/${path}`}`

    const execute = async (token: string): Promise<T> => {
      return await $fetch<T>(url, {
        ...options,
        headers: {
          Accept: 'application/json',
          ...(options.headers as Record<string, string> | undefined),
          Authorization: `Bearer ${token}`,
        },
      })
    }

    const token = await auth.ensureValidAccessToken()

    try {
      return await execute(token)
    } catch (err: any) {
      const status = err?.statusCode ?? err?.response?.status
      if (status === 401) {
        // Renovação reativa com single-flight lock + 1 retry automático
        const freshToken = await auth.refreshTokens()
        return await execute(freshToken)
      }
      throw err
    }
  }

  return {
    apiFetch,
  }
}
