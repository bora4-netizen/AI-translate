import { useEffect, useRef, useState } from 'react'
import type { FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { Check, Mic, RefreshCw, Square, Trash2, Upload, Volume2 } from 'lucide-react'
import { api, errorMessage } from '../api'
import { Alert, EmptyState, LoadingBlock, PageHeader, Pagination, QuotaBar, Spinner, StatusBadge } from '../components/ui'
import { LanguageSelect } from '../components/LanguageSelect'
import { useAuth } from '../context/AuthContext'
import { useConfig } from '../context/ConfigContext'
import { formatDate, formatDuration, languageLabel, paginationFromMeta } from '../utils'
import type { PaginationMeta, QuotaInfo, VoiceRecord, VoiceSession } from '../types'

interface VoiceResponse {
  record: VoiceRecord
  quota: QuotaInfo | null
}

function newUuid(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID()
  }
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
    const random = (Math.random() * 16) | 0
    const value = char === 'x' ? random : (random & 0x3) | 0x8
    return value.toString(16)
  })
}

export default function VoicePage() {
  const { config } = useConfig()
  const { user } = useAuth()

  const [sourceLang, setSourceLang] = useState('auto')
  const [targetLang, setTargetLang] = useState('en')
  const [mode, setMode] = useState<'single' | 'conversation'>('single')
  const [speakerLabel, setSpeakerLabel] = useState('')
  const [sessionUuid, setSessionUuid] = useState(newUuid)
  const [initialized, setInitialized] = useState(false)

  const [audioFile, setAudioFile] = useState<File | null>(null)
  const [previewUrl, setPreviewUrl] = useState<string | null>(null)
  const [recording, setRecording] = useState(false)
  const [recordSeconds, setRecordSeconds] = useState(0)
  const recordingTimer = useRef<number | null>(null)
  const recorderRef = useRef<MediaRecorder | null>(null)
  const streamRef = useRef<MediaStream | null>(null)
  const chunksRef = useRef<Blob[]>([])
  const fileInputRef = useRef<HTMLInputElement | null>(null)

  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [result, setResult] = useState<VoiceRecord | null>(null)
  const [quota, setQuota] = useState<QuotaInfo | null>(null)

  const [sessions, setSessions] = useState<VoiceSession[]>([])
  const [sessionsMeta, setSessionsMeta] = useState<PaginationMeta>({
    current_page: 1,
    last_page: 1,
    per_page: 15,
    total: 0,
  })
  const [sessionsLoading, setSessionsLoading] = useState(false)
  const [sessionsError, setSessionsError] = useState<string | null>(null)
  const [sessionsPage, setSessionsPage] = useState(1)
  const [sessionsReload, setSessionsReload] = useState(0)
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
    if (!audioFile) {
      setPreviewUrl(null)
      return
    }
    const url = URL.createObjectURL(audioFile)
    setPreviewUrl(url)
    return () => URL.revokeObjectURL(url)
  }, [audioFile])

  useEffect(() => {
    if (!recording) {
      if (recordingTimer.current) {
        window.clearInterval(recordingTimer.current)
        recordingTimer.current = null
      }
      return
    }
    recordingTimer.current = window.setInterval(() => setRecordSeconds((value) => value + 1), 1000)
    return () => {
      if (recordingTimer.current) {
        window.clearInterval(recordingTimer.current)
        recordingTimer.current = null
      }
    }
  }, [recording])

  useEffect(() => {
    return () => {
      streamRef.current?.getTracks().forEach((track) => track.stop())
      if (recordingTimer.current) window.clearInterval(recordingTimer.current)
    }
  }, [])

  useEffect(() => {
    if (!user) {
      setSessions([])
      return
    }
    let cancelled = false
    setSessionsLoading(true)
    setSessionsError(null)
    api<VoiceSession[]>('/voice/sessions', { query: { page: sessionsPage } })
      .then(({ data, meta }) => {
        if (cancelled) return
        setSessions(data)
        setSessionsMeta(paginationFromMeta(meta))
      })
      .catch((err) => {
        if (!cancelled) setSessionsError(errorMessage(err, 'Unable to load voice sessions.'))
      })
      .finally(() => {
        if (!cancelled) setSessionsLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [user, sessionsPage, sessionsReload])

  const stopStream = () => {
    streamRef.current?.getTracks().forEach((track) => track.stop())
    streamRef.current = null
  }

  const startRecording = async () => {
    setError(null)
    if (!navigator.mediaDevices || typeof MediaRecorder === 'undefined') {
      setError('Audio recording is not supported in this browser. Please upload an audio file instead.')
      return
    }
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ audio: true })
      streamRef.current = stream
      const recorder = new MediaRecorder(stream)
      chunksRef.current = []
      recorder.ondataavailable = (event) => {
        if (event.data.size > 0) chunksRef.current.push(event.data)
      }
      recorder.onstop = () => {
        const blob = new Blob(chunksRef.current, { type: recorder.mimeType || 'audio/webm' })
        const file = new File([blob], `recording-${Date.now()}.webm`, {
          type: blob.type || 'audio/webm',
        })
        setAudioFile(file)
        setResult(null)
        stopStream()
        setRecording(false)
        setRecordSeconds(0)
      }
      recorder.start()
      recorderRef.current = recorder
      setRecording(true)
      setRecordSeconds(0)
      setResult(null)
    } catch {
      setError('Microphone access was denied or unavailable. Check your browser permissions.')
      stopStream()
    }
  }

  const stopRecording = () => {
    if (recorderRef.current && recorderRef.current.state !== 'inactive') {
      recorderRef.current.stop()
    }
    recorderRef.current = null
  }

  const clearFile = () => {
    setAudioFile(null)
    if (fileInputRef.current) fileInputRef.current.value = ''
  }

  const handleSubmit = async (event: FormEvent) => {
    event.preventDefault()
    if (!audioFile) {
      setError('Choose an audio file or record a message first.')
      return
    }
    setSubmitting(true)
    setError(null)
    try {
      const form = new FormData()
      form.append('audio', audioFile)
      form.append('target_language', targetLang)
      form.append('source_language', sourceLang)
      form.append('mode', mode)
      if (mode === 'conversation') {
        form.append('session_uuid', sessionUuid)
      }
      if (speakerLabel.trim()) {
        form.append('speaker_label', speakerLabel.trim())
      }
      const { data } = await api<VoiceResponse>('/voice/translate', { method: 'POST', form })
      setResult(data.record)
      setQuota(data.quota)
      clearFile()
      if (user) setSessionsReload((value) => value + 1)
    } catch (err) {
      setError(errorMessage(err, 'Voice translation failed.'))
    } finally {
      setSubmitting(false)
    }
  }

  const deleteSession = async (session: VoiceSession) => {
    if (!window.confirm('Delete this voice session and its recordings?')) return
    setDeletingId(session.id)
    try {
      await api(`/voice/sessions/${session.id}`, { method: 'DELETE' })
      setSessions((current) => current.filter((item) => item.id !== session.id))
      if (sessions.length === 1 && sessionsPage > 1) {
        setSessionsPage(sessionsPage - 1)
      } else {
        setSessionsReload((value) => value + 1)
      }
    } catch (err) {
      setSessionsError(errorMessage(err, 'Unable to delete session.'))
    } finally {
      setDeletingId(null)
    }
  }

  const featureEnabled = config?.features.voice_translation !== false
  const providerReady = config?.capabilities.speech_to_text !== false
  const quotaInfo = quota ?? config?.usage.voice_translation ?? null
  const maxKb = config?.uploads.audio.max_kb

  const renderRecord = (record: VoiceRecord) => (
    <div className="voice-record" key={record.id}>
      <div className="record-head">
        <div className="row gap-sm wrap">
          <span className="lang-tag">{languageLabel(record.source_language)}</span>
          <span className="muted">→</span>
          <span className="lang-tag">{languageLabel(record.target_language)}</span>
          {record.speaker_label && <span className="badge badge-neutral">{record.speaker_label}</span>}
          {record.duration_seconds !== null && (
            <span className="muted small">{formatDuration(record.duration_seconds)}</span>
          )}
        </div>
        <span className="muted small">{formatDate(record.created_at)}</span>
      </div>
      <div className="voice-texts">
        <div>
          <span className="muted small">Transcript</span>
          <p>{record.transcript || '—'}</p>
        </div>
        <div>
          <span className="muted small">Translation</span>
          <p className="history-translated">{record.translated_text || '—'}</p>
        </div>
      </div>
      {record.error_message && <Alert kind="warning">{record.error_message}</Alert>}
      <div className="audio-row">
        {record.input_url && (
          <div className="audio-item">
            <span className="muted small">Original</span>
            <audio controls src={record.input_url} preload="none" />
          </div>
        )}
        {record.output_url && (
          <div className="audio-item">
            <span className="muted small">
              <Volume2 size={13} /> Translated audio
            </span>
            <audio controls src={record.output_url} preload="none" />
          </div>
        )}
      </div>
    </div>
  )

  return (
    <div className="container page">
      <PageHeader
        title="Voice translation"
        subtitle="Upload or record speech, transcribe it, translate the text and hear the result."
        actions={
          quotaInfo && (
            <div className="header-quota">
              <QuotaBar used={quotaInfo.used} limit={quotaInfo.limit} label="Daily voice quota" />
            </div>
          )
        }
      />

      {!featureEnabled && <Alert kind="warning">Voice translation is disabled by the administrator.</Alert>}
      {!providerReady && (
        <Alert kind="warning">
          Voice translation requires OpenAI speech capabilities. Add an OpenAI API key in Admin →
          Providers to enable it.
        </Alert>
      )}

      <form className="card form-card" onSubmit={handleSubmit}>
        <div className="form-grid-2">
          <div className="form-group">
            <label className="label" htmlFor="voice-source">
              Spoken language
            </label>
            <LanguageSelect
              id="voice-source"
              languages={config?.languages ?? []}
              value={sourceLang}
              onChange={setSourceLang}
              includeAuto
            />
          </div>
          <div className="form-group">
            <label className="label" htmlFor="voice-target">
              Translate to
            </label>
            <LanguageSelect
              id="voice-target"
              languages={config?.languages ?? []}
              value={targetLang}
              onChange={setTargetLang}
              exclude={sourceLang === 'auto' ? undefined : sourceLang}
            />
          </div>
        </div>

        <div className="form-grid-3">
          <div className="form-group">
            <label className="label" htmlFor="voice-mode">
              Mode
            </label>
            <select
              id="voice-mode"
              className="input select"
              value={mode}
              onChange={(event) => setMode(event.target.value as 'single' | 'conversation')}
            >
              <option value="single">Single recording</option>
              <option value="conversation">Conversation</option>
            </select>
          </div>
          <div className="form-group">
            <label className="label" htmlFor="voice-speaker">
              Speaker label (optional)
            </label>
            <input
              id="voice-speaker"
              className="input"
              value={speakerLabel}
              onChange={(event) => setSpeakerLabel(event.target.value.slice(0, 50))}
              placeholder="e.g. Speaker A"
              disabled={mode !== 'conversation'}
            />
          </div>
          {mode === 'conversation' && (
            <div className="form-group">
              <label className="label">Conversation session</label>
              <button
                type="button"
                className="btn btn-secondary"
                onClick={() => {
                  setSessionUuid(newUuid())
                  setResult(null)
                }}
              >
                <RefreshCw size={15} /> New session
              </button>
            </div>
          )}
        </div>

        <div className="upload-area">
          <div className="upload-actions">
            <button
              type="button"
              className={`btn ${recording ? 'btn-danger' : 'btn-primary'}`}
              onClick={() => (recording ? stopRecording() : void startRecording())}
              disabled={submitting}
            >
              {recording ? <Square size={16} /> : <Mic size={16} />}
              {recording ? `Stop recording (${recordSeconds}s)` : 'Record voice'}
            </button>
            <label className="btn btn-secondary file-btn">
              <Upload size={16} /> Upload audio
              <input
                ref={fileInputRef}
                type="file"
                accept="audio/*,.mp3,.wav,.webm,.ogg,.m4a,.mp4,.flac"
                onChange={(event) => {
                  const file = event.target.files?.[0] ?? null
                  setAudioFile(file)
                  setResult(null)
                  setError(null)
                }}
                disabled={submitting || recording}
              />
            </label>
            {audioFile && (
              <button type="button" className="btn btn-ghost" onClick={clearFile} disabled={submitting}>
                <Trash2 size={15} /> Remove
              </button>
            )}
          </div>
          {audioFile && (
            <div className="audio-preview">
              <span className="small">
                <strong>{audioFile.name}</strong> · {(audioFile.size / 1024).toFixed(1)} KB
              </span>
              {previewUrl && <audio controls src={previewUrl} />}
            </div>
          )}
          <p className="field-hint">
            Supported formats: {(config?.uploads.audio.extensions ?? ['mp3', 'wav', 'webm', 'm4a']).join(', ')}
            {maxKb ? ` · up to ${(maxKb / 1024).toFixed(0)} MB` : ''}
            {config?.uploads.audio.max_duration_seconds
              ? ` · up to ${config.uploads.audio.max_duration_seconds}s`
              : ''}
          </p>
        </div>

        {error && <Alert kind="error">{error}</Alert>}

        <div className="form-actions">
          <button
            type="submit"
            className="btn btn-primary btn-lg"
            disabled={submitting || !audioFile || !featureEnabled}
          >
            {submitting ? (
              <>
                <Spinner size={18} /> Translating audio…
              </>
            ) : (
              <>
                <Mic size={17} /> Translate voice
              </>
            )}
          </button>
        </div>
      </form>

      {result && (
        <section className="card">
          <div className="card-head">
            <h2>
              <Check size={18} /> Latest result
            </h2>
            {quota && <span className="muted small">Quota used: {quota.used}/{quota.limit}</span>}
          </div>
          {renderRecord(result)}
        </section>
      )}

      {user ? (
        <section className="stack">
          <div className="section-row">
            <div>
              <h2>Your voice sessions</h2>
              <p className="muted small">Recordings and translations linked to your account.</p>
            </div>
            <button
              type="button"
              className="btn btn-secondary btn-sm"
              onClick={() => setSessionsReload((value) => value + 1)}
              disabled={sessionsLoading}
            >
              <RefreshCw size={14} className={sessionsLoading ? 'spin' : ''} /> Refresh
            </button>
          </div>
          {sessionsError && (
            <Alert kind="error" onRetry={() => setSessionsReload((value) => value + 1)}>
              {sessionsError}
            </Alert>
          )}
          {sessionsLoading && sessions.length === 0 ? (
            <LoadingBlock label="Loading voice sessions…" />
          ) : sessions.length === 0 ? (
            <EmptyState
              title="No voice sessions yet"
              description="Your first voice translation will create a session automatically."
            />
          ) : (
            <>
              {sessions.map((session) => (
                <article className="card session-card" key={session.id}>
                  <div className="card-head">
                    <div className="row gap-sm wrap">
                      <h3>
                        {languageLabel(session.source_language)} → {languageLabel(session.target_language)}
                      </h3>
                      <StatusBadge status={session.status} />
                      <span className="badge badge-neutral">{session.mode}</span>
                      <span className="muted small">
                        {session.records_count} recording{session.records_count === 1 ? '' : 's'}
                      </span>
                    </div>
                    <div className="row gap-sm">
                      <span className="muted small">{formatDate(session.created_at)}</span>
                      <button
                        type="button"
                        className="icon-btn icon-btn-danger"
                        onClick={() => void deleteSession(session)}
                        disabled={deletingId === session.id}
                        title="Delete session"
                      >
                        <Trash2 size={16} />
                      </button>
                    </div>
                  </div>
                  <div className="stack-sm">
                    {session.records.map((record) => renderRecord(record))}
                  </div>
                </article>
              ))}
              <Pagination meta={sessionsMeta} onPage={setSessionsPage} />
            </>
          )}
        </section>
      ) : (
        <div className="inline-cta">
          <div>
            <strong>Sign in to keep your voice history</strong>
            <p className="muted small">Guests can translate audio, but sessions are saved to accounts only.</p>
          </div>
          <Link to="/auth" className="btn btn-primary">
            Sign in
          </Link>
        </div>
      )}
    </div>
  )
}
