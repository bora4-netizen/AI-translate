export interface PaginationMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
  from?: number | null
  to?: number | null
}

export interface UserSettings {
  preferred_source_language: string
  preferred_target_language: string
  theme: 'light' | 'dark' | 'system'
  formality_mode: string
  auto_speak: boolean
  save_history: boolean
  default_voice: string
}

export interface User {
  id: number
  name: string
  email: string
  role: 'user' | 'admin'
  is_admin: boolean
  is_active: boolean
  daily_quota: number | null
  avatar_url: string | null
  email_verified_at: string | null
  last_login_at: string | null
  created_at: string | null
  settings?: UserSettings
  translations_count?: number
  usage_logs_count?: number
  counts?: {
    translations: number
    documents: number
    favorites: number
    usage_logs: number
  }
}

export interface Language {
  id?: number
  code: string
  name: string
  native_name: string
  direction: 'ltr' | 'rtl'
  script: string | null
  flag_emoji: string | null
  is_popular: boolean
  is_active: boolean
  sort_order: number
}

export interface QuotaInfo {
  used: number
  limit: number
  remaining: number
}

export type QuotaSummary = Record<string, QuotaInfo>

export interface ConfigData {
  app: { name: string; version: string; api_version: string }
  languages: Language[]
  modes: string[]
  features: Record<string, boolean>
  capabilities: Record<string, boolean>
  quotas: { guest: QuotaSummary; user: QuotaSummary }
  usage: QuotaSummary
  quota_plan: 'guest' | 'user'
  quota_resets_at: string
  voices: string[]
  default_voice: string
  limits: {
    text_max_chars: number
    tts_max_chars: number
    assistant_message_max_chars: number
  }
  uploads: {
    image: { max_kb: number; extensions: string[]; max_dimension: number }
    audio: { max_kb: number; extensions: string[]; max_duration_seconds: number }
    document: { max_kb: number; extensions: string[] }
  }
}

export interface Translation {
  id: number
  user_id: number | null
  source_language: string
  target_language: string
  source_text: string
  translated_text: string
  corrected_text: string | null
  alternatives: string[]
  grammar_notes: string[]
  word_explanations: Array<Record<string, unknown>>
  mode: string
  provider: string | null
  model: string | null
  feature: string
  word_count: number
  character_count: number
  is_favorite: boolean
  created_at: string | null
}

export interface VoiceRecord {
  id: number
  session_uuid: string | null
  mode: string | null
  speaker_label: string | null
  transcript: string | null
  translated_text: string | null
  source_language: string | null
  target_language: string
  duration_seconds: number | null
  provider: string | null
  model: string | null
  error_message: string | null
  input_url: string | null
  output_url: string | null
  created_at: string | null
}

export interface VoiceSession {
  id: number
  session_uuid: string | null
  mode: string
  source_language: string | null
  target_language: string
  status: string
  started_at: string | null
  ended_at: string | null
  created_at: string | null
  records_count: number
  records: VoiceRecord[]
}

export interface ImageTranslation {
  id: number
  original_name: string | null
  mime_type: string | null
  size: number | null
  width: number | null
  height: number | null
  source_language: string | null
  target_language: string
  status: string
  error_message: string | null
  blocks: Array<Record<string, unknown>>
  source_text: string | null
  translated_text: string | null
  provider: string | null
  model: string | null
  original_url: string | null
  translated_image_url: string | null
  created_at: string | null
}

export interface DocumentTranslation {
  id: number
  document_id: number
  original_name: string | null
  extension: string | null
  size: number | null
  source_language: string | null
  target_language: string
  status: string
  progress: number
  error_message: string | null
  provider: string | null
  model: string | null
  word_count: number | null
  page_count: number | null
  used_ocr: boolean
  output_format: string | null
  started_at: string | null
  completed_at: string | null
  created_at: string | null
  download_url: string | null
  source_text?: string | null
  translated_text?: string | null
}

export interface Favorite {
  id: number
  note: string | null
  created_at: string | null
  translation: Translation | null
}

export interface AiMessage {
  id: number
  role: 'user' | 'assistant' | 'system' | string
  content: string
  tokens: number | null
  metadata: Record<string, unknown> | null
  created_at: string | null
}

export interface AiConversation {
  id: number
  title: string
  context_translation_id: number | null
  model: string | null
  messages_count?: number
  last_message_at: string | null
  created_at: string | null
  messages?: AiMessage[]
  context_translation?: Translation | null
}

export interface Feedback {
  id: number
  user_id: number | null
  user_name?: string | null
  user_email?: string | null
  email: string | null
  category: string
  subject: string
  message: string
  rating: number | null
  status: string
  admin_note: string | null
  page_url: string | null
  created_at: string | null
}

export interface AuditLog {
  id: number
  user_id: number | null
  user_name?: string | null
  user_email?: string | null
  action: string
  auditable_type: string | null
  auditable_id: number | null
  ip_address: string | null
  user_agent: string | null
  metadata: Record<string, unknown> | null
  created_at: string | null
}

export interface UsageLog {
  id: number
  user_id: number | null
  user_name?: string | null
  user_email?: string | null
  ip_address: string | null
  feature: string
  provider: string | null
  model: string | null
  status: string
  billable: boolean
  input_tokens: number | null
  output_tokens: number | null
  units: number | null
  cost_usd: number
  duration_ms: number
  error_code: string | null
  metadata: Record<string, unknown> | null
  created_at: string | null
}

export interface ProviderInfo {
  name: string
  enabled: boolean
  configured: boolean
  capabilities: string[]
  api_key_masked: string | null
  source: string
  fields: Record<string, string | null>
  models?: Record<string, string | null>
}

export interface ProviderStatus {
  local: ProviderInfo
  openai: ProviderInfo
  google: ProviderInfo
  order: string[]
}

export interface DashboardData {
  totals: {
    translations: number
    favorites: number
    documents: number
    images: number
    voice_sessions: number
    conversations: number
    words_translated: number
    characters_translated: number
  }
  quota: QuotaSummary
  quota_resets_at: string
  billable_calls_today: number
  daily_usage: Array<{ date: string; calls: number; cost: number; by_feature: Record<string, number> }>
  usage_by_feature: Array<{ feature: string; calls: number; cost_usd: number; units: number }>
  recent_translations: Translation[]
  recent_documents: DocumentTranslation[]
  recent_images: ImageTranslation[]
}

export interface AdminOverview {
  users: { total: number; active: number; admins: number; new_today: number; new_7d: number }
  content: Record<string, number>
  usage: Record<string, number>
  feature_usage_today: Array<{ feature: string; calls: number; cost_usd: number }>
  feature_usage_30d: Array<{ feature: string; calls: number; cost_usd: number }>
  daily_usage: Array<{ date: string; calls: number; billable: number; failed: number; cost_usd: number }>
  provider_breakdown: Array<{ provider: string; calls: number; cost_usd: number; input_tokens: number; output_tokens: number }>
  provider_status: ProviderStatus
  features: Record<string, boolean>
  capabilities: Record<string, boolean>
  recent_audit: AuditLog[]
}

export interface AdminSettingsData {
  features: Record<string, boolean>
  quotas: { guest: Record<string, number>; user: Record<string, number> }
  retention: Record<string, number>
  security: {
    malware_scanner: string
    clamav_host: string
    clamav_port: number
    require_strong_passwords: boolean
  }
  feature_options: string[]
  quota_features: string[]
}

export interface AdminHealth {
  status: string
  checks: Record<string, unknown>
  time: string
}
