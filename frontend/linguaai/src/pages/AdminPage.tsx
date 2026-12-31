import { useEffect, useState } from 'react'
import type { FormEvent, ReactNode } from 'react'
import {
  Activity,
  BarChart3,
  Check,
  ChevronDown,
  ChevronUp,
  Globe,
  HeartPulse,
  Pencil,
  Play,
  Plus,
  RefreshCw,
  Save,
  Search,
  Settings,
  Shield,
  Trash2,
  X,
  Zap,
} from 'lucide-react'
import { ApiError, api, errorMessage } from '../api'
import {
  Alert,
  EmptyState,
  LoadingBlock,
  PageHeader,
  Pagination,
  Spinner,
  StatCard,
  StatusBadge,
  Tabs,
} from '../components/ui'
import { formatCost, formatDate, formatNumber, paginationFromMeta, titleCase } from '../utils'
import type {
  AdminHealth,
  AdminOverview,
  AdminSettingsData,
  AuditLog,
  Feedback,
  Language,
  PaginationMeta,
  ProviderInfo,
  ProviderStatus,
  UsageLog,
  User,
} from '../types'

const ADMIN_TABS = [
  { id: 'overview', label: 'Overview' },
  { id: 'users', label: 'Users' },
  { id: 'languages', label: 'Languages' },
  { id: 'providers', label: 'Providers' },
  { id: 'settings', label: 'Settings' },
  { id: 'usage', label: 'Usage' },
  { id: 'feedback', label: 'Feedback' },
  { id: 'audit', label: 'Audit logs' },
  { id: 'health', label: 'Health' },
]

const EMPTY_META: PaginationMeta = {
  current_page: 1,
  last_page: 1,
  per_page: 20,
  total: 0,
}

function SectionHead({
  title,
  description,
  actions,
}: {
  title: string
  description?: string
  actions?: ReactNode
}) {
  return (
    <div className="section-head">
      <div>
        <h2>{title}</h2>
        {description && <p className="muted">{description}</p>}
      </div>
      {actions && <div className="row gap-sm wrap">{actions}</div>}
    </div>
  )
}

export default function AdminPage() {
  const [tab, setTab] = useState('overview')

  return (
    <div className="container page admin-page">
      <PageHeader
        title="Admin panel"
        subtitle="Platform overview, users, languages, AI providers and system operations."
      />
      <Tabs tabs={ADMIN_TABS} active={tab} onChange={setTab} />
      <div className="admin-content">
        {tab === 'overview' && <AdminOverviewPanel />}
        {tab === 'users' && <AdminUsersPanel />}
        {tab === 'languages' && <AdminLanguagesPanel />}
        {tab === 'providers' && <AdminProvidersPanel />}
        {tab === 'settings' && <AdminSettingsPanel />}
        {tab === 'usage' && <AdminUsagePanel />}
        {tab === 'feedback' && <AdminFeedbackPanel />}
        {tab === 'audit' && <AdminAuditPanel />}
        {tab === 'health' && <AdminHealthPanel />}
      </div>
    </div>
  )
}

