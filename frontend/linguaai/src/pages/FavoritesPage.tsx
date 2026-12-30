import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Check, Copy, Pencil, Star, Trash2, X } from 'lucide-react'
import { api, errorMessage } from '../api'
import { Alert, EmptyState, LoadingBlock, PageHeader, Pagination } from '../components/ui'
import { formatDate, languageLabel, paginationFromMeta } from '../utils'
import type { Favorite, PaginationMeta } from '../types'

export default function FavoritesPage() {
  const [items, setItems] = useState<Favorite[]>([])
  const [meta, setMeta] = useState<PaginationMeta>({
    current_page: 1,
    last_page: 1,
    per_page: 20,
    total: 0,
  })
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [reloadKey, setReloadKey] = useState(0)
  const [editingId, setEditingId] = useState<number | null>(null)
  const [noteDraft, setNoteDraft] = useState('')
  const [busyId, setBusyId] = useState<number | null>(null)
  const [copiedId, setCopiedId] = useState<number | null>(null)

  useEffect(() => {
    let cancelled = false
    setLoading(true)
    setError(null)
    api<Favorite[]>('/favorites', { query: { page } })
      .then(({ data, meta: responseMeta }) => {
        if (cancelled) return
        setItems(data)
        setMeta(paginationFromMeta(responseMeta))
      })
      .catch((err) => {
        if (!cancelled) setError(errorMessage(err, 'Unable to load favorites.'))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [page, reloadKey])

  const saveNote = async (favorite: Favorite) => {
    setBusyId(favorite.id)
    try {
      const { data } = await api<Favorite>(`/favorites/${favorite.id}`, {
        method: 'PATCH',
        body: { note: noteDraft.trim() || null },
      })
      setItems((current) => current.map((item) => (item.id === favorite.id ? data : item)))
      setEditingId(null)
    } catch (err) {
      setError(errorMessage(err, 'Unable to save note.'))
    } finally {
      setBusyId(null)
    }
  }

  const removeFavorite = async (favorite: Favorite) => {
    if (!window.confirm('Remove this item from favorites?')) return
    setBusyId(favorite.id)
    try {
      await api(`/favorites/${favorite.id}`, { method: 'DELETE' })
      setItems((current) => current.filter((item) => item.id !== favorite.id))
      if (items.length === 1 && page > 1) {
        setPage(page - 1)
      } else {
        setReloadKey((value) => value + 1)
      }
    } catch (err) {
      setError(errorMessage(err, 'Unable to remove favorite.'))
    } finally {
      setBusyId(null)
    }
  }

  const copyTranslation = async (favorite: Favorite) => {
    if (!favorite.translation) return
    try {
      await navigator.clipboard.writeText(favorite.translation.translated_text)
      setCopiedId(favorite.id)
      window.setTimeout(() => setCopiedId(null), 1500)
    } catch {
      setError('Clipboard is not available in this browser.')
    }
  }

  return (
    <div className="container page">
      <PageHeader
        title="Favorites"
        subtitle="Your saved translations and notes for quick reference."
        actions={
          <Link to="/translate" className="btn btn-primary">
            New translation
          </Link>
        }
      />

      {error && (
        <Alert kind="error" onRetry={() => setReloadKey((value) => value + 1)}>
          {error}
        </Alert>
      )}

      {loading && items.length === 0 ? (
        <LoadingBlock label="Loading favorites…" />
      ) : items.length === 0 ? (
        <EmptyState
          title="No favorites yet"
          description="Tap the star on any translation to save it here."
          action={
            <Link to="/translate" className="btn btn-primary">
              Translate something
            </Link>
          }
        />
      ) : (
        <div className="stack">
          {items.map((favorite) => (
            <article className="card favorite-card" key={favorite.id}>
              <div className="history-head">
                <div className="history-langs">
                  <Star size={16} className="star-active" fill="currentColor" />
                  {favorite.translation ? (
                    <>
                      <span className="lang-tag">
                        {languageLabel(favorite.translation.source_language)}
                      </span>
                      <span className="muted">→</span>
                      <span className="lang-tag">
                        {languageLabel(favorite.translation.target_language)}
                      </span>
                    </>
                  ) : (
                    <span className="muted">Translation unavailable</span>
                  )}
                </div>
                <div className="history-actions">
                  <span className="muted small nowrap">{formatDate(favorite.created_at)}</span>
                  <button
                    type="button"
                    className="icon-btn"
                    onClick={() => void copyTranslation(favorite)}
                    title="Copy translation"
                    disabled={!favorite.translation}
                  >
                    {copiedId === favorite.id ? <Check size={16} /> : <Copy size={16} />}
                  </button>
                  <button
                    type="button"
                    className="icon-btn icon-btn-danger"
                    onClick={() => void removeFavorite(favorite)}
                    title="Remove favorite"
                    disabled={busyId === favorite.id}
                  >
                    <Trash2 size={16} />
                  </button>
                </div>
              </div>

              {favorite.translation && (
                <div className="history-body">
                  <div>
                    <span className="muted small">Source</span>
                    <p className="history-text">{favorite.translation.source_text}</p>
                  </div>
                  <div>
                    <span className="muted small">Translation</span>
                    <p className="history-text history-translated">
                      {favorite.translation.translated_text}
                    </p>
                  </div>
                </div>
              )}

              <div className="favorite-note">
                {editingId === favorite.id ? (
                  <div className="note-editor">
                    <textarea
                      className="textarea"
                      value={noteDraft}
                      onChange={(event) => setNoteDraft(event.target.value.slice(0, 500))}
                      placeholder="Add a note for this favorite…"
                      rows={2}
                    />
                    <div className="row gap-sm">
                      <button
                        type="button"
                        className="btn btn-primary btn-sm"
                        onClick={() => void saveNote(favorite)}
                        disabled={busyId === favorite.id}
                      >
                        <Check size={14} /> Save
                      </button>
                      <button
                        type="button"
                        className="btn btn-ghost btn-sm"
                        onClick={() => setEditingId(null)}
                      >
                        <X size={14} /> Cancel
                      </button>
                    </div>
                  </div>
                ) : (
                  <div className="note-display">
                    <span className="muted small">
                      {favorite.note ? `Note: ${favorite.note}` : 'No note yet'}
                    </span>
                    <button
                      type="button"
                      className="btn btn-ghost btn-sm"
                      onClick={() => {
                        setEditingId(favorite.id)
                        setNoteDraft(favorite.note ?? '')
                      }}
                    >
                      <Pencil size={14} /> {favorite.note ? 'Edit note' : 'Add note'}
                    </button>
                  </div>
                )}
              </div>
            </article>
          ))}
          <Pagination meta={meta} onPage={setPage} />
        </div>
      )}
    </div>
  )
}
