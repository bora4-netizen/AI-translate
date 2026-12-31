import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  Activity,
  FileText,
  Image as ImageIcon,
  Languages,
  MessageSquare,
  Mic,
  RefreshCw,
  Star,
} from 'lucide-react'
import { api, errorMessage } from '../api'
import { Alert, LoadingBlock, PageHeader, QuotaBar, StatCard, StatusBadge } from '../components/ui'
import { useAuth } from '../context/AuthContext'
import { formatCost, formatDate, formatNumber } from '../utils'
import type { DashboardData } from '../types'

export default function DashboardPage() {
  const { user } = useAuth()
  const [data, setData] = useState<DashboardData | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [reloadKey, setReloadKey] = useState(0)

  const load = useCallback(async () => {
    setLoading(true)
    setError(null)
    try {
      const { data: payload } = await api<DashboardData>('/dashboard')
      setData(payload)
    } catch (err) {
      setError(errorMessage(err, 'Unable to load your dashboard.'))
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    void load()
  }, [load, reloadKey])

  const maxDaily = data
    ? Math.max(1, ...data.daily_usage.map((day) => day.calls))
    : 1

  return (
    <div className="container page">
      <PageHeader
        title={`Welcome back, ${user?.name?.split(' ')[0] ?? 'there'}`}
        subtitle="A quick overview of your translation activity and daily quotas."
        actions={
          <>
            <Link to="/translate" className="btn btn-primary">
              <Languages size={16} /> New translation
            </Link>
            <button
              type="button"
              className="btn btn-secondary"
              onClick={() => setReloadKey((value) => value + 1)}
              disabled={loading}
            >
              <RefreshCw size={16} className={loading ? 'spin' : ''} /> Refresh
            </button>
          </>
        }
      />

      {error && (
        <Alert kind="error" onRetry={() => setReloadKey((value) => value + 1)}>
          {error}
        </Alert>
      )}

      {loading && !data ? (
        <LoadingBlock label="Loading dashboard…" />
      ) : data ? (
        <>
          <div className="stat-grid">
            <StatCard
              label="Translations"
              value={formatNumber(data.totals.translations)}
              hint={`${formatNumber(data.totals.words_translated)} words translated`}
              accent="primary"
            />
            <StatCard
              label="Favorites"
              value={formatNumber(data.totals.favorites)}
              hint="Saved phrases"
              accent="default"
            />
            <StatCard
              label="Documents"
              value={formatNumber(data.totals.documents)}
              hint={`${formatNumber(data.totals.images)} images`}
              accent="default"
            />
            <StatCard
              label="AI conversations"
              value={formatNumber(data.totals.conversations)}
              hint={`${formatNumber(data.totals.voice_sessions)} voice sessions`}
              accent="default"
            />
            <StatCard
              label="Calls today"
              value={formatNumber(data.billable_calls_today)}
              hint={`Quota resets ${formatDate(data.quota_resets_at)}`}
              accent="success"
            />
            <StatCard
              label="Characters translated"
              value={formatNumber(data.totals.characters_translated)}
              hint="All-time total"
              accent="default"
            />
          </div>

          <div className="dashboard-grid">
            <section className="card">
              <div className="card-head">
                <h2>
                  <Activity size={18} /> Daily usage
                </h2>
                <span className="muted small">Last 14 days</span>
              </div>
              <div className="chart">
                {data.daily_usage.map((day) => (
                  <div className="chart-column" key={day.date} title={`${day.date}: ${day.calls} calls`}>
                    <div className="chart-bar-track">
                      <div
                        className="chart-bar"
                        style={{ height: `${Math.max(day.calls > 0 ? 6 : 2, (day.calls / maxDaily) * 100)}%` }}
                      />
                    </div>
                    <span className="chart-label">{day.date.slice(8)}</span>
                  </div>
                ))}
              </div>
              {data.daily_usage.every((day) => day.calls === 0) && (
                <p className="muted small chart-empty">
                  No activity yet. Translate something to see usage here.
                </p>
              )}
            </section>

            <section className="card">
              <div className="card-head">
                <h2>Daily quotas</h2>
                <span className="muted small">Resets daily</span>
              </div>
              <div className="quota-list">
                {Object.entries(data.quota).map(([feature, quota]) => (
                  <QuotaBar
                    key={feature}
                    used={quota.used}
                    limit={quota.limit}
                    label={feature.replace(/_/g, ' ')}
                  />
                ))}
              </div>
            </section>
          </div>

          <div className="dashboard-grid">
            <section className="card">
              <div className="card-head">
                <h2>
                  <Languages size={18} /> Recent translations
                </h2>
                <Link to="/history" className="btn btn-ghost btn-sm">
                  View all
                </Link>
              </div>
              {data.recent_translations.length === 0 ? (
                <p className="muted">No translations yet.</p>
              ) : (
                <div className="list">
                  {data.recent_translations.map((translation) => (
                    <div className="list-row" key={translation.id}>
                      <div className="list-main">
                        <div className="list-title-row">
                          <span className="lang-tag">{translation.source_language}</span>
                          <span className="muted small">→</span>
                          <span className="lang-tag">{translation.target_language}</span>
                          {translation.is_favorite && (
                            <Star size={14} className="star-active" fill="currentColor" />
                          )}
                        </div>
                        <p className="list-text">{translation.source_text}</p>
                        <p className="list-text muted">{translation.translated_text}</p>
                      </div>
                      <span className="muted small nowrap">{formatDate(translation.created_at)}</span>
                    </div>
                  ))}
                </div>
              )}
            </section>

            <section className="card">
              <div className="card-head">
                <h2>
                  <Activity size={18} /> Usage by feature
                </h2>
                <span className="muted small">Last 30 days</span>
              </div>
              {data.usage_by_feature.length === 0 ? (
                <p className="muted">No billable usage recorded yet.</p>
              ) : (
                <div className="table-wrap">
                  <table className="table">
                    <thead>
                      <tr>
                        <th>Feature</th>
                        <th>Calls</th>
                        <th>Cost</th>
                      </tr>
                    </thead>
                    <tbody>
                      {data.usage_by_feature.map((row) => (
                        <tr key={row.feature}>
                          <td>{row.feature.replace(/_/g, ' ')}</td>
                          <td>{formatNumber(row.calls)}</td>
                          <td>{formatCost(row.cost_usd)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </section>
          </div>

          <div className="dashboard-grid">
            <section className="card">
              <div className="card-head">
                <h2>
                  <FileText size={18} /> Recent documents
                </h2>
                <Link to="/documents" className="btn btn-ghost btn-sm">
                  Manage
                </Link>
              </div>
              {data.recent_documents.length === 0 ? (
                <p className="muted">No document translations yet.</p>
              ) : (
                <div className="list">
                  {data.recent_documents.map((document) => (
                    <div className="list-row" key={document.id}>
                      <div className="list-main">
                        <p className="list-title-row">
                          <strong>{document.original_name || `Document #${document.id}`}</strong>
                          <StatusBadge status={document.status} />
                        </p>
                        <p className="muted small">
                          {document.source_language} → {document.target_language}
                        </p>
                      </div>
                      <span className="muted small nowrap">{formatDate(document.created_at)}</span>
                    </div>
                  ))}
                </div>
              )}
            </section>

            <section className="card">
              <div className="card-head">
                <h2>
                  <ImageIcon size={18} /> Recent images
                </h2>
                <Link to="/image" className="btn btn-ghost btn-sm">
                  Translate image
                </Link>
              </div>
              {data.recent_images.length === 0 ? (
                <p className="muted">No image translations yet.</p>
              ) : (
                <div className="image-grid">
                  {data.recent_images.map((image) => (
                    <div className="mini-image-card" key={image.id}>
                      {image.translated_image_url || image.original_url ? (
                        <img
                          src={image.translated_image_url || image.original_url || ''}
                          alt={image.original_name || 'Translated image'}
                        />
                      ) : (
                        <div className="image-placeholder">
                          <ImageIcon size={20} />
                        </div>
                      )}
                      <div className="mini-image-meta">
                        <span className="small nowrap">{image.original_name || `Image #${image.id}`}</span>
                        <StatusBadge status={image.status} />
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </section>
          </div>

          <div className="quick-links">
            <Link to="/voice" className="quick-link">
              <Mic size={18} /> Voice translation
            </Link>
            <Link to="/assistant" className="quick-link">
              <MessageSquare size={18} /> AI assistant
            </Link>
            <Link to="/favorites" className="quick-link">
              <Star size={18} /> Favorites
            </Link>
            <Link to="/history" className="quick-link">
              <Languages size={18} /> History
            </Link>
          </div>
        </>
      ) : null}
    </div>
  )
}
