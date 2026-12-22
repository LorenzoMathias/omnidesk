export type UserRole = 'user' | 'agent' | 'admin'

export interface OidcDiscovery {
  issuer: string
  authorization_endpoint: string
  token_endpoint: string
  userinfo_endpoint: string
  jwks_uri: string
  end_session_endpoint: string
  code_challenge_methods_supported: string[]
  scopes_supported: string[]
}

export interface TokenResponse {
  token_type: string
  expires_in: number
  access_token: string
  refresh_token: string
  id_token?: string
  scope?: string
}

export interface UserInfo {
  sub: string
  name: string
  email: string
  email_verified?: boolean
  role: UserRole
  updated_at?: number
}

export interface UserSummary {
  id: number
  name: string
  email: string
  role: UserRole
}

export interface UserSession {
  id: string
  device_name: string
  user_agent: string | null
  ip_address: string | null
  is_current: boolean
  last_active_at: string | null
  created_at: string | null
}

export type TicketStatus =
  | 'open'
  | 'in_progress'
  | 'waiting_customer'
  | 'resolved'
  | 'closed'

export type TicketPriority = 'low' | 'medium' | 'high' | 'urgent'

export type TicketCategory =
  | 'infrastructure'
  | 'access'
  | 'software'
  | 'billing'
  | 'other'

export interface TicketComment {
  id: number
  ticket_id: number
  body: string
  is_internal: boolean
  author?: UserSummary
  created_at: string
  updated_at: string
}

export interface Ticket {
  id: number
  code: string
  title: string
  description: string
  status: TicketStatus
  priority: TicketPriority
  category: TicketCategory
  requester?: UserSummary
  assignee?: UserSummary | null
  comments_count?: number
  comments?: TicketComment[]
  resolved_at: string | null
  created_at: string
  updated_at: string
}

export type KbArticleStatus = 'draft' | 'published' | 'archived'

export interface KbArticle {
  id: number
  slug: string
  title: string
  content: string
  category: string
  status: KbArticleStatus
  author?: UserSummary
  published_at: string | null
  created_at: string
  updated_at: string
}

export interface PaginatedResponse<T> {
  data: T[]
  meta: {
    current_page: number
    from: number | null
    last_page: number
    per_page: number
    to: number | null
    total: number
  }
}

export type AiProviderOption = 'auto' | 'mock' | 'openai' | 'anthropic' | 'gemini'

export interface AiSource {
  article_id: number
  article_slug: string
  article_title: string
  article_category: string
  chunk_index: number
  score: number
  excerpt: string
}

export interface AiFinOps {
  provider: string
  requested_provider: string
  model: string
  prompt_tokens: number
  completion_tokens: number
  total_tokens: number
  cached_tokens: number
  cache_hit: boolean
  fallback_used: boolean
  fallback_reason: string | null
  latency_ms: number
  estimated_cost_usd: number
}

export interface AiRetrievalMeta {
  mode: string
  candidates_evaluated: number
  sources_returned: number
  embedding_provider: string
  embedding_model: string
}

export interface AiRagResponse {
  request_id: number
  answer: string
  sources: AiSource[]
  finops: AiFinOps
  retrieval: AiRetrievalMeta
}

export interface AiProviderStatus {
  name: string
  configured: boolean
  default_model: string
  is_default: boolean
}

export interface AiProvidersPayload {
  default_provider: string
  fallback_to_mock: boolean
  providers: AiProviderStatus[]
}
