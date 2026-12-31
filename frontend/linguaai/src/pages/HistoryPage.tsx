import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Check, ChevronDown, ChevronUp, Copy, Languages, Search, Star, Trash2 } from 'lucide-react'
import { api, errorMessage } from '../api'
import { Alert, EmptyState, LoadingBlock, PageHeader, Pagination } from '../components/ui'
import { LanguageSelect } from '../components/LanguageSelect'
import { useConfig } from '../context/ConfigContext'
import { formatDate, languageLabel, paginationFromMeta } from '../utils'
import type { PaginationMeta, Translation } from '../types'

export default function HistoryPage() {
  const { config } = useConfig()
  const [items, setItems] = useState<Translation[]>([])
  const [meta, setMeta] = useState<PaginationMeta>({
    current_page: 1,
    last_page: 1,
    per_page: 20,
    total: 0,
  })
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [search, setSearch] = useState('')
  const [debouncedSearch, setDebouncedSearch] = useState('')
  const [source, setSource] = useState('')
  const [target, setTarget] = useState('')
  const [mode, setMode] = useState('')
  const [favoritesOnly, setFavoritesOnly] = useState(false)
  const [page, setPage] = useState(1)
  const [reloadKey, setReloadKey] = useState(0)
  const [expandedId, setExpandedId] = useState<number | null>(null)
  const [copiedId, setCopiedId] = useState<number | null>(null)

  useEffect(() => {
    const timer = window.setTimeout(() => {
      setDebouncedSearch(search.trim())
      setPage(1)
    }, 300)
    return () => window.clearTimeout(timer)
  }, [search])

  useEffect(() => {
    const controller = new AbortController()
    setLoading(true)
    setError(null)
    api<Translation[]>('/translations', {
      query: {
        q: debouncedSearch,
        source_language: source,
        target_language: target,
        mode,
        favorites_only: favoritesOnly ? 1 : undefined,
        page,
      },
      signal: controller.signal,
    })
      .then(({ data, meta: responseMeta }) => {
        setItems(data)
        setMeta(paginationFromMeta(responseMeta))
      })
      .catch((err) => {
        if (controller.signal.aborted) return
        setError(errorMessage(err, 'Unable to load translation history.'))
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false)
      })
    return () => controller.abort()
  }, [debouncedSearch, source, target, mode, favoritesOnly, page, reloadKey])

  const toggleFavorite = async (translation: Translation) => {
    try {
      if (translation.is_favorite) {
        await api(`/translations/${translation.id}/favorite`, { method: 'DELETE' })
      } else {
        await api(`/translations/${translation.id}/favorite`, { method: 'POST', body: {} })
      }
      setItems((current) =>
        current
          .map((item) =>
            item.id === translation.id ? { ...item, is_favorite: !item.is_favorite } : item,
          )
          .filter((item) => !favoritesOnly || item.is_favorite),
      )
    } catch (err) {
      setError(errorMessage(err, 'Unable to update favorite.'))
    }
  }

  const removeTranslation = async (translation: Translation) => {
    if (!window.confirm('Delete this translation permanently?')) return
    try {
      await api(`/translations/${translation.id}`, { method: 'DELETE' })
      setItems((current) => current.filter((item) => item.id !== translation.id))
      if (items.length === 1 && page > 1) {
        setPage(page - 1)
      } else {
        setReloadKey((value) => value + 1)
      }
    } catch (err) {
      setError(errorMessage(err, 'Unable to delete translation.'))
    }
  }

  const copyTranslation = async (translation: Translation) => {
    try {
      await navigator.clipboard.writeText(translation.translated_text)
      setCopiedId(translation.id)
      window.setTimeout(() => setCopiedId(null), 1500)
    } catch {
      setError('Clipboard is not available in this browser.')
    }
  }

  const resetFilters = () => {
    setSearch('')
    setSource('')
    setTarget('')
    setMode('')
    setFavoritesOnly(false)
    setPage(1)
  }

  return (
    <div className="container page">
      <PageHeader
        title="Translation history"
        subtitle="Search, revisit and manage your saved translations."
        actions={
          <Link to="/translate" className="btn btn-primary">
            <Languages size={16} /> New translation
          </Link>
        }
      />

      <div className="card filter-card">
        <div className="filter-row">
          <div className="search-input">
            <Search size={16} />
            <input
              className="input"
              value={search}
              onChange={(event) => setSearch(event.target.value)}
              placeholder="Search source or translated text…"
            />
          </div>
          <LanguageSelect
            languages={config?.languages ?? []}
            value={source}
            onChange={(value) => {
              setSource(value)
              setPage(1)
            }}
            placeholder="Any source"
            ariaLabel="Filter by source language"
          />
          <LanguageSelect
            languages={config?.languages ?? []}
            value={target}
            onChange={(value) => {
              setTarget(value)
              setPage(1)
            }}
            placeholder="Any target"
            ariaLabel="Filter by target language"
          />
          <select
            className="input select"
            value={mode}
            onChange={(event) => {
              setMode(event.target.value)
              setPage(1)
            }}
            aria-label="Mode filter"
          >
            <option value="">Any mode</option>
            {(config?.modes ?? []).map((option) => (
              <option key={option} value={option}>
                {option}
              </option>
            ))}
          </select>
          <label className="checkbox nowrap">
            <input
              type="checkbox"
              checked={favoritesOnly}
              onChange={(event) => {
                setFavoritesOnly(event.target.checked)
                setPage(1)
              }}
            />
            <span>Favorites only</span>
          </label>
          <button type="button" className="btn btn-ghost btn-sm" onClick={resetFilters}>
            Reset
          </button>
        </div>
      </div>

      {error && (
        <Alert kind="error" onRetry={() => setReloadKey((value) => value + 1)}>
          {error}
        </Alert>
      )}

      {loading && items.length === 0 ? (
        <LoadingBlock label="Loading history…" />
      ) : items.length === 0 ? (
        <EmptyState
          title="No translations found"
          description={
            debouncedSearch || source || target || mode || favoritesOnly
              ? 'Try adjusting or clearing your filters.'
              : 'Translate your first text to see it here.'
          }
          action={
            <Link to="/translate" className="btn btn-primary">
              Start translating
            </Link>
          }
        />
      ) : (
        <div className="stack">
          {items.map((translation) => {
            const expanded = expandedId === translation.id
            const hasDetails =
              translation.alternatives.length > 0 ||
              translation.grammar_notes.length > 0 ||
              translation.word_explanations.length > 0 ||
              Boolean(translation.corrected_text)
            return (
              <article className="card history-card" key={translation.id}>
                <div className="history-head">
                  <div className="history-langs">
                    <span className="lang-tag">
                      {languageLabel(translation.source_language)}
                    </span>
                    <span className="muted">→</span>
                    <span className="lang-tag">
                      {languageLabel(translation.target_language)}
                    </span>
                    <span className="badge badge-neutral">{translation.mode}</span>
                    {translation.provider && (
                      <span className="muted small">
                        {translation.provider}
                        {translation.model ? ` · ${translation.model}` : ''}
                      </span>
                    )}
                  </div>
                  <div className="history-actions">
                    <span className="muted small nowrap">{formatDate(translation.created_at)}</span>
                    <button
                      type="button"
                      className={`icon-btn ${translation.is_favorite ? 'icon-btn-active' : ''}`}
                      onClick={() => void toggleFavorite(translation)}
                      title={translation.is_favorite ? 'Remove from favorites' : 'Add to favorites'}
                    >
                      <Star
                        size={16}
                        fill={translation.is_favorite ? 'currentColor' : 'none'}
                      />
                    </button>
                    <button
                      type="button"
                      className="icon-btn"
                      onClick={() => void copyTranslation(translation)}
                      title="Copy translation"
                    >
                      {copiedId === translation.id ? <Check size={16} /> : <Copy size={16} />}
                    </button>
                    <button
                      type="button"
                      className="icon-btn icon-btn-danger"
                      onClick={() => void removeTranslation(translation)}
                      title="Delete translation"
                    >
                      <Trash2 size={16} />
                    </button>
                  </div>
                </div>
                <div className="history-body">
                  <div>
                    <span className="muted small">Source</span>
                    <p className="history-text">{translation.source_text}</p>
                  </div>
                  <div>
                    <span className="muted small">Translation</span>
                    <p className="history-text history-translated">{translation.translated_text}</p>
                  </div>
                </div>
                {hasDetails && (
                  <>
                    <button
                      type="button"
                      className="btn btn-ghost btn-sm"
                      onClick={() => setExpandedId(expanded ? null : translation.id)}
                    >
                      {expanded ? <ChevronUp size={15} /> : <ChevronDown size={15} />}
                      {expanded ? 'Hide details' : 'Show details'}
                    </button>
                    {expanded && (
                      <div className="history-details">
                        {translation.corrected_text && (
                          <div>
                            <h4>Corrected source</h4>
                            <p>{translation.corrected_text}</p>
                          </div>
                        )}
                        {translation.alternatives.length > 0 && (
                          <div>
                            <h4>Alternatives</h4>
                            <ul className="bullet-list">
                              {translation.alternatives.map((item, index) => (
                                <li key={index}>{item}</li>
                              ))}
                            </ul>
                          </div>
                        )}
                        {translation.grammar_notes.length > 0 && (
                          <div>
                            <h4>Grammar notes</h4>
                            <ul className="bullet-list">
                              {translation.grammar_notes.map((item, index) => (
                                <li key={index}>{item}</li>
                              ))}
                            </ul>
                          </div>
                        )}
                        {translation.word_explanations.length > 0 && (
                          <div>
                            <h4>Word explanations</h4>
                            <div className="word-explanations">
                              {translation.word_explanations.map((item, index) => (
                                <div className="word-chip" key={index}>
                                  {Object.entries(item).map(([key, value]) => (
                                    <span key={key}>
                                      <strong>{key}:</strong> {String(value)}
                                    </span>
                                  ))}
                                </div>
                              ))}
                            </div>
                          </div>
                        )}
                      </div>
                    )}
                  </>
                )}
              </article>
            )
          })}
          <Pagination meta={meta} onPage={setPage} />
        </div>
      )}
    </div>
  )
}
