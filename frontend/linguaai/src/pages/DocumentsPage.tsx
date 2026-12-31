import { useEffect, useRef, useState } from 'react'
import type { FormEvent } from 'react'
import { Download, Eye, FileText, RefreshCw, RotateCcw, Trash2, Upload } from 'lucide-react'
import { api, errorMessage } from '../api'
import { Alert, EmptyState, LoadingBlock, PageHeader, Pagination, QuotaBar, Spinner, StatusBadge } from '../components/ui'
import { LanguageSelect } from '../components/LanguageSelect'
import { useConfig } from '../context/ConfigContext'
import { formatBytes, formatDate, formatNumber, languageLabel, paginationFromMeta } from '../utils'
import type { DocumentTranslation, PaginationMeta, QuotaInfo } from '../types'

interface DocumentUploadResponse {
  translation: DocumentTranslation
  quota: QuotaInfo | null
}

export default function DocumentsPage() {
  const { config } = useConfig()

  const [sourceLang, setSourceLang] = useState('auto')
  const [targetLang, setTargetLang] = useState('en')
  const [initialized, setInitialized] = useState(false)
  const [file, setFile] = useState<File | null>(null)
  const fileInputRef = useRef<HTMLInputElement | null>(null)

  const [uploading, setUploading] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [success, setSuccess] = useState<string | null>(null)
  const [quota, setQuota] = useState<QuotaInfo | null>(null)

  const [items, setItems] = useState<DocumentTranslation[]>([])
  const [meta, setMeta] = useState<PaginationMeta>({
    current_page: 1,
    last_page: 1,
    per_page: 15,
    total: 0,
  })
  const [page, setPage] = useState(1)
  const [statusFilter, setStatusFilter] = useState('')
  const [loading, setLoading] = useState(true)
  const [listError, setListError] = useState<string | null>(null)
  const [reloadKey, setReloadKey] = useState(0)
  const [deletingId, setDeletingId] = useState<number | null>(null)
  const [retryingId, setRetryingId] = useState<number | null>(null)
  const [expandedId, setExpandedId] = useState<number | null>(null)
  const [details, setDetails] = useState<Record<number, DocumentTranslation>>({})
  const [detailLoadingId, setDetailLoadingId] = useState<number | null>(null)

  useEffect(() => {
    if (!config || initialized) return
    const codes = new Set(config.languages.map((language) => language.code))
    const preferredTarget = config.languages.find((language) => language.is_popular)?.code ?? 'en'
    setTargetLang(codes.has(preferredTarget) ? preferredTarget : (config.languages[0]?.code ?? 'en'))
    setSourceLang('auto')
    setInitialized(true)
  }, [config, initialized])

  useEffect(() => {
    const controller = new AbortController()
    setLoading(true)
    setListError(null)
    api<DocumentTranslation[]>('/documents', {
      query: { page, status: statusFilter },
      signal: controller.signal,
    })
      .then(({ data, meta: responseMeta }) => {
        setItems(data)
        setMeta(paginationFromMeta(responseMeta))
      })
      .catch((err) => {
        if (controller.signal.aborted) return
        setListError(errorMessage(err, 'Unable to load documents.'))
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false)
      })
    return () => controller.abort()
  }, [page, statusFilter, reloadKey])

  const inProgress = items.some((item) => item.status === 'queued' || item.status === 'processing')

  useEffect(() => {
    if (!inProgress) return
    const timer = window.setTimeout(() => setReloadKey((value) => value + 1), 4000)
    return () => window.clearTimeout(timer)
  }, [inProgress, items])

  const clearFile = () => {
    setFile(null)
    if (fileInputRef.current) fileInputRef.current.value = ''
  }

  const handleSubmit = async (event: FormEvent) => {
    event.preventDefault()
    if (!file) {
      setError('Choose a document to translate.')
      return
    }
    setUploading(true)
    setError(null)
    setSuccess(null)
    try {
      const form = new FormData()
      form.append('file', file)
      form.append('source_language', sourceLang)
      form.append('target_language', targetLang)
      const { data } = await api<DocumentUploadResponse>('/documents/translate', {
        method: 'POST',
        form,
      })
      setQuota(data.quota)
      setSuccess(
        `Uploaded ${data.translation.original_name || 'document'} — translation is ${data.translation.status}.`,
      )
      clearFile()
      setPage(1)
      setReloadKey((value) => value + 1)
    } catch (err) {
      setError(errorMessage(err, 'Document translation upload failed.'))
    } finally {
      setUploading(false)
    }
  }

  const deleteDocument = async (item: DocumentTranslation) => {
    if (!window.confirm('Delete this document translation and its output file?')) return
    setDeletingId(item.id)
    setListError(null)
    try {
      await api(`/documents/${item.id}`, { method: 'DELETE' })
      setItems((current) => current.filter((entry) => entry.id !== item.id))
      if (items.length === 1 && page > 1) {
        setPage(page - 1)
      } else {
        setReloadKey((value) => value + 1)
      }
    } catch (err) {
      setListError(errorMessage(err, 'Unable to delete document translation.'))
    } finally {
      setDeletingId(null)
    }
  }

  const retryDocument = async (item: DocumentTranslation) => {
    setRetryingId(item.id)
    setListError(null)
    try {
      await api(`/documents/${item.id}/retry`, { method: 'POST' })
      setReloadKey((value) => value + 1)
    } catch (err) {
      setListError(errorMessage(err, 'Unable to retry document translation.'))
    } finally {
      setRetryingId(null)
    }
  }

  const toggleDetails = async (item: DocumentTranslation) => {
    if (expandedId === item.id) {
      setExpandedId(null)
      return
    }
    setExpandedId(item.id)
    if (details[item.id]) return
    setDetailLoadingId(item.id)
    try {
      const { data } = await api<DocumentTranslation>(`/documents/${item.id}`)
      setDetails((current) => ({ ...current, [item.id]: data }))
    } catch (err) {
      setListError(errorMessage(err, 'Unable to load document text.'))
      setExpandedId(null)
    } finally {
      setDetailLoadingId(null)
    }
  }

  const featureEnabled = config?.features.document_translation !== false
  const providerReady = config?.capabilities.document_translation !== false
  const quotaInfo = quota ?? config?.usage.document_translation ?? null
  const extensions = config?.uploads.document.extensions ?? ['pdf', 'docx', 'txt', 'pptx', 'xlsx']
  const maxKb = config?.uploads.document.max_kb

  return (
    <div className="container page">
      <PageHeader
        title="Document translation"
        subtitle="Upload a document and get a translated copy preserving its structure."
        actions={
          quotaInfo && (
            <div className="header-quota">
              <QuotaBar used={quotaInfo.used} limit={quotaInfo.limit} label="Daily document quota" />
            </div>
          )
        }
      />

      {!featureEnabled && (
        <Alert kind="warning">Document translation is disabled by the administrator.</Alert>
      )}
      {!providerReady && (
        <Alert kind="warning">
          The local AI engine is not ready. Start it with <code>cd python-ai-service && python3 main.py</code> (no API key needed).
        </Alert>
      )}

      <form className="card form-card" onSubmit={handleSubmit}>
        <div className="form-grid-2">
          <div className="form-group">
            <label className="label" htmlFor="doc-source">
              Source language
            </label>
            <LanguageSelect
              id="doc-source"
              languages={config?.languages ?? []}
              value={sourceLang}
              onChange={setSourceLang}
              includeAuto
            />
          </div>
          <div className="form-group">
            <label className="label" htmlFor="doc-target">
              Translate to
            </label>
            <LanguageSelect
              id="doc-target"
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
              <Upload size={16} /> Choose document
              <input
                ref={fileInputRef}
                type="file"
                accept={extensions.map((extension) => `.${extension}`).join(',')}
                onChange={(event) => {
                  setFile(event.target.files?.[0] ?? null)
                  setError(null)
                  setSuccess(null)
                }}
                disabled={uploading}
              />
            </label>
            {file && (
              <button type="button" className="btn btn-ghost" onClick={clearFile} disabled={uploading}>
                <Trash2 size={15} /> Remove
              </button>
            )}
            {file && (
              <span className="small">
                <strong>{file.name}</strong> · {formatBytes(file.size)}
              </span>
            )}
          </div>
          <p className="field-hint">
            Supported formats: {extensions.join(', ')}
            {maxKb ? ` · up to ${(maxKb / 1024).toFixed(0)} MB` : ''}
          </p>
        </div>

        {error && <Alert kind="error">{error}</Alert>}
        {success && <Alert kind="success">{success}</Alert>}

        <div className="form-actions">
          <button
            type="submit"
            className="btn btn-primary btn-lg"
            disabled={uploading || !file || !featureEnabled}
          >
            {uploading ? (
              <>
                <Spinner size={18} /> Uploading…
              </>
            ) : (
              <>
                <FileText size={17} /> Translate document
              </>
            )}
          </button>
        </div>
      </form>

      <section className="stack">
        <div className="section-row">
          <div>
            <h2>Your documents</h2>
            <p className="muted small">Queued jobs are processed in the background and update automatically.</p>
          </div>
          <div className="row gap-sm wrap">
            <select
              className="input select small-select"
              value={statusFilter}
              onChange={(event) => {
                setStatusFilter(event.target.value)
                setPage(1)
              }}
              aria-label="Filter documents by status"
            >
              <option value="">All statuses</option>
              <option value="queued">Queued</option>
              <option value="processing">Processing</option>
              <option value="completed">Completed</option>
              <option value="failed">Failed</option>
            </select>
            <button
              type="button"
              className="btn btn-secondary btn-sm"
              onClick={() => setReloadKey((value) => value + 1)}
              disabled={loading}
            >
              <RefreshCw size={14} className={loading && inProgress ? 'spin' : ''} /> Refresh
            </button>
          </div>
        </div>

        {listError && (
          <Alert kind="error" onRetry={() => setReloadKey((value) => value + 1)}>
            {listError}
          </Alert>
        )}

        {loading && items.length === 0 ? (
          <LoadingBlock label="Loading documents…" />
        ) : items.length === 0 ? (
          <EmptyState
            title="No document translations yet"
            description="Upload a PDF, Word, PowerPoint, Excel or text document above to get started."
          />
        ) : (
          <>
            {items.map((item) => {
              const expanded = expandedId === item.id
              const detail = details[item.id]
              const canDelete = item.status !== 'queued' && item.status !== 'processing'
              return (
                <article className="card document-card" key={item.id}>
                  <div className="doc-head">
                    <div className="doc-title">
                      <div className="doc-icon">
                        <FileText size={20} />
                      </div>
                      <div>
                        <div className="row gap-sm wrap">
                          <strong>{item.original_name || `Document #${item.id}`}</strong>
                          <StatusBadge status={item.status} />
                        </div>
                        <div className="muted small row gap-sm wrap">
                          <span>
                            {languageLabel(item.source_language)} → {languageLabel(item.target_language)}
                          </span>
                          {item.size !== null && <span>{formatBytes(item.size)}</span>}
                          {item.extension && <span>.{item.extension}</span>}
                          {item.word_count !== null && item.word_count > 0 && (
                            <span>{formatNumber(item.word_count)} words</span>
                          )}
                          {item.page_count !== null && item.page_count > 0 && (
                            <span>{item.page_count} pages</span>
                          )}
                          <span>{formatDate(item.created_at)}</span>
                        </div>
                      </div>
                    </div>
                    <div className="doc-actions">
                      <button
                        type="button"
                        className="btn btn-ghost btn-sm"
                        onClick={() => void toggleDetails(item)}
                        disabled={detailLoadingId === item.id}
                      >
                        {detailLoadingId === item.id ? <Spinner size={14} /> : <Eye size={14} />}
                        {expanded ? 'Hide text' : 'View text'}
                      </button>
                      {item.download_url && (
                        <a
                          href={item.download_url}
                          className="btn btn-primary btn-sm"
                          target="_blank"
                          rel="noreferrer"
                        >
                          <Download size={14} /> Download
                        </a>
                      )}
                      {item.status === 'failed' && (
                        <button
                          type="button"
                          className="btn btn-secondary btn-sm"
                          onClick={() => void retryDocument(item)}
                          disabled={retryingId === item.id}
                        >
                          {retryingId === item.id ? <Spinner size={14} /> : <RotateCcw size={14} />}
                          Retry
                        </button>
                      )}
                      <button
                        type="button"
                        className="icon-btn icon-btn-danger"
                        onClick={() => void deleteDocument(item)}
                        disabled={!canDelete || deletingId === item.id}
                        title={canDelete ? 'Delete document translation' : 'Wait for processing to finish'}
                      >
                        <Trash2 size={16} />
                      </button>
                    </div>
                  </div>

                  {(item.status === 'queued' || item.status === 'processing') && (
                    <div className="progress">
                      <div className="progress-bar" style={{ width: `${item.progress || 5}%` }} />
                    </div>
                  )}
                  {item.error_message && <Alert kind="error">{item.error_message}</Alert>}
                  {item.provider && (
                    <p className="muted small">
                      Provider: {item.provider}
                      {item.model ? ` · ${item.model}` : ''}
                      {item.used_ocr ? ' · OCR used' : ''}
                    </p>
                  )}

                  {expanded && (
                    <div className="doc-detail">
                      {detail ? (
                        <div className="doc-text-grid">
                          <div>
                            <span className="muted small">Source text</span>
                            <pre className="text-preview">{detail.source_text || 'No text extracted.'}</pre>
                          </div>
                          <div>
                            <span className="muted small">Translated text</span>
                            <pre className="text-preview">{detail.translated_text || 'No translated text yet.'}</pre>
                          </div>
                        </div>
                      ) : (
                        <LoadingBlock label="Loading document text…" />
                      )}
                    </div>
                  )}
                </article>
              )
            })}
            <Pagination meta={meta} onPage={setPage} />
          </>
        )}
      </section>
    </div>
  )
}
