import type { OidcDiscovery, TokenResponse, UserInfo } from '~/types/api'
import {
  consumePkceTransaction,
  decodeJwtPayload,
  generatePkceChallengeS256,
  generateRandomBase64Url,
  savePkceTransaction,
} from '~/utils/pkce'

const SESSION_STORAGE_KEY = 'omnidesk_sso_session'
const OAUTH_SCOPES = [
  'openid',
  'profile',
  'email',
  'tickets:read',
  'tickets:write',
  'kb:read',
  'kb:write',
  'sessions:manage',
].join(' ')

interface PersistedSession {
  accessToken: string
  refreshToken: string
  idToken: string | null
  expiresAt: number
  lastRotatedAt: string | null
}

// Single-flight lock compartilhado entre todas as requisições paralelas.
// Impede que 2+ chamadas simultâneas enviem o mesmo refresh_token (evitando disparo de reuse detection).
let inflightRefreshPromise: Promise<string> | null = null

export function useAuth() {
  const config = useRuntimeConfig()
  const apiBase = config.public.apiBase.replace(/\/$/, '')
  const clientId = config.public.ssoClientId
  const redirectUri = config.public.ssoRedirectUri

  const accessToken = useState<string | null>('auth:accessToken', () => null)
  const refreshToken = useState<string | null>('auth:refreshToken', () => null)
  const idToken = useState<string | null>('auth:idToken', () => null)
  const expiresAt = useState<number>('auth:expiresAt', () => 0)
  const lastRotatedAt = useState<string | null>('auth:lastRotatedAt', () => null)
  const user = useState<UserInfo | null>('auth:user', () => null)
  const hydrated = useState<boolean>('auth:hydrated', () => false)

  const isAuthenticated = computed(() => Boolean(accessToken.value && refreshToken.value))
  const isStaff = computed(() => user.value?.role === 'admin' || user.value?.role === 'agent')
  const isAdmin = computed(() => user.value?.role === 'admin')

  function persistSession(data: PersistedSession): void {
    accessToken.value = data.accessToken
    refreshToken.value = data.refreshToken
    idToken.value = data.idToken
    expiresAt.value = data.expiresAt
    lastRotatedAt.value = data.lastRotatedAt
    localStorage.setItem(SESSION_STORAGE_KEY, JSON.stringify(data))
  }

  function clearSession(): void {
    accessToken.value = null
    refreshToken.value = null
    idToken.value = null
    expiresAt.value = 0
    lastRotatedAt.value = null
    user.value = null
    localStorage.removeItem(SESSION_STORAGE_KEY)
  }

  function hydrateFromStorage(): void {
    if (hydrated.value) {
      return
    }
    hydrated.value = true

    const raw = localStorage.getItem(SESSION_STORAGE_KEY)
    if (!raw) {
      return
    }

    try {
      const parsed = JSON.parse(raw) as PersistedSession
      if (parsed.accessToken && parsed.refreshToken) {
        accessToken.value = parsed.accessToken
        refreshToken.value = parsed.refreshToken
        idToken.value = parsed.idToken ?? null
        expiresAt.value = parsed.expiresAt ?? 0
        lastRotatedAt.value = parsed.lastRotatedAt ?? null
      }
    } catch {
      clearSession()
    }
  }

  async function discoverOidc(): Promise<OidcDiscovery> {
    try {
      return await $fetch<OidcDiscovery>(`${apiBase}/.well-known/openid-configuration`)
    } catch {
      return {
        issuer: apiBase,
        authorization_endpoint: `${apiBase}/oauth/authorize`,
        token_endpoint: `${apiBase}/oauth/token`,
        userinfo_endpoint: `${apiBase}/userinfo`,
        jwks_uri: `${apiBase}/.well-known/jwks.json`,
        end_session_endpoint: `${apiBase}/oauth/logout`,
        code_challenge_methods_supported: ['S256'],
        scopes_supported: OAUTH_SCOPES.split(' '),
      }
    }
  }

  async function startSsoLogin(): Promise<void> {
    const discovery = await discoverOidc()
    const codeVerifier = generateRandomBase64Url(64)
    const codeChallenge = await generatePkceChallengeS256(codeVerifier)
    const state = generateRandomBase64Url(24)
    const nonce = generateRandomBase64Url(24)

    savePkceTransaction({
      codeVerifier,
      state,
      nonce,
      tokenEndpoint: discovery.token_endpoint,
      createdAt: Date.now(),
    })

    const params = new URLSearchParams({
      response_type: 'code',
      client_id: clientId,
      redirect_uri: redirectUri,
      scope: OAUTH_SCOPES,
      state,
      nonce,
      code_challenge: codeChallenge,
      code_challenge_method: 'S256',
    })

    window.location.assign(`${discovery.authorization_endpoint}?${params.toString()}`)
  }

  async function handleOAuthCallback(code: string, state: string): Promise<void> {
    const tx = consumePkceTransaction()

    if (!tx) {
      throw new Error('Sessão PKCE não encontrada ou expirada. Inicie o login novamente.')
    }

    if (tx.state !== state) {
      throw new Error('Parâmetro state inválido (possível tentativa de CSRF).')
    }

    const tokenData = await $fetch<TokenResponse>(tx.tokenEndpoint || `${apiBase}/oauth/token`, {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
      },
      body: {
        grant_type: 'authorization_code',
        client_id: clientId,
        redirect_uri: redirectUri,
        code,
        code_verifier: tx.codeVerifier,
      },
    })

    // Validação do nonce no ID Token OIDC
    if (tokenData.id_token) {
      const claims = decodeJwtPayload<{ nonce?: string }>(tokenData.id_token)
      if (claims?.nonce && claims.nonce !== tx.nonce) {
        throw new Error('Nonce do ID Token inválido.')
      }
    }

    persistSession({
      accessToken: tokenData.access_token,
      refreshToken: tokenData.refresh_token,
      idToken: tokenData.id_token ?? null,
      expiresAt: Date.now() + tokenData.expires_in * 1000,
      lastRotatedAt: new Date().toISOString(),
    })

    await fetchUserInfo()
  }

  async function refreshTokens(): Promise<string> {
    if (inflightRefreshPromise) {
      return inflightRefreshPromise
    }

    if (!refreshToken.value) {
      clearSession()
      throw new Error('Refresh token ausente.')
    }

    const currentRefreshToken = refreshToken.value

    inflightRefreshPromise = (async () => {
      try {
        const tokenData = await $fetch<TokenResponse>(`${apiBase}/oauth/token`, {
          method: 'POST',
          headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
          },
          body: {
            grant_type: 'refresh_token',
            client_id: clientId,
            refresh_token: currentRefreshToken,
          },
        })

        persistSession({
          accessToken: tokenData.access_token,
          refreshToken: tokenData.refresh_token,
          idToken: tokenData.id_token ?? idToken.value,
          expiresAt: Date.now() + tokenData.expires_in * 1000,
          lastRotatedAt: new Date().toISOString(),
        })

        return tokenData.access_token
      } catch (err) {
        clearSession()
        await navigateTo('/login?reason=session_revoked', { replace: true })
        throw err
      } finally {
        inflightRefreshPromise = null
      }
    })()

    return inflightRefreshPromise
  }

  async function ensureValidAccessToken(): Promise<string> {
    hydrateFromStorage()

    if (!accessToken.value) {
      throw new Error('Usuário não autenticado.')
    }

    // Renovação proativa quando faltar menos de 60 segundos para expirar
    if (expiresAt.value > 0 && expiresAt.value - Date.now() < 60_000) {
      return await refreshTokens()
    }

    return accessToken.value
  }

  async function fetchUserInfo(): Promise<UserInfo> {
    const token = await ensureValidAccessToken()

    try {
      const profile = await $fetch<UserInfo>(`${apiBase}/userinfo`, {
        headers: {
          Accept: 'application/json',
          Authorization: `Bearer ${token}`,
        },
      })
      user.value = profile
      return profile
    } catch (err: any) {
      if (err?.statusCode === 401 || err?.response?.status === 401) {
        const freshToken = await refreshTokens()
        const profile = await $fetch<UserInfo>(`${apiBase}/userinfo`, {
          headers: {
            Accept: 'application/json',
            Authorization: `Bearer ${freshToken}`,
          },
        })
        user.value = profile
        return profile
      }
      throw err
    }
  }

  async function logout(): Promise<void> {
    const token = accessToken.value

    if (token) {
      try {
        await $fetch(`${apiBase}/api/v1/auth/logout`, {
          method: 'POST',
          headers: {
            Accept: 'application/json',
            Authorization: `Bearer ${token}`,
          },
        })
      } catch {
        // Segue com a limpeza local e logout do IdP mesmo se o token já tiver expirado
      }
    }

    clearSession()

    // RP-Initiated Logout: encerra também a sessão web no Identity Provider
    const postLogout = `${window.location.origin}/login?reason=logged_out`
    window.location.assign(
      `${apiBase}/oauth/logout?post_logout_redirect_uri=${encodeURIComponent(postLogout)}`,
    )
  }

  return {
    accessToken,
    refreshToken,
    idToken,
    expiresAt,
    lastRotatedAt,
    user,
    isAuthenticated,
    isStaff,
    isAdmin,
    hydrateFromStorage,
    startSsoLogin,
    handleOAuthCallback,
    refreshTokens,
    ensureValidAccessToken,
    fetchUserInfo,
    clearSession,
    logout,
  }
}
