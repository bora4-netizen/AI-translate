import type { ReactNode } from 'react'
import { AlertCircle, CheckCircle2, ChevronLeft, ChevronRight, Info, Loader2, RefreshCw } from 'lucide-react'
import type { PaginationMeta } from '../types'

export function Spinner({ size = 18 }: { size?: number }) {
  return <Loader2 size={size} className="spin" aria-hidden="true" />
}

export function LoadingBlock({ label = 'Loading…' }: { label?: string }) {
  return (
    <div className="loading-block">
      <Spinner size={22} />
      <span>{label}</span>
    </div>
  )
}

type AlertKind = 'error' | 'success' | 'info' | 'warning'

export function Alert({
  kind = 'info',
  children,
  onRetry,
}: {
  kind?: AlertKind
  children: ReactNode
  onRetry?: () => void
}) {
  const Icon = kind === 'success' ? CheckCircle2 : kind === 'info' ? Info : AlertCircle
  return (
    <div className={`banner banner-${kind}`} role={kind === 'error' ? 'alert' : 'status'}>
      <Icon size={18} className="banner-icon" aria-hidden="true" />
      <div className="banner-body">{children}</div>
      {onRetry && (
        <button type="button" className="btn btn-ghost btn-sm" onClick={onRetry}>
          <RefreshCw size={14} /> Retry
        </button>
      )}
    </div>
  )
}

export function PageHeader({
  title,
  subtitle,
  actions,
}: {
  title: string
  subtitle?: ReactNode
  actions?: ReactNode
}) {
  return (
    <div className="page-header">
      <div>
        <h1 className="page-title">{title}</h1>
        {subtitle && <p className="page-subtitle">{subtitle}</p>}
      </div>
      {actions && <div className="page-actions">{actions}</div>}
    </div>
  )
}

export function EmptyState({
  title,
  description,
  action,
}: {
  title: string
  description?: string
  action?: ReactNode
}) {
  return (
    <div className="empty-state">
      <h3>{title}</h3>
      {description && <p>{description}</p>}
      {action && <div className="empty-action">{action}</div>}
    </div>
  )
}

export function Pagination({
  meta,
  onPage,
}: {
  meta: PaginationMeta
  onPage: (page: number) => void
}) {
  if (meta.last_page <= 1) return null
  return (
    <div className="pagination">
      <button
        type="button"
        className="btn btn-secondary btn-sm"
        disabled={meta.current_page <= 1}
        onClick={() => onPage(meta.current_page - 1)}
      >
        <ChevronLeft size={15} /> Prev
      </button>
      <span className="pagination-info">
        Page {meta.current_page} of {meta.last_page} · {meta.total.toLocaleString()} total
      </span>
      <button
        type="button"
        className="btn btn-secondary btn-sm"
        disabled={meta.current_page >= meta.last_page}
        onClick={() => onPage(meta.current_page + 1)}
      >
        Next <ChevronRight size={15} />
      </button>
    </div>
  )
}

export function StatCard({
  label,
  value,
  hint,
  accent = 'default',
}: {
  label: string
  value: ReactNode
  hint?: ReactNode
  accent?: 'default' | 'primary' | 'success' | 'warning' | 'danger'
}) {
  return (
    <div className={`stat-card stat-${accent}`}>
      <span className="stat-label">{label}</span>
      <strong className="stat-value">{value}</strong>
      {hint && <span className="stat-hint">{hint}</span>}
    </div>
  )
}

export function StatusBadge({ status }: { status: string }) {
  const normalized = status.toLowerCase()
  let tone = 'neutral'
  if (['success', 'completed', 'ok', 'active', 'resolved', 'connected'].includes(normalized)) tone = 'success'
  else if (['queued', 'processing', 'pending', 'reviewing', 'degraded', 'new'].includes(normalized)) tone = 'warning'
  else if (['failed', 'error', 'inactive', 'disabled', 'archived'].includes(normalized)) tone = 'danger'
  else if (['enabled', 'configured'].includes(normalized)) tone = 'info'
  return <span className={`badge badge-${tone}`}>{status}</span>
}

export function Tabs({
  tabs,
  active,
  onChange,
}: {
  tabs: Array<{ id: string; label: string }>
  active: string
  onChange: (id: string) => void
}) {
  return (
    <div className="tabs" role="tablist">
      {tabs.map((tab) => (
        <button
          key={tab.id}
          type="button"
          role="tab"
          aria-selected={active === tab.id}
          className={`tab ${active === tab.id ? 'active' : ''}`}
          onClick={() => onChange(tab.id)}
        >
          {tab.label}
        </button>
      ))}
    </div>
  )
}

export function QuotaBar({ used, limit, label }: { used: number; limit: number; label?: string }) {
  const pct = limit > 0 ? Math.min(100, Math.round((used / limit) * 100)) : 0
  const tone = pct >= 100 ? 'danger' : pct >= 75 ? 'warning' : 'primary'
  return (
    <div className="quota">
      {label && (
        <div className="quota-head">
          <span>{label}</span>
          <span>
            {used} / {limit}
          </span>
        </div>
      )}
      <div className="quota-track">
        <div className={`quota-fill quota-${tone}`} style={{ width: `${pct}%` }} />
      </div>
    </div>
  )
}
