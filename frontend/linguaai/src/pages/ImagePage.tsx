import { useEffect, useRef, useState } from 'react'
import type { FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { Image as ImageIcon, RefreshCw, Trash2, Upload } from 'lucide-react'
import { api, errorMessage } from '../api'
import { Alert, EmptyState, LoadingBlock, PageHeader, Pagination, QuotaBar, Spinner, StatusBadge } from '../components/ui'
import { LanguageSelect } from '../components/LanguageSelect'
import { useAuth } from '../context/AuthContext'
import { useConfig } from '../context/ConfigContext'
import { formatBytes, formatDate, languageLabel, paginationFromMeta } from '../utils'
import type { ImageTranslation, PaginationMeta, QuotaInfo } from '../types'

interface ImageResponse {
  image: ImageTranslation
  quota: QuotaInfo | null
}

export default function ImagePage() {
  const { config } = useConfig()
  const { user } = useAuth()

  const [sourceLang, setSourceLang] = useState('auto')
  const [targetLang, setTargetLang] = useState('en')
  const [initialized, setInitialized] = useState(false)
  const [imageFile, setImageFile] = useState<File | null>(null)
  const [previewUrl, setPreviewUrl] = useState<string | null>(null)
  const fileInputRef = useRef<HTMLInputElement | null>(null)

  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [result, setResult] = useState<ImageTranslation | null>(null)
  const [quota, setQuota] = useState<QuotaInfo | null>(null)

  const [history, setHistory] = useState<ImageTranslation[]>([])
  const [meta, setMeta] = useState<PaginationMeta>({
    current_page: 1,
    last_page: 1,
    per_page: 15,
    total: 0,
  })
  const [page, setPage] = useState(1)
  const [historyLoading, setHistoryLoading] = useState(false)
  const [historyError, setHistoryError] = useState<string | null>(null)
  const [reloadKey, setReloadKey] = useState(0)
  const [deletingId, setDeletingId] = useState<number | null>(null)

  useEffect(() => {
    if (!config || initialized) return
    const codes = new Set(config.languages.map((language) => language.code))
    const preferredTarget = user?.settings?.preferred_target_language ?? 'en'
    const preferredSource = user?.settings?.preferred_source_language ?? 'auto'
    setTargetLang(codes.has(preferredTarget) ? preferredTarget : (config.languages[0]?.code ?? 'en'))
    setSourceLang(
      preferredSource === 'auto' || codes.has(preferredSource) ? preferredSource : 'auto',
    )
    setInitialized(true)
  }, [config, user, initialized])

  useEffect(() => {
    if (!imageFile) {
      setPreviewUrl(null)
      return
    }
    const url = URL.createObjectURL(imageFile)
    setPreviewUrl(url)
    return () => URL.revokeObjectURL(url)
  }, [imageFile])

  useEffect(() => {
    if (!user) {
      setHistory([])
      return
    }
    let cancelled = false
    setHistoryLoading(true)
    setHistoryError(null)
    api<ImageTranslation[]>('/images', { query: { page } })
      .then(({ data, meta: responseMeta }) => {
        if (cancelled) return
        setHistory(data)
        setMeta(paginationFromMeta(responseMeta))
      })
      .catch((err) => {
        if (cancelled) return
        setHistoryError(errorMessage(err, 'Unable to load image history.'))
      })
      .finally(() => {
        if (!cancelled) setHistoryLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [user, page, reloadKey])

  const clearFile = () => {
    setImageFile(null)
    if (fileInputRef.current) fileInputRef.current.value = ''
  }

  const handleSubmit = async (event: FormEvent) => {
    event.preventDefault()
    if (!imageFile) {
      setError('Choose an image containing text to translate.')
      return
    }
    setSubmitting(true)
    setError(null)
    try {
      const form = new FormData()
      form.append('image', imageFile)
      form.append('source_language', sourceLang)
      form.append('target_language', targetLang)
      const { data } = await api<ImageResponse>('/images/translate', { method: 'POST', form })
      setResult(data.image)
      setQuota(data.quota)
      clearFile()
      if (user) setReloadKey((value) => value + 1)
    } catch (err) {
      setError(errorMessage(err, 'Image translation failed.'))
    } finally {
      setSubmitting(false)
    }
  }

  const deleteImage = async (image: ImageTranslation) => {
    if (!window.confirm('Delete this image translation?')) return
    setDeletingId(image.id)
    try {
      await api(`/images/${image.id}`, { method: 'DELETE' })
      setHistory((current) => current.filter((item) => item.id !== image.id))
      if (result?.id === image.id) setResult(null)
      if (history.length === 1 && page > 1) {
        setPage(page - 1)
      } else {
        setReloadKey((value) => value + 1)
      }
    } catch (err) {
      setHistoryError(errorMessage(err, 'Unable to delete image translation.'))
    } finally {
      setDeletingId(null)
    }
  }

  const featureEnabled = config?.features.image_translation !== false
  const providerReady = config?.capabilities.image_ocr !== false
  const quotaInfo = quota ?? config?.usage.image_translation ?? null
  const maxKb = config?.uploads.image.max_kb

  const renderImageResult = (image: ImageTranslation) => (
    <div className="image-result">
      <div className="image-compare">
        <div className="image-panel">
          <span className="muted small">Original</span>
          {image.original_url ? (
            <img src={image.original_url} alt={image.original_name || 'Original'} />
          ) : (
            <div className="image-placeholder">
              <ImageIcon size={24} />
            </div>
          )}
        </div>
        <div className="image-panel">
          <span className="muted small">Translated image</span>
          {image.translated_image_url ? (
            <img src={image.translated_image_url} alt="Translated" />
          ) : (
            <div className="image-placeholder">
              <ImageIcon size={24} />
              <span className="small muted">No rendered image</span>
            </div>
          )}
        </div>
      </div>
      {image.error_message && <Alert kind="warning">{image.error_message}</Alert>}
      <div className="image-texts">
        <div>
          <span className="muted small">Extracted text</span>
          <p className="pre-line">{image.source_text || '—'}</p>
        </div>
        <div>
          <span className="muted small">Translation</span>
          <p className="pre-line history-translated">{image.translated_text || '—'}</p>
        </div>
      </div>
      <div className="row gap-sm wrap muted small">
        <StatusBadge status={image.status} />
        <span>
          {languageLabel(image.source_language)} → {languageLabel(image.target_language)}
        </span>
        {image.provider && (
          <span>
            {image.provider}
            {image.model ? ` · ${image.model}` : ''}
          </span>
        )}
        {image.width && image.height && (
          <span>
            {image.width}×{image.height}
          </span>
        )}
      </div>
    </div>
  )

  return (
    <div className="container page">
      <PageHeader
        title="Image translation"
        subtitle="Upload an image with text, extract it with OCR and generate a translated image."
        actions={
          quotaInfo && (
            <div className="header-quota">
              <QuotaBar used={quotaInfo.used} limit={quotaInfo.limit} label="Daily image quota" />
            </div>
          )
        }
      />

      {!featureEnabled && <Alert kind="warning">Image translation is disabled by the administrator.</Alert>}
      {!providerReady && (
        <Alert kind="warning">
          Image translation requires OpenAI vision capabilities. Add an OpenAI API key in Admin →
          Providers to enable it.
        </Alert>
      )}

      <form className="card form-card" onSubmit={handleSubmit}>
        <div className="form-grid-2">
          <div className="form-group">
            <label className="label" htmlFor="image-source">
              Text language in image
            </label>
            <LanguageSelect
              id="image-source"
              languages={config?.languages ?? []}
              value={sourceLang}
              onChange={setSourceLang}
              includeAuto
            />
          </div>
          <div className="form-group">
            <label className="label" htmlFor="image-target">
              Translate to
            </label>
            <LanguageSelect
              id="image-target"
              languages={config?.languages ?? []}
              value={targetLang}
              onChange={setTargetLang}
              exclude={sourceLang === 'auto' ? undefined : sourceLang}
            />
          </div>
        </div>

        <div className="upload-area">
          <div className="upload-actions">
            <label className="btn btn-secondary file-btn">
              <Upload size={16} /> Choose image
              <input
                ref={fileInputRef}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                onChange={(event) => {
                  const file = event.target.files?.[0] ?? null
                  setImageFile(file)
                  setResult(null)
                  setError(null)
                }}
                disabled={submitting}
              />
            </label>
            {imageFile && (
              <button type="button" className="btn btn-ghost" onClick={clearFile} disabled={submitting}>
                <Trash2 size={15} /> Remove
              </button>
            )}
          </div>
          {imageFile && (
            <div className="upload-preview-row">
              {previewUrl && <img className="upload-preview" src={previewUrl} alt="Selected upload" />}
              <span className="small">
                <strong>{imageFile.name}</strong> · {formatBytes(imageFile.size)}
              </span>
            </div>
          )}
          <p className="field-hint">
            Supported formats: {(config?.uploads.image.extensions ?? ['jpg', 'jpeg', 'png', 'webp']).join(', ')}
            {maxKb ? ` · up to ${(maxKb / 1024).toFixed(0)} MB` : ''}
          </p>
        </div>

        {error && <Alert kind="error">{error}</Alert>}

        <div className="form-actions">
          <button
            type="submit"
            className="btn btn-primary btn-lg"
            disabled={submitting || !imageFile || !featureEnabled}
          >
            {submitting ? (
              <>
                <Spinner size={18} /> Processing image…
              </>
            ) : (
              <>
                <ImageIcon size={17} /> Translate image
              </>
            )}
          </button>
        </div>
      </form>

      {result && (
        <section className="card">
          <div className="card-head">
            <h2>Latest result</h2>
            {quota && <span className="muted small">Quota used: {quota.used}/{quota.limit}</span>}
          </div>
          {renderImageResult(result)}
        </section>
      )}

      {user ? (
        <section className="stack">
          <div className="section-row">
            <div>
              <h2>Image history</h2>
              <p className="muted small">Previously translated images from your account.</p>
            </div>
            <button
              type="button"
              className="btn btn-secondary btn-sm"
              onClick={() => setReloadKey((value) => value + 1)}
              disabled={historyLoading}
            >
              <RefreshCw size={14} className={historyLoading ? 'spin' : ''} /> Refresh
            </button>
          </div>
          {historyError && (
            <Alert kind="error" onRetry={() => setReloadKey((value) => value + 1)}>
              {historyError}
            </Alert>
          )}
          {historyLoading && history.length === 0 ? (
            <LoadingBlock label="Loading image history…" />
          ) : history.length === 0 ? (
            <EmptyState
              title="No images translated yet"
              description="Upload an image above to start building your history."
            />
          ) : (
            <>
              {history.map((image) => (
                <article className="card history-card" key={image.id}>
                  <div className="history-head">
                    <div className="row gap-sm wrap">
                      <strong>{image.original_name || `Image #${image.id}`}</strong>
                      <StatusBadge status={image.status} />
                      <span className="muted small">
                        {languageLabel(image.source_language)} → {languageLabel(image.target_language)}
                      </span>
                    </div>
                    <div className="row gap-sm">
                      <span className="muted small nowrap">{formatDate(image.created_at)}</span>
                      <button
                        type="button"
                        className="icon-btn icon-btn-danger"
                        onClick={() => void deleteImage(image)}
                        disabled={deletingId === image.id}
                        title="Delete image translation"
                      >
                        <Trash2 size={16} />
                      </button>
                    </div>
                  </div>
                  {renderImageResult(image)}
                </article>
              ))}
              <Pagination meta={meta} onPage={setPage} />
            </>
          )}
        </section>
      ) : (
        <div className="inline-cta">
          <div>
            <strong>Sign in to keep your image history</strong>
            <p className="muted small">Guests can translate images; history is stored for accounts.</p>
          </div>
          <Link to="/auth" className="btn btn-primary">
            Sign in
          </Link>
        </div>
      )}
    </div>
  )
}