function AdminOverviewPanel() {
  const [data, setData] = useState<AdminOverview | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [reload, setReload] = useState(0)

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    setError(null)
    api<AdminOverview>('/admin/overview')
      .then(({ data: overview }) => {
        if (!cancelled) setData(overview)
      })
      .catch((err) => {
        if (!cancelled) setError(errorMessage(err, 'Unable to load admin overview.'))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [reload])

  if (loading && !data) return <LoadingBlock label="Loading overview…" />
  if (error && !data) {
    return (
      <Alert kind="error" onRetry={() => setReload((value) => value + 1)}>
        {error}
      </Alert>
    )
  }
  if (!data) return null

  const maxDailyCalls = Math.max(1, ...data.daily_usage.map((day) => day.calls))

  return (
    <div className="stack-lg">
      {error && (
        <Alert kind="error" onRetry={() => setReload((value) => value + 1)}>
          {error}
        </Alert>
      )}

      <div className="stat-grid">
        <StatCard
          label="Users"
          value={formatNumber(data.users.total)}
          hint={`${formatNumber(data.users.active)} active · ${formatNumber(data.users.new_7d)} new in 7 days`}
          accent="primary"
        />
        <StatCard
          label="Translations"
          value={formatNumber(data.content.translations)}
          hint={`${formatNumber(data.content.translations_today)} today`}
        />
        <StatCard
          label="Documents"
          value={formatNumber(data.content.documents)}
          hint={`${formatNumber(data.content.documents_completed)} completed · ${formatNumber(data.content.documents_failed)} failed`}
        />
        <StatCard
          label="Images"
          value={formatNumber(data.content.images)}
          hint={`${formatNumber(data.content.voice_records)} voice records`}
        />
        <StatCard
          label="AI conversations"
          value={formatNumber(data.content.conversations)}
        />
        <StatCard
          label="Billable calls (7d)"
          value={formatNumber(data.usage.calls_7d)}
          hint={`${formatNumber(data.usage.failed_24h)} failed in 24h`}
          accent="success"
        />
        <StatCard
          label="Cost (30 days)"
          value={formatCost(data.usage.cost_30d)}
          hint={`${formatCost(data.usage.cost_today)} today`}
          accent="warning"
        />
        <StatCard
          label="New feedback"
          value={formatNumber(data.content.feedback_new)}
          hint={`${formatNumber(data.content.translations_7d)} translations in 7 days`}
          accent={data.content.feedback_new > 0 ? 'warning' : 'default'}
        />
      </div>

      <section className="card">
        <SectionHead title="Daily platform usage" description="API calls over the last 30 days." />
        <div className="bar-chart" aria-label="Daily usage chart">
          {data.daily_usage.map((day) => {
            const height = day.calls === 0 ? 2 : Math.max(4, Math.round((day.calls / maxDailyCalls) * 100))
            return (
              <div
                key={day.date}
                className="bar-column"
                title={`${day.date}: ${day.calls} calls, ${day.billable} billable, ${day.failed} failed, ${formatCost(day.cost_usd)}`}
              >
                <div className={`bar-fill ${day.failed > 0 && day.billable === 0 ? 'bar-failed' : ''}`} style={{ height: `${height}%` }} />
                <span className="bar-label">{day.date.slice(8)}</span>
              </div>
            )
          })}
        </div>
      </section>

      <div className="admin-grid-2">
        <section className="card">
          <SectionHead title="Feature usage" description="Today vs. the last 30 days." />
          {data.feature_usage_today.length === 0 && data.feature_usage_30d.length === 0 ? (
            <p className="muted">No usage recorded yet.</p>
          ) : (
            <div className="table-wrap">
              <table className="table">
                <thead>
                  <tr>
                    <th>Feature</th>
                    <th>Today calls</th>
                    <th>Today cost</th>
                    <th>30d calls</th>
                    <th>30d cost</th>
                  </tr>
                </thead>
                <tbody>
                  {Array.from(
                    new Map(
                      [...data.feature_usage_today, ...data.feature_usage_30d].map((row) => [row.feature, row.feature]),
                    ).values(),
                  ).map((feature) => {
                    const today = data.feature_usage_today.find((row) => row.feature === feature)
                    const month = data.feature_usage_30d.find((row) => row.feature === feature)
                    return (
                      <tr key={feature}>
                        <td>{titleCase(feature)}</td>
                        <td>{formatNumber(today?.calls ?? 0)}</td>
                        <td>{formatCost(today?.cost_usd ?? 0)}</td>
                        <td>{formatNumber(month?.calls ?? 0)}</td>
                        <td>{formatCost(month?.cost_usd ?? 0)}</td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>
          )}
        </section>

        <section className="card">
          <SectionHead title="AI providers" description="Current provider availability and priority." />
          <div className="stack">
            {(['openai', 'google'] as const).map((key) => {
              const provider = data.provider_status[key]
              return (
                <div key={key} className="provider-mini">
                  <div>
                    <strong>{provider.name}</strong>
                    <div className="muted small">
                      Key: {provider.api_key_masked ?? 'not configured'} ({provider.source})
                    </div>
                  </div>
                  <div className="row gap-xs wrap">
                    <StatusBadge status={provider.enabled ? 'enabled' : 'disabled'} />
                    <StatusBadge status={provider.configured ? 'configured' : 'inactive'} />
                  </div>
                </div>
              )
            })}
            <p className="muted small">
              Priority order: {data.provider_status.order.map(titleCase).join(' → ')}
            </p>
          </div>
        </section>
      </div>

      <div className="admin-grid-2">
        <section className="card">
          <SectionHead title="Provider usage (30d)" />
          {data.provider_breakdown.length === 0 ? (
            <p className="muted">No provider usage yet.</p>
          ) : (
            <div className="table-wrap">
              <table className="table">
                <thead>
                  <tr>
                    <th>Provider</th>
                    <th>Calls</th>
                    <th>Tokens in / out</th>
                    <th>Cost</th>
                  </tr>
                </thead>
                <tbody>
                  {data.provider_breakdown.map((row) => (
                    <tr key={row.provider}>
                      <td>{titleCase(row.provider)}</td>
                      <td>{formatNumber(row.calls)}</td>
                      <td>
                        {formatNumber(row.input_tokens)} / {formatNumber(row.output_tokens)}
                      </td>
                      <td>{formatCost(row.cost_usd)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>

        <section className="card">
          <SectionHead title="Recent admin activity" />
          {data.recent_audit.length === 0 ? (
            <p className="muted">No audit events yet.</p>
          ) : (
            <div className="stack">
              {data.recent_audit.slice(0, 8).map((event) => (
                <div key={event.id} className="audit-row">
                  <div>
                    <strong>{titleCase(event.action)}</strong>
                    <div className="muted small">
                      {event.user_name ?? 'System'}
                      {event.user_email ? ` · ${event.user_email}` : ''}
                    </div>
                  </div>
                  <span className="muted small">{formatDate(event.created_at)}</span>
                </div>
              ))}
            </div>
          )}
        </section>
      </div>
    </div>
  )
}

interface UserFormState {
  name: string
  email: string
  password: string
  role: 'user' | 'admin'
  is_active: boolean
  daily_quota: string
}

const EMPTY_USER_FORM: UserFormState = {
  name: '',
  email: '',
  password: '',
  role: 'user',
  is_active: true,
  daily_quota: '',
}

function AdminUsersPanel() {
  const [items, setItems] = useState<User[]>([])
  const [meta, setMeta] = useState<PaginationMeta>(EMPTY_META)
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [role, setRole] = useState('')
  const [status, setStatus] = useState('')
  const [reload, setReload] = useState(0)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [actionError, setActionError] = useState<string | null>(null)
  const [notice, setNotice] = useState<string | null>(null)

  const [formOpen, setFormOpen] = useState(false)
  const [editing, setEditing] = useState<User | null>(null)
  const [form, setForm] = useState<UserFormState>(EMPTY_USER_FORM)
  const [saving, setSaving] = useState(false)
  const [formError, setFormError] = useState<string | null>(null)

  useEffect(() => {
    const timer = window.setTimeout(() => {
      setDebouncedSearch(search.trim())
      setPage(1)
    }, 300)
    return () => window.clearTimeout(timer)
  }, [search])

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    setError(null)
    api<User[]>('/admin/users', {
      query: { page, search: debouncedSearch, role, status },
    })
      .then(({ data, meta: responseMeta }) => {
        if (cancelled) return
        setItems(data)
        setMeta(paginationFromMeta(responseMeta))
      })
      .catch((err) => {
        if (!cancelled) setError(errorMessage(err, 'Unable to load users.'))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [page, debouncedSearch, role, status, reload])

  const openCreate = () => {
    setEditing(null)
    setForm(EMPTY_USER_FORM)
    setFormError(null)
    setFormOpen(true)
  }

  const openEdit = (user: User) => {
    setEditing(user)
    setForm({
      name: user.name,
      email: user.email,
      password: '',
      role: user.role,
      is_active: user.is_active,
      daily_quota: user.daily_quota === null ? '' : String(user.daily_quota),
    })
    setFormError(null)
    setFormOpen(true)
  }

  const closeForm = () => {
    setFormOpen(false)
    setEditing(null)
    setForm(EMPTY_USER_FORM)
    setFormError(null)
  }

  const saveUser = async (event: FormEvent) => {
    event.preventDefault()
    setFormError(null)
    const body: Record<string, unknown> = {
      name: form.name.trim(),
      email: form.email.trim(),
      role: form.role,
      is_active: form.is_active,
      daily_quota: form.daily_quota.trim() === '' ? null : Number(form.daily_quota),
    }
    if (form.password.trim() || !editing) body.password = form.password
    setSaving(true)
    try {
      if (editing) {
        await api(`/admin/users/${editing.id}`, { method: 'PATCH', body })
        setNotice(`User ${form.email.trim()} updated.`)
      } else {
        await api('/admin/users', { method: 'POST', body })
        setNotice(`User ${form.email.trim()} created.`)
      }
      closeForm()
      setReload((value) => value + 1)
    } catch (err) {
      if (err instanceof ApiError) {
        const fields = err.fieldErrors()
        setFormError(
          Object.keys(fields).length ? `${err.message} ${Object.values(fields).join(' ')}` : err.message,
        )
      } else {
        setFormError(errorMessage(err, 'Unable to save user.'))
      }
    } finally {
      setSaving(false)
    }
  }

  const revokeTokens = async (user: User) => {
    if (!window.confirm(`Revoke all active sessions for ${user.email}?`)) return
    setActionError(null)
    setNotice(null)
    try {
      const result = await api(`/admin/users/${user.id}/revoke-tokens`, { method: 'POST' })
      setNotice(result.message ?? 'User sessions revoked.')
    } catch (err) {
      setActionError(errorMessage(err, 'Unable to revoke sessions.'))
    }
  }

  const deleteUser = async (user: User) => {
    if (
      !window.confirm(
        `Permanently delete ${user.email} and all associated data? This cannot be undone.`,
      )
    ) {
      return
    }
    setActionError(null)
    setNotice(null)
    try {
      const result = await api(`/admin/users/${user.id}`, { method: 'DELETE' })
      setNotice(result.message ?? 'User deleted.')
      setReload((value) => value + 1)
    } catch (err) {
      setActionError(errorMessage(err, 'Unable to delete user.'))
    }
  }

  return (
    <div className="stack">
      <SectionHead
        title="Users"
        description="Create, edit, deactivate or delete platform accounts."
        actions={
          <button type="button" className="btn btn-primary" onClick={openCreate}>
            <Plus size={16} /> New user
          </button>
        }
      />

      {notice && (
        <Alert kind="success">
          <Check size={14} /> {notice}
        </Alert>
      )}
      {actionError && <Alert kind="error">{actionError}</Alert>}

      {formOpen && (
        <form className="card form-card" onSubmit={saveUser}>
          <div className="card-head">
            <h2>{editing ? `Edit user: ${editing.email}` : 'Create user'}</h2>
            <button type="button" className="btn btn-ghost btn-sm" onClick={closeForm}>
              <X size={16} /> Cancel
            </button>
          </div>
          {formError && <Alert kind="error">{formError}</Alert>}
          <div className="form-grid-2">
            <div className="form-group">
              <label className="label" htmlFor="admin-user-name">
                Name
              </label>
              <input
                id="admin-user-name"
                className="input"
                value={form.name}
                onChange={(event) => setForm({ ...form, name: event.target.value })}
                required
                minLength={2}
              />
            </div>
            <div className="form-group">
              <label className="label" htmlFor="admin-user-email">
                Email
              </label>
              <input
                id="admin-user-email"
                type="email"
                className="input"
                value={form.email}
                onChange={(event) => setForm({ ...form, email: event.target.value })}
                required
              />
            </div>
            <div className="form-group">
              <label className="label" htmlFor="admin-user-password">
                {editing ? 'New password (optional)' : 'Password'}
              </label>
              <input
                id="admin-user-password"
                type="password"
                className="input"
                value={form.password}
                onChange={(event) => setForm({ ...form, password: event.target.value })}
                required={!editing}
                autoComplete="new-password"
                placeholder={editing ? 'Leave blank to keep current password' : 'At least 8 characters'}
              />
            </div>
            <div className="form-group">
              <label className="label" htmlFor="admin-user-role">
                Role
              </label>
              <select
                id="admin-user-role"
                className="input select"
                value={form.role}
                onChange={(event) =>
                  setForm({ ...form, role: event.target.value as 'user' | 'admin' })
                }
              >
                <option value="user">User</option>
                <option value="admin">Administrator</option>
              </select>
            </div>
            <div className="form-group">
              <label className="label" htmlFor="admin-user-quota">
                Daily translation quota override
              </label>
              <input
                id="admin-user-quota"
                type="number"
                min={0}
                max={100000}
                className="input"
                value={form.daily_quota}
                onChange={(event) => setForm({ ...form, daily_quota: event.target.value })}
                placeholder="Use plan default"
              />
            </div>
            <div className="form-group checkbox-field">
              <label className="checkbox">
                <input
                  type="checkbox"
                  checked={form.is_active}
                  onChange={(event) => setForm({ ...form, is_active: event.target.checked })}
                />
                <span>Account is active</span>
              </label>
            </div>
          </div>
          <div className="form-actions">
            <button type="submit" className="btn btn-primary" disabled={saving}>
              {saving ? <Spinner size={16} /> : <Save size={16} />}{' '}
              {editing ? 'Save changes' : 'Create user'}
            </button>
            <button type="button" className="btn btn-secondary" onClick={closeForm}>
              Cancel
            </button>
          </div>
        </form>
      )}

      <div className="filters card">
        <div className="search-field">
          <Search size={16} className="search-icon" />
          <input
            className="input"
            value={search}
            onChange={(event) => setSearch(event.target.value)}
            placeholder="Search name or email…"
            aria-label="Search users"
          />
        </div>
        <select
          className="input select"
          value={role}
          onChange={(event) => {
            setRole(event.target.value)
            setPage(1)
          }}
          aria-label="Filter by role"
        >
          <option value="">All roles</option>
          <option value="user">User</option>
          <option value="admin">Administrator</option>
        </select>
        <select
          className="input select"
          value={status}
          onChange={(event) => {
            setStatus(event.target.value)
            setPage(1)
          }}
          aria-label="Filter by status"
        >
          <option value="">All statuses</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
        </select>
      </div>

      {error && (
        <Alert kind="error" onRetry={() => setReload((value) => value + 1)}>
          {error}
        </Alert>
      )}

      <div className="card table-wrap">
        {loading && items.length === 0 ? (
          <LoadingBlock label="Loading users…" />
        ) : items.length === 0 ? (
          <EmptyState title="No users found" description="Try adjusting your filters." />
        ) : (
          <table className="table">
            <thead>
              <tr>
                <th>User</th>
                <th>Role</th>
                <th>Status</th>
                <th>Quota</th>
                <th>Translations</th>
                <th>Usage logs</th>
                <th>Created</th>
                <th className="text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              {items.map((user) => (
                <tr key={user.id}>
                  <td>
                    <strong>{user.name}</strong>
                    <div className="muted small">{user.email}</div>
                  </td>
                  <td>
                    <span className={`badge ${user.role === 'admin' ? 'badge-info' : 'badge-neutral'}`}>
                      {user.role === 'admin' ? 'Administrator' : 'User'}
                    </span>
                  </td>
                  <td>
                    <StatusBadge status={user.is_active ? 'active' : 'inactive'} />
                  </td>
                  <td>{user.daily_quota === null ? 'Plan default' : formatNumber(user.daily_quota)}</td>
                  <td>{formatNumber(user.translations_count ?? 0)}</td>
                  <td>{formatNumber(user.usage_logs_count ?? 0)}</td>
                  <td>{formatDate(user.created_at)}</td>
                  <td className="table-actions">
                    <button
                      type="button"
                      className="btn btn-ghost btn-sm"
                      onClick={() => openEdit(user)}
                    >
                      <Pencil size={14} /> Edit
                    </button>
                    <button
                      type="button"
                      className="btn btn-ghost btn-sm"
                      onClick={() => void revokeTokens(user)}
                    >
                      <Shield size={14} /> Revoke
                    </button>
                    <button
                      type="button"
                      className="btn btn-danger-ghost btn-sm"
                      onClick={() => void deleteUser(user)}
                    >
                      <Trash2 size={14} /> Delete
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
        <Pagination meta={meta} onPage={setPage} />
      </div>
    </div>
  )
}

interface LanguageFormState {
  code: string
  name: string
  native_name: string
  direction: 'ltr' | 'rtl'
  script: string
  flag_emoji: string
  is_active: boolean
  is_popular: boolean
  sort_order: string
}

const EMPTY_LANGUAGE_FORM: LanguageFormState = {
  code: '',
  name: '',
  native_name: '',
  direction: 'ltr',
  script: '',
  flag_emoji: '',
  is_active: true,
  is_popular: false,
  sort_order: '0',
}

function AdminLanguagesPanel() {
  const [items, setItems] = useState<Language[]>([])
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [reload, setReload] = useState(0)
  const [notice, setNotice] = useState<string | null>(null)
  const [actionError, setActionError] = useState<string | null>(null)

  const [formOpen, setFormOpen] = useState(false)
  const [editing, setEditing] = useState<Language | null>(null)
  const [form, setForm] = useState<LanguageFormState>(EMPTY_LANGUAGE_FORM)
  const [saving, setSaving] = useState(false)
  const [formError, setFormError] = useState<string | null>(null)

  useEffect(() => {
    const timer = window.setTimeout(() => setDebouncedSearch(search.trim()), 300)
    return () => window.clearTimeout(timer)
  }, [search])

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    setError(null)
    api<Language[]>('/admin/languages', { query: { search: debouncedSearch } })
      .then(({ data }) => {
        if (!cancelled) setItems(data)
      })
      .catch((err) => {
        if (!cancelled) setError(errorMessage(err, 'Unable to load languages.'))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [debouncedSearch, reload])

  const openCreate = () => {
    setEditing(null)
    setForm(EMPTY_LANGUAGE_FORM)
    setFormError(null)
    setFormOpen(true)
  }

  const openEdit = (language: Language) => {
    setEditing(language)
    setForm({
      code: language.code,
      name: language.name,
      native_name: language.native_name,
      direction: language.direction,
      script: language.script ?? '',
      flag_emoji: language.flag_emoji ?? '',
      is_active: language.is_active,
      is_popular: language.is_popular,
      sort_order: String(language.sort_order),
    })
    setFormError(null)
    setFormOpen(true)
  }

  const closeForm = () => {
    setFormOpen(false)
    setEditing(null)
    setForm(EMPTY_LANGUAGE_FORM)
    setFormError(null)
  }

  const saveLanguage = async (event: FormEvent) => {
    event.preventDefault()
    setFormError(null)
    const body = {
      code: form.code.trim(),
      name: form.name.trim(),
      native_name: form.native_name.trim(),
      direction: form.direction,
      script: form.script.trim() || null,
      flag_emoji: form.flag_emoji.trim() || null,
      is_active: form.is_active,
      is_popular: form.is_popular,
      sort_order: Number(form.sort_order) || 0,
    }
    setSaving(true)
    try {
      if (editing?.id) {
        await api(`/admin/languages/${editing.id}`, { method: 'PATCH', body })
        setNotice(`Language ${body.name} updated.`)
      } else {
        await api('/admin/languages', { method: 'POST', body })
        setNotice(`Language ${body.name} added.`)
      }
      closeForm()
      setReload((value) => value + 1)
    } catch (err) {
      if (err instanceof ApiError) {
        const fields = err.fieldErrors()
        setFormError(
          Object.keys(fields).length ? `${err.message} ${Object.values(fields).join(' ')}` : err.message,
        )
      } else {
        setFormError(errorMessage(err, 'Unable to save language.'))
      }
    } finally {
      setSaving(false)
    }
  }

  const toggleActive = async (language: Language) => {
    if (!language.id) return
    setActionError(null)
    setNotice(null)
    try {
      await api(`/admin/languages/${language.id}`, {
        method: 'PATCH',
        body: { is_active: !language.is_active },
      })
      setReload((value) => value + 1)
    } catch (err) {
      setActionError(errorMessage(err, 'Unable to update language.'))
    }
  }

  const deleteLanguage = async (language: Language) => {
    if (!language.id) return
    if (!window.confirm(`Delete language ${language.name} (${language.code})?`)) return
    setActionError(null)
    setNotice(null)
    try {
      await api(`/admin/languages/${language.id}`, { method: 'DELETE' })
      setNotice(`Language ${language.name} deleted.`)
      setReload((value) => value + 1)
    } catch (err) {
      setActionError(errorMessage(err, 'Unable to delete language.'))
    }
  }

  return (
    <div className="stack">
      <SectionHead
        title="Languages"
        description="Manage the languages offered across translation tools."
        actions={
          <button type="button" className="btn btn-primary" onClick={openCreate}>
            <Plus size={16} /> New language
          </button>
        }
      />

      {notice && (
        <Alert kind="success">
          <Check size={14} /> {notice}
        </Alert>
      )}
      {actionError && <Alert kind="error">{actionError}</Alert>}

      {formOpen && (
        <form className="card form-card" onSubmit={saveLanguage}>
          <div className="card-head">
            <h2>{editing ? `Edit language: ${editing.name}` : 'Add language'}</h2>
            <button type="button" className="btn btn-ghost btn-sm" onClick={closeForm}>
              <X size={16} /> Cancel
            </button>
          </div>
          {formError && <Alert kind="error">{formError}</Alert>}
          <div className="form-grid-3">
            <div className="form-group">
              <label className="label" htmlFor="lang-code">
                Code
              </label>
              <input
                id="lang-code"
                className="input"
                value={form.code}
                onChange={(event) => setForm({ ...form, code: event.target.value })}
                placeholder="e.g. km or zh-CN"
                required
              />
            </div>
            <div className="form-group">
              <label className="label" htmlFor="lang-name">
                English name
              </label>
              <input
                id="lang-name"
                className="input"
                value={form.name}
                onChange={(event) => setForm({ ...form, name: event.target.value })}
                required
              />
            </div>
            <div className="form-group">
              <label className="label" htmlFor="lang-native">
                Native name
              </label>
              <input
                id="lang-native"
                className="input"
                value={form.native_name}
                onChange={(event) => setForm({ ...form, native_name: event.target.value })}
                required
              />
            </div>
            <div className="form-group">
              <label className="label" htmlFor="lang-direction">
                Direction
              </label>
              <select
                id="lang-direction"
                className="input select"
                value={form.direction}
                onChange={(event) =>
                  setForm({ ...form, direction: event.target.value as 'ltr' | 'rtl' })
                }
              >
                <option value="ltr">Left to right</option>
                <option value="rtl">Right to left</option>
              </select>
            </div>
            <div className="form-group">
              <label className="label" htmlFor="lang-script">
                Script
              </label>
              <input
                id="lang-script"
                className="input"
                value={form.script}
                onChange={(event) => setForm({ ...form, script: event.target.value })}
                placeholder="e.g. Khmer"
              />
            </div>
            <div className="form-group">
              <label className="label" htmlFor="lang-flag">
                Flag emoji
              </label>
              <input
                id="lang-flag"
                className="input"
                value={form.flag_emoji}
                onChange={(event) => setForm({ ...form, flag_emoji: event.target.value })}
                placeholder="🇰🇭"
              />
            </div>
            <div className="form-group">
              <label className="label" htmlFor="lang-sort">
                Sort order
              </label>
              <input
                id="lang-sort"
                type="number"
                min={0}
                className="input"
                value={form.sort_order}
                onChange={(event) => setForm({ ...form, sort_order: event.target.value })}
              />
            </div>
          </div>
          <div className="checkbox-grid">
            <label className="checkbox">
              <input
                type="checkbox"
                checked={form.is_active}
                onChange={(event) => setForm({ ...form, is_active: event.target.checked })}
              />
              <span>Active</span>
            </label>
            <label className="checkbox">
              <input
                type="checkbox"
                checked={form.is_popular}
                onChange={(event) => setForm({ ...form, is_popular: event.target.checked })}
              />
              <span>Popular</span>
            </label>
          </div>
          <div className="form-actions">
            <button type="submit" className="btn btn-primary" disabled={saving}>
              {saving ? <Spinner size={16} /> : <Save size={16} />}{' '}
              {editing ? 'Save changes' : 'Add language'}
            </button>
            <button type="button" className="btn btn-secondary" onClick={closeForm}>
              Cancel
            </button>
          </div>
        </form>
      )}

      <div className="filters card">
        <div className="search-field">
          <Search size={16} className="search-icon" />
          <input
            className="input"
            value={search}
            onChange={(event) => setSearch(event.target.value)}
            placeholder="Search code, name or native name…"
            aria-label="Search languages"
          />
        </div>
      </div>

      {error && (
        <Alert kind="error" onRetry={() => setReload((value) => value + 1)}>
          {error}
        </Alert>
      )}

      <div className="card table-wrap">
        {loading && items.length === 0 ? (
          <LoadingBlock label="Loading languages…" />
        ) : items.length === 0 ? (
          <EmptyState title="No languages found" description="Add a language to get started." />
        ) : (
          <table className="table">
            <thead>
              <tr>
                <th>Language</th>
                <th>Code</th>
                <th>Direction</th>
                <th>Status</th>
                <th>Popular</th>
                <th>Order</th>
                <th className="text-right">Actions</th>
              </tr>
            </thead>
            <tbody>
              {items.map((language) => (
                <tr key={language.id ?? language.code}>
                  <td>
                    <strong>
                      {language.flag_emoji ? `${language.flag_emoji} ` : ''}
                      {language.name}
                    </strong>
                    <div className="muted small">
                      {language.native_name}
                      {language.script ? ` · ${language.script}` : ''}
                    </div>
                  </td>
                  <td>
                    <code>{language.code}</code>
                  </td>
                  <td>{language.direction.toUpperCase()}</td>
                  <td>
                    <StatusBadge status={language.is_active ? 'active' : 'inactive'} />
                  </td>
                  <td>{language.is_popular ? 'Yes' : 'No'}</td>
                  <td>{language.sort_order}</td>
                  <td className="table-actions">
                    <button
                      type="button"
                      className="btn btn-ghost btn-sm"
                      onClick={() => openEdit(language)}
                    >
                      <Pencil size={14} /> Edit
                    </button>
                    <button
                      type="button"
                      className="btn btn-ghost btn-sm"
                      onClick={() => void toggleActive(language)}
                    >
                      {language.is_active ? 'Deactivate' : 'Activate'}
                    </button>
                    <button
                      type="button"
                      className="btn btn-danger-ghost btn-sm"
                      onClick={() => void deleteLanguage(language)}
                    >
                      <Trash2 size={14} /> Delete
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </div>
    </div>
  )
}

function AdminProvidersPanel() {
  const [status, setStatus] = useState<ProviderStatus | null>(null)
  const [order, setOrder] = useState<string[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [reload, setReload] = useState(0)
  const [ordering, setOrdering] = useState(false)

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    setError(null)
    api<ProviderStatus>('/admin/providers')
      .then(({ data }) => {
        if (cancelled) return
        setStatus(data)
        setOrder(data.order)
      })
      .catch((err) => {
        if (!cancelled) setError(errorMessage(err, 'Unable to load providers.'))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [reload])

  const persistOrder = async (next: string[]) => {
    setOrdering(true)
    setError(null)
    try {
      const { data } = await api<ProviderStatus>('/admin/providers/order', {
        method: 'PUT',
        body: { order: next },
      })
      setStatus(data)
      setOrder(data.order)
    } catch (err) {
      setError(errorMessage(err, 'Unable to update provider order.'))
    } finally {
      setOrdering(false)
    }
  }

  const move = (index: number, direction: -1 | 1) => {
    const target = index + direction
    if (target < 0 || target >= order.length || ordering) return
    const next = [...order]
    ;[next[index], next[target]] = [next[target], next[index]]
    void persistOrder(next)
  }

  if (loading && !status) return <LoadingBlock label="Loading providers…" />
  if (error && !status) {
    return (
      <Alert kind="error" onRetry={() => setReload((value) => value + 1)}>
        {error}
      </Alert>
    )
  }
  if (!status) return null

  return (
    <div className="stack">
      <SectionHead
        title="AI providers"
        description="Configure API credentials, models and the translation failover order."
        actions={
          <button
            type="button"
            className="btn btn-secondary btn-sm"
            onClick={() => setReload((value) => value + 1)}
          >
            <RefreshCw size={14} /> Refresh
          </button>
        }
      />
      {error && <Alert kind="error">{error}</Alert>}

      <div className="card order-card">
        <div className="row gap-sm wrap">
          <Zap size={16} />
          <strong>Translation provider order</strong>
          <span className="muted small">Providers are tried in this order until one succeeds.</span>
        </div>
        <div className="order-list">
          {order.map((key, index) => {
            const info = key === 'local' ? status.local : key === 'openai' ? status.openai : key === 'google' ? status.google : null
            return (
              <div key={key} className="order-item">
                <span className="order-index">{index + 1}</span>
                <strong>{info?.name ?? titleCase(key)}</strong>
                <div className="row gap-xs">
                  <button
                    type="button"
                    className="btn btn-ghost btn-sm"
                    disabled={index === 0 || ordering}
                    onClick={() => move(index, -1)}
                    aria-label={`Move ${key} up`}
                  >
                    <ChevronUp size={15} />
                  </button>
                  <button
                    type="button"
                    className="btn btn-ghost btn-sm"
                    disabled={index === order.length - 1 || ordering}
                    onClick={() => move(index, 1)}
                    aria-label={`Move ${key} down`}
                  >
                    <ChevronDown size={15} />
                  </button>
                </div>
              </div>
            )
          })}
        </div>
      </div>

      <div className="stack">
        {order.map((key) => {
          const info = key === 'openai' ? status.openai : key === 'google' ? status.google : null
          if (!info) return null
          return (
            <ProviderCard
              key={`${key}-${JSON.stringify(info)}`}
              providerKey={key}
              info={info}
              onUpdated={setStatus}
            />
          )
        })}
      </div>
    </div>
  )
}

interface ProviderTestResult {
  provider: string
  connected: boolean
  message: string
  details: Record<string, unknown>
  duration_ms: number
}

function ProviderCard({
  providerKey,
  info,
  onUpdated,
}: {
  providerKey: string
  info: ProviderInfo
  onUpdated: (status: ProviderStatus) => void
}) {
  const [enabled, setEnabled] = useState(info.enabled)
  const [apiKey, setApiKey] = useState('')
  const [clearKey, setClearKey] = useState(false)
  const [fields, setFields] = useState<Record<string, string>>(() =>
    Object.fromEntries(Object.entries(info.fields).map(([key, value]) => [key, value ?? ''])),
  )
  const [saving, setSaving] = useState(false)
  const [testing, setTesting] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [notice, setNotice] = useState<string | null>(null)
  const [testResult, setTestResult] = useState<ProviderTestResult | null>(null)

  const save = async (event: FormEvent) => {
    event.preventDefault()
    setError(null)
    setNotice(null)
    setSaving(true)
    const body: Record<string, unknown> = {
      enabled,
      ...(providerKey !== 'local' ? { clear_api_key: clearKey } : {}),
    }
    if (apiKey.trim()) body.api_key = apiKey.trim()
    for (const [key, value] of Object.entries(fields)) {
      body[key] = value.trim() || null
    }
    try {
      const { data } = await api<ProviderStatus>(`/admin/providers/${providerKey}`, {
        method: 'PUT',
        body,
      })
      onUpdated(data)
      setNotice('Provider settings saved.')
    } catch (err) {
      if (err instanceof ApiError) {
        const details = err.fieldErrors()
        setError(
          Object.keys(details).length
            ? `${err.message} ${Object.values(details).join(' ')}`
            : err.message,
        )
      } else {
        setError(errorMessage(err, 'Unable to save provider settings.'))
      }
    } finally {
      setSaving(false)
    }
  }

  const test = async () => {
    setTesting(true)
    setError(null)
    setTestResult(null)
    try {
      const { data } = await api<ProviderTestResult>(`/admin/providers/${providerKey}/test`, {
        method: 'POST',
      })
      setTestResult(data)
    } catch (err) {
      setError(errorMessage(err, 'Connection test failed.'))
    } finally {
      setTesting(false)
    }
  }

  return (
    <form className="card form-card" onSubmit={save}>
      <div className="card-head">
        <div>
          <h2>{info.name}</h2>
          <p className="muted small">
            {providerKey === 'local'
              ? 'Keyless local engine · no API key required'
              : `Key: ${info.api_key_masked ?? 'not configured'}`}
            {' · '}Source: {info.source}
          </p>
        </div>
        <div className="row gap-xs wrap">
          <StatusBadge status={enabled ? 'enabled' : 'disabled'} />
          <StatusBadge status={info.configured ? 'configured' : 'inactive'} />
        </div>
      </div>

      {error && <Alert kind="error">{error}</Alert>}
      {notice && (
        <Alert kind="success">
          <Check size={14} /> {notice}
        </Alert>
      )}
      {testResult && (
        <Alert kind={testResult.connected ? 'success' : 'error'}>
          {testResult.message} ({testResult.duration_ms} ms)
          {testResult.details && Object.keys(testResult.details).length > 0 && (
            <div className="small">
              {Object.entries(testResult.details)
                .map(([key, value]) => `${titleCase(key)}: ${String(value)}`)
                .join(' · ')}
            </div>
          )}
        </Alert>
      )}

      <div className="provider-capabilities">
        {info.capabilities.map((capability) => (
          <span key={capability} className="badge badge-neutral">
            {titleCase(capability)}
          </span>
        ))}
      </div>

      <div className="form-grid-2">
        {providerKey !== 'local' && (
          <div className="form-group">
            <label className="label" htmlFor={`${providerKey}-api-key`}>
              API key
            </label>
            <input
              id={`${providerKey}-api-key`}
              type="password"
              className="input"
              value={apiKey}
              onChange={(event) => setApiKey(event.target.value)}
              placeholder={info.api_key_masked ? 'Enter a new key to replace the current one' : 'Enter API key'}
              autoComplete="off"
            />
            <span className="field-hint">
              Keys are stored securely and never returned in full.
            </span>
          </div>
        )}
        <div className="form-group checkbox-field">
          <label className="checkbox">
            <input
              type="checkbox"
              checked={enabled}
              onChange={(event) => setEnabled(event.target.checked)}
            />
            <span>Provider enabled</span>
          </label>
          {providerKey !== 'local' && (
            <label className="checkbox">
              <input
                type="checkbox"
                checked={clearKey}
                onChange={(event) => setClearKey(event.target.checked)}
              />
              <span>Remove stored database API key</span>
            </label>
          )}
        </div>

        {Object.entries(fields).map(([fieldKey, value]) => (
          <div className="form-group" key={fieldKey}>
            <label className="label" htmlFor={`${providerKey}-${fieldKey}`}>
              {fieldKey === 'url' ? 'Engine URL' : titleCase(fieldKey)}
            </label>
            <input
              id={`${providerKey}-${fieldKey}`}
              className="input"
              type={fieldKey === 'url' || fieldKey === 'base_url' || fieldKey === 'endpoint' ? 'url' : 'text'}
              value={value}
              onChange={(event) =>
                setFields((current) => ({ ...current, [fieldKey]: event.target.value }))
              }
              placeholder={fieldKey === 'url' || fieldKey === 'base_url' || fieldKey === 'endpoint' ? 'http://…' : ''}
            />
          </div>
        ))}
      </div>

      {providerKey === 'local' && info.models && Object.keys(info.models).length > 0 && (
        <div className="small muted">
          Loaded models: {Object.values(info.models).filter(Boolean).join(' · ')}
        </div>
      )}

      <div className="form-actions">
        <button type="submit" className="btn btn-primary" disabled={saving || testing}>
          {saving ? <Spinner size={16} /> : <Save size={16} />} Save provider
        </button>
        <button
          type="button"
          className="btn btn-secondary"
          onClick={() => void test()}
          disabled={testing || saving}
        >
          {testing ? <Spinner size={16} /> : <Play size={16} />} Test connection
        </button>
      </div>
    </form>
  )
}

function AdminSettingsPanel() {
  const [data, setData] = useState<AdminSettingsData | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [reload, setReload] = useState(0)
  const [saving, setSaving] = useState<string | null>(null)
  const [messages, setMessages] = useState<Record<string, string>>({})

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    setError(null)
    api<AdminSettingsData>('/admin/settings')
      .then(({ data: settings }) => {
        if (!cancelled) setData(settings)
      })
      .catch((err) => {
        if (!cancelled) setError(errorMessage(err, 'Unable to load settings.'))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [reload])

  const saveSection = async (section: 'features' | 'quotas' | 'retention' | 'security') => {
    if (!data) return
    setSaving(section)
    setError(null)
    setMessages((current) => ({ ...current, [section]: '' }))
    const bodyBySection: Record<string, Record<string, unknown>> = {
      features: { features: data.features },
      quotas: { quotas: data.quotas },
      retention: { retention: data.retention },
      security: { security: data.security },
    }
    try {
      const { data: response } = await api<Record<string, unknown>>(`/admin/settings/${section}`, {
        method: 'PUT',
        body: bodyBySection[section],
      })
      setData((current) => (current ? ({ ...current, ...response } as AdminSettingsData) : current))
      setMessages((current) => ({ ...current, [section]: 'Saved.' }))
    } catch (err) {
      setError(errorMessage(err, `Unable to save ${section} settings.`))
    } finally {
      setSaving(null)
    }
  }

  const setQuota = (plan: 'guest' | 'user', feature: string, raw: string) => {
    const parsed = Number(raw)
    const value = Number.isFinite(parsed) ? Math.max(0, Math.min(100000, Math.floor(parsed))) : 0
    setData((current) =>
      current
        ? {
            ...current,
            quotas: {
              ...current.quotas,
              [plan]: { ...current.quotas[plan], [feature]: value },
            },
          }
        : current,
    )
  }

  if (loading && !data) return <LoadingBlock label="Loading settings…" />
  if (error && !data) {
    return (
      <Alert kind="error" onRetry={() => setReload((value) => value + 1)}>
        {error}
      </Alert>
    )
  }
  if (!data) return null

  return (
    <div className="stack-lg">
      {error && <Alert kind="error">{error}</Alert>}

      <form
        className="card form-card"
        onSubmit={(event) => {
          event.preventDefault()
          void saveSection('features')
        }}
      >
        <div className="card-head">
          <h2>
            <Settings size={18} /> Platform features
          </h2>
          {messages.features && (
            <span className="save-note">
              <Check size={14} /> {messages.features}
            </span>
          )}
        </div>
        <div className="checkbox-grid">
          {data.feature_options.map((feature) => (
            <label className="checkbox" key={feature}>
              <input
                type="checkbox"
                checked={Boolean(data.features[feature])}
                onChange={(event) =>
                  setData({
                    ...data,
                    features: { ...data.features, [feature]: event.target.checked },
                  })
                }
              />
              <span>{titleCase(feature)}</span>
            </label>
          ))}
        </div>
        <div className="form-actions">
          <button type="submit" className="btn btn-primary" disabled={saving === 'features'}>
            {saving === 'features' ? <Spinner size={16} /> : <Save size={16} />} Save features
          </button>
        </div>
      </form>

      <form
        className="card form-card"
        onSubmit={(event) => {
          event.preventDefault()
          void saveSection('quotas')
        }}
      >
        <div className="card-head">
          <h2>Daily quotas</h2>
          {messages.quotas && (
            <span className="save-note">
              <Check size={14} /> {messages.quotas}
            </span>
          )}
        </div>
        <div className="table-wrap">
          <table className="table">
            <thead>
              <tr>
                <th>Feature</th>
                <th>Guest per day</th>
                <th>User per day</th>
              </tr>
            </thead>
            <tbody>
              {data.quota_features.map((feature) => (
                <tr key={feature}>
                  <td>{titleCase(feature)}</td>
                  {(['guest', 'user'] as const).map((plan) => (
                    <td key={plan}>
                      <input
                        type="number"
                        min={0}
                        max={100000}
                        className="input input-sm quota-input"
                        value={data.quotas[plan][feature] ?? ''}
                        onChange={(event) => setQuota(plan, feature, event.target.value)}
                        aria-label={`${titleCase(feature)} ${plan} quota`}
                      />
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <p className="field-hint">
          Use 0 to block a feature for that plan. Blank cells are not configured for that plan.
        </p>
        <div className="form-actions">
          <button type="submit" className="btn btn-primary" disabled={saving === 'quotas'}>
            {saving === 'quotas' ? <Spinner size={16} /> : <Save size={16} />} Save quotas
          </button>
        </div>
      </form>

      <div className="admin-grid-2">
        <form
          className="card form-card"
          onSubmit={(event) => {
            event.preventDefault()
            void saveSection('retention')
          }}
        >
          <div className="card-head">
            <h2>Data retention</h2>
            {messages.retention && (
              <span className="save-note">
                <Check size={14} /> {messages.retention}
              </span>
            )}
          </div>
          <div className="form-grid-2">
            {Object.entries(data.retention).map(([key, value]) => (
              <div className="form-group" key={key}>
                <label className="label" htmlFor={`retention-${key}`}>
                  {titleCase(key)}
                </label>
                <input
                  id={`retention-${key}`}
                  type="number"
                  min={0}
                  max={3650}
                  className="input"
                  value={value}
                  onChange={(event) =>
                    setData({
                      ...data,
                      retention: {
                        ...data.retention,
                        [key]: Math.max(0, Math.min(3650, Number(event.target.value) || 0)),
                      },
                    })
                  }
                />
                <span className="field-hint">Days (0 = keep forever)</span>
              </div>
            ))}
          </div>
          <div className="form-actions">
            <button type="submit" className="btn btn-primary" disabled={saving === 'retention'}>
              {saving === 'retention' ? <Spinner size={16} /> : <Save size={16} />} Save retention
            </button>
          </div>
        </form>

        <form
          className="card form-card"
          onSubmit={(event) => {
            event.preventDefault()
            void saveSection('security')
          }}
        >
          <div className="card-head">
            <h2>Security</h2>
            {messages.security && (
              <span className="save-note">
                <Check size={14} /> {messages.security}
              </span>
            )}
          </div>
          <div className="form-grid-2">
            <div className="form-group">
              <label className="label" htmlFor="security-scanner">
                Malware scanner
              </label>
              <select
                id="security-scanner"
                className="input select"
                value={data.security.malware_scanner}
                onChange={(event) =>
                  setData({
                    ...data,
                    security: { ...data.security, malware_scanner: event.target.value },
                  })
                }
              >
                <option value="builtin">Built-in</option>
                <option value="clamav">ClamAV</option>
                <option value="none">None</option>
              </select>
            </div>
            <div className="form-group">
              <label className="label" htmlFor="security-host">
                ClamAV host
              </label>
              <input
                id="security-host"
                className="input"
                value={data.security.clamav_host}
                onChange={(event) =>
                  setData({
                    ...data,
                    security: { ...data.security, clamav_host: event.target.value },
                  })
                }
              />
            </div>
            <div className="form-group">
              <label className="label" htmlFor="security-port">
                ClamAV port
              </label>
              <input
                id="security-port"
                type="number"
                min={1}
                max={65535}
                className="input"
                value={data.security.clamav_port}
                onChange={(event) =>
                  setData({
                    ...data,
                    security: {
                      ...data.security,
                      clamav_port: Number(event.target.value) || 3310,
                    },
                  })
                }
              />
            </div>
            <div className="form-group checkbox-field">
              <label className="checkbox">
                <input
                  type="checkbox"
                  checked={data.security.require_strong_passwords}
                  onChange={(event) =>
                    setData({
                      ...data,
                      security: {
                        ...data.security,
                        require_strong_passwords: event.target.checked,
                      },
                    })
                  }
                />
                <span>Require strong passwords</span>
              </label>
            </div>
          </div>
          <div className="form-actions">
            <button type="submit" className="btn btn-primary" disabled={saving === 'security'}>
              {saving === 'security' ? <Spinner size={16} /> : <Save size={16} />} Save security
            </button>
          </div>
        </form>
      </div>
    </div>
  )
}

interface UsageSummary {
  total: number
  success: number
  failed: number
  billable: number
  input_tokens: number
  output_tokens: number
  units: number
  cost_usd: number
}

interface UsageFeatureRow {
  feature: string
  calls: number
  cost_usd: number
  input_tokens: number
  output_tokens: number
}

const USAGE_FEATURES = [
  'text_translation',
  'voice_translation',
  'image_translation',
  'document_translation',
  'text_to_speech',
  'assistant',
]

interface UsageFilters {
  feature: string
  status: string
  provider: string
  billable: string
  from: string
  to: string
  search: string
}

const EMPTY_USAGE_FILTERS: UsageFilters = {
  feature: '',
  status: '',
  provider: '',
  billable: '',
  from: '',
  to: '',
  search: '',
}

function AdminUsagePanel() {
  const [items, setItems] = useState<UsageLog[]>([])
  const [meta, setMeta] = useState<PaginationMeta>(EMPTY_META)
  const [summary, setSummary] = useState<UsageSummary | null>(null)
  const [byFeature, setByFeature] = useState<UsageFeatureRow[]>([])
  const [filters, setFilters] = useState<UsageFilters>(EMPTY_USAGE_FILTERS)
  const [applied, setApplied] = useState<UsageFilters>(EMPTY_USAGE_FILTERS)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [reload, setReload] = useState(0)

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    setError(null)
    api<UsageLog[]>('/admin/usage', {
      query: {
        page,
        feature: applied.feature,
        status: applied.status,
        provider: applied.provider,
        billable: applied.billable,
        from: applied.from,
        to: applied.to,
        search: applied.search,
      },
    })
      .then(({ data, meta: responseMeta }) => {
        if (cancelled) return
        setItems(data)
        setMeta(paginationFromMeta(responseMeta))
        setSummary((responseMeta.summary as UsageSummary | undefined) ?? null)
        setByFeature((responseMeta.by_feature as UsageFeatureRow[] | undefined) ?? [])
      })
      .catch((err) => {
        if (!cancelled) setError(errorMessage(err, 'Unable to load usage logs.'))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [page, applied, reload])

  const applyFilters = (event: FormEvent) => {
    event.preventDefault()
    setApplied({ ...filters, search: filters.search.trim() })
    setPage(1)
  }

  const resetFilters = () => {
    setFilters(EMPTY_USAGE_FILTERS)
    setApplied(EMPTY_USAGE_FILTERS)
    setPage(1)
  }

  return (
    <div className="stack">
      <SectionHead
        title="Usage logs"
        description="Inspect API calls, token usage and estimated provider costs."
        actions={
          <button
            type="button"
            className="btn btn-secondary btn-sm"
            onClick={() => setReload((value) => value + 1)}
          >
            <RefreshCw size={14} /> Refresh
          </button>
        }
      />

      <form className="filters card" onSubmit={applyFilters}>
        <div className="search-field">
          <Search size={16} className="search-icon" />
          <input
            className="input"
            value={filters.search}
            onChange={(event) => setFilters({ ...filters, search: event.target.value })}
            placeholder="Search model, provider, IP or feature…"
            aria-label="Search usage logs"
          />
        </div>
        <select
          className="input select"
          value={filters.feature}
          onChange={(event) => setFilters({ ...filters, feature: event.target.value })}
          aria-label="Feature"
        >
          <option value="">All features</option>
          {USAGE_FEATURES.map((feature) => (
            <option key={feature} value={feature}>
              {titleCase(feature)}
            </option>
          ))}
        </select>
        <select
          className="input select"
          value={filters.status}
          onChange={(event) => setFilters({ ...filters, status: event.target.value })}
          aria-label="Status"
        >
          <option value="">All statuses</option>
          <option value="success">Success</option>
          <option value="failed">Failed</option>
        </select>
        <select
          className="input select"
          value={filters.provider}
          onChange={(event) => setFilters({ ...filters, provider: event.target.value })}
          aria-label="Provider"
        >
          <option value="">All providers</option>
          <option value="openai">OpenAI</option>
          <option value="google">Google</option>
        </select>
        <select
          className="input select"
          value={filters.billable}
          onChange={(event) => setFilters({ ...filters, billable: event.target.value })}
          aria-label="Billable"
        >
          <option value="">Billable or not</option>
          <option value="yes">Billable</option>
          <option value="no">Not billable</option>
        </select>
        <input
          type="date"
          className="input"
          value={filters.from}
          onChange={(event) => setFilters({ ...filters, from: event.target.value })}
          aria-label="From date"
        />
        <input
          type="date"
          className="input"
          value={filters.to}
          onChange={(event) => setFilters({ ...filters, to: event.target.value })}
          aria-label="To date"
        />
        <div className="row gap-xs">
          <button type="submit" className="btn btn-primary">
            Apply
          </button>
          <button type="button" className="btn btn-secondary" onClick={resetFilters}>
            Reset
          </button>
        </div>
      </form>

      {summary && (
        <div className="stat-grid stat-grid-compact">
          <StatCard label="Total calls" value={formatNumber(summary.total)} />
          <StatCard label="Successful" value={formatNumber(summary.success)} accent="success" />
          <StatCard label="Failed" value={formatNumber(summary.failed)} accent={summary.failed > 0 ? 'danger' : 'default'} />
          <StatCard label="Billable" value={formatNumber(summary.billable)} />
          <StatCard
            label="Tokens in / out"
            value={`${formatNumber(summary.input_tokens)} / ${formatNumber(summary.output_tokens)}`}
          />
          <StatCard label="Estimated cost" value={formatCost(summary.cost_usd)} accent="warning" />
        </div>
      )}

      {byFeature.length > 0 && (
        <div className="card">
          <SectionHead title="Breakdown by feature" />
          <div className="row gap-sm wrap">
            {byFeature.map((row) => (
              <div key={row.feature} className="feature-chip">
                <BarChart3 size={14} />
                <span>{titleCase(row.feature)}</span>
                <strong>{formatNumber(row.calls)} calls</strong>
                <span className="muted">{formatCost(row.cost_usd)}</span>
              </div>
            ))}
          </div>
        </div>
      )}

      {error && (
        <Alert kind="error" onRetry={() => setReload((value) => value + 1)}>
          {error}
        </Alert>
      )}

      <div className="card table-wrap">
        {loading && items.length === 0 ? (
          <LoadingBlock label="Loading usage logs…" />
        ) : items.length === 0 ? (
          <EmptyState title="No usage logs found" description="Try widening the filters or date range." />
        ) : (
          <table className="table">
            <thead>
              <tr>
                <th>Time</th>
                <th>User</th>
                <th>Feature</th>
                <th>Provider / model</th>
                <th>Status</th>
                <th>Billable</th>
                <th>Tokens / units</th>
                <th>Cost</th>
                <th>Duration</th>
              </tr>
            </thead>
            <tbody>
              {items.map((log) => (
                <tr key={log.id}>
                  <td className="nowrap">{formatDate(log.created_at)}</td>
                  <td>
                    {log.user_name ?? 'Guest'}
                    {log.user_email && <div className="muted small">{log.user_email}</div>}
                    {log.ip_address && <div className="muted small">{log.ip_address}</div>}
                  </td>
                  <td>{titleCase(log.feature)}</td>
                  <td>
                    {log.provider ?? '—'}
                    {log.model && <div className="muted small">{log.model}</div>}
                  </td>
                  <td>
                    <StatusBadge status={log.status} />
                    {log.error_code && <div className="muted small">{log.error_code}</div>}
                  </td>
                  <td>{log.billable ? 'Yes' : 'No'}</td>
                  <td>
                    {log.input_tokens !== null || log.output_tokens !== null
                      ? `${formatNumber(log.input_tokens)} / ${formatNumber(log.output_tokens)}`
                      : log.units !== null
                        ? `${formatNumber(log.units)} units`
                        : '—'}
                  </td>
                  <td>{formatCost(log.cost_usd)}</td>
                  <td>{formatNumber(log.duration_ms)} ms</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
        <Pagination meta={meta} onPage={setPage} />
      </div>
    </div>
  )
}

const FEEDBACK_STATUSES = ['new', 'reviewing', 'resolved', 'archived']
const FEEDBACK_CATEGORIES = ['bug', 'feature', 'translation_quality', 'performance', 'other']

function AdminFeedbackPanel() {
  const [items, setItems] = useState<Feedback[]>([])
  const [meta, setMeta] = useState<PaginationMeta>(EMPTY_META)
  const [page, setPage] = useState(1)
  const [status, setStatus] = useState('')
  const [category, setCategory] = useState('')
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [reload, setReload] = useState(0)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    const timer = window.setTimeout(() => {
      setDebouncedSearch(search.trim())
      setPage(1)
    }, 300)
    return () => window.clearTimeout(timer)
  }, [search])

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    setError(null)
    api<Feedback[]>('/admin/feedback', {
      query: { page, status, category, search: debouncedSearch },
    })
      .then(({ data, meta: responseMeta }) => {
        if (cancelled) return
        setItems(data)
        setMeta(paginationFromMeta(responseMeta))
      })
      .catch((err) => {
        if (!cancelled) setError(errorMessage(err, 'Unable to load feedback.'))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [page, status, category, debouncedSearch, reload])

  return (
    <div className="stack">
      <SectionHead
        title="Feedback inbox"
        description="Review, respond to and triage feedback submitted by users."
      />

      <div className="filters card">
        <div className="search-field">
          <Search size={16} className="search-icon" />
          <input
            className="input"
            value={search}
            onChange={(event) => setSearch(event.target.value)}
            placeholder="Search subject, message or email…"
            aria-label="Search feedback"
          />
        </div>
        <select
          className="input select"
          value={status}
          onChange={(event) => {
            setStatus(event.target.value)
            setPage(1)
          }}
          aria-label="Filter by status"
        >
          <option value="">All statuses</option>
          {FEEDBACK_STATUSES.map((item) => (
            <option key={item} value={item}>
              {titleCase(item)}
            </option>
          ))}
        </select>
        <select
          className="input select"
          value={category}
          onChange={(event) => {
            setCategory(event.target.value)
            setPage(1)
          }}
          aria-label="Filter by category"
        >
          <option value="">All categories</option>
          {FEEDBACK_CATEGORIES.map((item) => (
            <option key={item} value={item}>
              {titleCase(item)}
            </option>
          ))}
        </select>
      </div>

      {error && (
        <Alert kind="error" onRetry={() => setReload((value) => value + 1)}>
          {error}
        </Alert>
      )}

      {loading && items.length === 0 ? (
        <LoadingBlock label="Loading feedback…" />
      ) : items.length === 0 ? (
        <EmptyState title="No feedback found" description="There are no submissions matching your filters." />
      ) : (
        <div className="stack">
          {items.map((item) => (
            <AdminFeedbackItem
              key={`${item.id}-${item.status}-${item.admin_note ?? ''}`}
              item={item}
              onChanged={() => setReload((value) => value + 1)}
            />
          ))}
          <Pagination meta={meta} onPage={setPage} />
        </div>
      )}
    </div>
  )
}

function AdminFeedbackItem({ item, onChanged }: { item: Feedback; onChanged: () => void }) {
  const [status, setStatus] = useState(item.status)
  const [note, setNote] = useState(item.admin_note ?? '')
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const save = async () => {
    setSaving(true)
    setError(null)
    try {
      await api(`/admin/feedback/${item.id}`, {
        method: 'PATCH',
        body: { status, admin_note: note.trim() || null },
      })
      onChanged()
    } catch (err) {
      setError(errorMessage(err, 'Unable to update feedback.'))
    } finally {
      setSaving(false)
    }
  }

  const remove = async () => {
    if (!window.confirm(`Delete feedback "${item.subject}"?`)) return
    setSaving(true)
    setError(null)
    try {
      await api(`/admin/feedback/${item.id}`, { method: 'DELETE' })
      onChanged()
    } catch (err) {
      setError(errorMessage(err, 'Unable to delete feedback.'))
      setSaving(false)
    }
  }

  return (
    <article className="card admin-feedback-card">
      <div className="card-head">
        <div className="row gap-sm wrap">
          <strong>{item.subject}</strong>
          <StatusBadge status={item.status} />
          <span className="badge badge-neutral">{titleCase(item.category)}</span>
          {item.rating !== null && (
            <span className="badge badge-warning">
              {'★'.repeat(item.rating)}
              {'☆'.repeat(5 - item.rating)}
            </span>
          )}
        </div>
        <span className="muted small">{formatDate(item.created_at)}</span>
      </div>

      {error && <Alert kind="error">{error}</Alert>}

      <p className="pre-line">{item.message}</p>
      <div className="muted small">
        From: {item.user_name ?? item.email ?? 'Guest'}
        {item.user_email ? ` (${item.user_email})` : ''}
        {item.email && item.email !== item.user_email ? ` · ${item.email}` : ''}
        {item.page_url ? ` · ${item.page_url}` : ''}
      </div>

      <div className="admin-feedback-controls">
        <div className="form-group">
          <label className="label" htmlFor={`feedback-status-${item.id}`}>
            Status
          </label>
          <select
            id={`feedback-status-${item.id}`}
            className="input select"
            value={status}
            onChange={(event) => setStatus(event.target.value)}
          >
            {FEEDBACK_STATUSES.map((value) => (
              <option key={value} value={value}>
                {titleCase(value)}
              </option>
            ))}
          </select>
        </div>
        <div className="form-group">
          <label className="label" htmlFor={`feedback-note-${item.id}`}>
            Admin note
          </label>
          <textarea
            id={`feedback-note-${item.id}`}
            className="textarea"
            rows={2}
            value={note}
            onChange={(event) => setNote(event.target.value)}
            placeholder="Optional internal response or note…"
          />
        </div>
        <div className="form-actions">
          <button type="button" className="btn btn-primary btn-sm" disabled={saving} onClick={() => void save()}>
            {saving ? <Spinner size={14} /> : <Save size={14} />} Save
          </button>
          <button
            type="button"
            className="btn btn-danger-ghost btn-sm"
            disabled={saving}
            onClick={() => void remove()}
          >
            <Trash2 size={14} /> Delete
          </button>
        </div>
      </div>
    </article>
  )
}

interface AuditFilters {
  action: string
  from: string
  to: string
  userId: string
}

const EMPTY_AUDIT_FILTERS: AuditFilters = { action: '', from: '', to: '', userId: '' }

function AdminAuditPanel() {
  const [items, setItems] = useState<AuditLog[]>([])
  const [meta, setMeta] = useState<PaginationMeta>(EMPTY_META)
  const [filters, setFilters] = useState<AuditFilters>(EMPTY_AUDIT_FILTERS)
  const [applied, setApplied] = useState<AuditFilters>(EMPTY_AUDIT_FILTERS)
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [reload, setReload] = useState(0)

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    setError(null)
    api<AuditLog[]>('/admin/audit-logs', {
      query: {
        page,
        action: applied.action,
        from: applied.from,
        to: applied.to,
        user_id: applied.userId,
      },
    })
      .then(({ data, meta: responseMeta }) => {
        if (cancelled) return
        setItems(data)
        setMeta(paginationFromMeta(responseMeta))
      })
      .catch((err) => {
        if (!cancelled) setError(errorMessage(err, 'Unable to load audit logs.'))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [page, applied, reload])

  const apply = (event: FormEvent) => {
    event.preventDefault()
    setApplied({ ...filters, action: filters.action.trim(), userId: filters.userId.trim() })
    setPage(1)
  }

  const reset = () => {
    setFilters(EMPTY_AUDIT_FILTERS)
    setApplied(EMPTY_AUDIT_FILTERS)
    setPage(1)
  }

  return (
    <div className="stack">
      <SectionHead
        title="Audit logs"
        description="Immutable trail of administrative and account actions."
        actions={
          <button
            type="button"
            className="btn btn-secondary btn-sm"
            onClick={() => setReload((value) => value + 1)}
          >
            <RefreshCw size={14} /> Refresh
          </button>
        }
      />

      <form className="filters card" onSubmit={apply}>
        <div className="search-field">
          <Search size={16} className="search-icon" />
          <input
            className="input"
            value={filters.action}
            onChange={(event) => setFilters({ ...filters, action: event.target.value })}
            placeholder="Filter by action (e.g. admin.user)"
            aria-label="Filter by action"
          />
        </div>
        <input
          type="number"
          min={1}
          className="input"
          value={filters.userId}
          onChange={(event) => setFilters({ ...filters, userId: event.target.value })}
          placeholder="User ID"
          aria-label="Filter by user ID"
        />
        <input
          type="date"
          className="input"
          value={filters.from}
          onChange={(event) => setFilters({ ...filters, from: event.target.value })}
          aria-label="From date"
        />
        <input
          type="date"
          className="input"
          value={filters.to}
          onChange={(event) => setFilters({ ...filters, to: event.target.value })}
          aria-label="To date"
        />
        <div className="row gap-xs">
          <button type="submit" className="btn btn-primary">
            Apply
          </button>
          <button type="button" className="btn btn-secondary" onClick={reset}>
            Reset
          </button>
        </div>
      </form>

      {error && (
        <Alert kind="error" onRetry={() => setReload((value) => value + 1)}>
          {error}
        </Alert>
      )}

      <div className="card table-wrap">
        {loading && items.length === 0 ? (
          <LoadingBlock label="Loading audit logs…" />
        ) : items.length === 0 ? (
          <EmptyState title="No audit events found" description="Try adjusting the filters." />
        ) : (
          <table className="table">
            <thead>
              <tr>
                <th>Time</th>
                <th>User</th>
                <th>Action</th>
                <th>Target</th>
                <th>IP</th>
                <th>Metadata</th>
              </tr>
            </thead>
            <tbody>
              {items.map((log) => (
                <tr key={log.id}>
                  <td className="nowrap">{formatDate(log.created_at)}</td>
                  <td>
                    {log.user_name ?? 'System'}
                    {log.user_email && <div className="muted small">{log.user_email}</div>}
                  </td>
                  <td>
                    <code>{log.action}</code>
                  </td>
                  <td>
                    {log.auditable_type ? (
                      <>
                        {log.auditable_type.split('\\').pop()}
                        {log.auditable_id ? ` #${log.auditable_id}` : ''}
                      </>
                    ) : (
                      '—'
                    )}
                  </td>
                  <td>{log.ip_address ?? '—'}</td>
                  <td>
                    {log.metadata && Object.keys(log.metadata).length > 0 ? (
                      <details>
                        <summary>View</summary>
                        <pre className="json-block">{JSON.stringify(log.metadata, null, 2)}</pre>
                      </details>
                    ) : (
                      '—'
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
        <Pagination meta={meta} onPage={setPage} />
      </div>
    </div>
  )
}

function formatCheckValue(value: unknown): string {
  if (value === null || value === undefined) return '—'
  if (typeof value === 'boolean') return value ? 'Yes' : 'No'
  if (Array.isArray(value)) {
    const parts = value.map((entry) =>
      typeof entry === 'object' && entry !== null ? JSON.stringify(entry) : String(entry),
    )
    return parts.length > 0 ? parts.join(', ') : '—'
  }
  if (typeof value === 'object') return JSON.stringify(value)
  return String(value)
}

function AdminHealthPanel() {
  const [data, setData] = useState<AdminHealth | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [reload, setReload] = useState(0)

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    setError(null)
    api<AdminHealth>('/admin/health')
      .then(({ data: health }) => {
        if (!cancelled) setData(health)
      })
      .catch((err) => {
        if (!cancelled) setError(errorMessage(err, 'Unable to load system health.'))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [reload])

  return (
    <div className="stack">
      <SectionHead
        title="System health"
        description="Runtime diagnostics for database, cache, storage, queue and AI providers."
        actions={
          <button
            type="button"
            className="btn btn-secondary btn-sm"
            onClick={() => setReload((value) => value + 1)}
            disabled={loading}
          >
            {loading ? <Spinner size={14} /> : <RefreshCw size={14} />} Re-check
          </button>
        }
      />

      {error && (
        <Alert kind="error" onRetry={() => setReload((value) => value + 1)}>
          {error}
        </Alert>
      )}

      {loading && !data ? (
        <LoadingBlock label="Running health checks…" />
      ) : data ? (
        <>
          <div className="card health-summary">
            <div className="row gap-sm wrap">
              <HeartPulse size={20} />
              <strong>Overall status</strong>
              <StatusBadge status={data.status} />
              <span className="muted small">Checked {formatDate(data.time)}</span>
            </div>
          </div>

          <div className="health-grid">
            {Object.entries(data.checks).map(([key, value]) => {
              const objectValue =
                value && typeof value === 'object' && !Array.isArray(value)
                  ? (value as Record<string, unknown>)
                  : null
              const ok = objectValue && typeof objectValue.ok === 'boolean' ? objectValue.ok : null
              return (
                <section key={key} className="card health-card">
                  <div className="card-head">
                    <h3 className="row gap-xs">
                      {key === 'runtime' ? <Activity size={16} /> : null}
                      {key === 'providers' ? <Zap size={16} /> : null}
                      {key === 'security' ? <Shield size={16} /> : null}
                      {key === 'documents' ? <Globe size={16} /> : null}
                      {titleCase(key)}
                    </h3>
                    {ok !== null && <StatusBadge status={ok ? 'ok' : 'degraded'} />}
                  </div>
                  {objectValue ? (
                    <dl className="kv-list">
                      {Object.entries(objectValue).map(([field, fieldValue]) => (
                        <div className="kv-row" key={field}>
                          <dt>{titleCase(field)}</dt>
                          <dd>{formatCheckValue(fieldValue)}</dd>
                        </div>
                      ))}
                    </dl>
                  ) : (
                    <p>{formatCheckValue(value)}</p>
                  )}
                </section>
              )
            })}
          </div>
        </>
      ) : null}
    </div>
  )
}
