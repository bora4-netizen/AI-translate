import { useEffect, useMemo, useState } from 'react'
import {
  ArrowRightLeft,
  Bot,
  Check,
  Copy,
  Sparkles,
  Star,
  Trash2,
  Volume2,
} from 'lucide-react'
import { api, errorMessage } from '../api'
import { Alert, QuotaBar, Spinner } from '../components/ui'
import { LanguageSelect } from '../components/LanguageSelect'
import { useAuth } from '../context/AuthContext'
import { useConfig } from '../context/ConfigContext'
import { languageLabel } from '../utils'
import type { Language, QuotaInfo, Translation } from '../types'

const EMPTY_LANGUAGES: Language[] = []

interface TranslateResponse {
  translation: Translation
  warnings: string[]
  detected_source_language: string
  quota: QuotaInfo | null
}

interface TtsResponse {
  audio_url: string
  format: string
  characters: number
  quota: QuotaInfo | null
}

export default function TranslatePage() {
  const { config, loading: configLoading } = useConfig()
  const { user } = useAuth()

  const [sourceLang, setSourceLang] = useState('auto')
  const [targetLang, setTargetLang] = useState('en')
  const [initialized, setInitialized] = useState(false)
  const [text, setText] = useState('')
  const [mode, setMode] = useState('standard')
  const [alternatives, setAlternatives] = useState(false)
  const [grammarCorrection, setGrammarCorrection] = useState(false)
  const [explainWords, setExplainWords] = useState(true)
  const [context, setContext] = useState('')
  const [showAdvanced, setShowAdvanced] = useState(false)

  const [result, setResult] = useState<TranslateResponse | null>(null)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [copied, setCopied] = useState(false)
  const [speaking, setSpeaking] = useState(false)
  const [speakError, setSpeakError] = useState<string | null>(null)
  const [favoriteBusy, setFavoriteBusy] = useState(false)
  const [selectedExplanation, setSelectedExplanation] = useState<Record<string, unknown> | null>(null)

  useEffect(() => {
    if (!config || initialized) return
    const preferredSource = user?.settings?.preferred_source_language ?? 'auto'
    const preferredTarget = user?.settings?.preferred_target_language ?? 'en'
    const codes = new Set(config.languages.map((language) => language.code))
    setSourceLang(
      preferredSource === 'auto' || codes.has(preferredSource) ? preferredSource : 'auto',
    )
    setTargetLang(codes.has(preferredTarget) ? preferredTarget : (config.languages[0]?.code ?? 'en'))
    if (user?.settings?.formality_mode) {
      setMode(user.settings.formality_mode)
    }
    setInitialized(true)
  }, [config, user, initialized])

  const languages = config?.languages ?? EMPTY_LANGUAGES
  const featureEnabled = config?.features.text_translation !== false
  const providerReady = config?.capabilities.translation !== false
  const maxChars = config?.limits.text_max_chars ?? 10000
  const quota = result?.quota ?? config?.usage.text_translation ?? null

  const languageNames = useMemo(() => {
    const map = new Map<string, string>()
    for (const language of languages) {
      map.set(language.code, language.name)
    }
    return map
  }, [languages])

  const swapLanguages = () => {
    if (sourceLang === 'auto') {
      const nextTarget = sourceLang
      setSourceLang(targetLang)
      setTargetLang(nextTarget === 'auto' ? 'en' : (languages[0]?.code ?? 'en'))
    } else {
      setSourceLang(targetLang)
      setTargetLang(sourceLang)
    }
    setResult(null)
    setError(null)
  }

  const handleTranslate = async () => {
    if (!text.trim()) {
      setError('Please enter some text to translate.')
      return
    }
    if (sourceLang === targetLang) {
      setError('Source and target languages must be different.')
      return
    }
    setLoading(true)
    setError(null)
    setSelectedExplanation(null)
    setCopied(false)
    setSpeakError(null)
    try {
      const { data } = await api<TranslateResponse>('/translations', {
        method: 'POST',
        body: {
          text,
          source_language: sourceLang,
          target_language: targetLang,
          mode,
          alternatives,
          grammar_correction: grammarCorrection,
          explain_words: explainWords,
          context: context.trim() || null,
        },
      })
      setResult(data)
    } catch (err) {
      setError(errorMessage(err, 'Translation failed. Please try again.'))
    } finally {
      setLoading(false)
    }
  }

  const copyText = async (value: string) => {
    try {
      await navigator.clipboard.writeText(value)
    } catch {
      const area = document.createElement('textarea')
      area.value = value
      area.style.position = 'fixed'
      area.style.opacity = '0'
      document.body.appendChild(area)
      area.select()
      document.execCommand('copy')
      document.body.removeChild(area)
    }
    setCopied(true)
    window.setTimeout(() => setCopied(false), 1800)
  }

  const handleSpeak = async (translation: Translation) => {
    setSpeaking(true)
    setSpeakError(null)
    try {
      const { data } = await api<TtsResponse>('/text-to-speech', {
        method: 'POST',
        body: {
          text: translation.translated_text,
          language: translation.target_language,
          voice: user?.settings?.default_voice ?? config?.default_voice ?? undefined,
        },
      })
      const audio = new Audio(data.audio_url)
      await audio.play()
    } catch (err) {
      setSpeakError(errorMessage(err, 'Unable to play audio for this translation.'))
    } finally {
      setSpeaking(false)
    }
  }

  const toggleFavorite = async (translation: Translation) => {
    if (!user) return
    setFavoriteBusy(true)
    try {
      if (translation.is_favorite) {
        await api(`/translations/${translation.id}/favorite`, { method: 'DELETE' })
      } else {
        await api(`/translations/${translation.id}/favorite`, { method: 'POST', body: {} })
      }
      setResult((prev) =>
        prev
          ? {
              ...prev,
              translation: {
                ...prev.translation,
                is_favorite: !prev.translation.is_favorite,
              },
            }
          : prev,
      )
    } catch (err) {
      setError(errorMessage(err, 'Unable to update favorite.'))
    } finally {
      setFavoriteBusy(false)
    }
  }

  if (configLoading && !config) {
    return (
      <div className="container page">
        <Spinner size={24} />
      </div>
    )
  }

  return (
    <div className="container page">
      <div className="page-header">
        <div>
          <h1 className="page-title">Translate text</h1>
          <p className="page-subtitle">
            Enter text, choose languages and get an instant AI translation.
          </p>
        </div>
        {quota && (
          <div className="header-quota">
            <QuotaBar used={quota.used} limit={quota.limit} label="Daily text quota" />
          </div>
        )}
      </div>

      {!featureEnabled && (
        <Alert kind="warning">
          Text translation is currently disabled by the administrator.
        </Alert>
      )}
      {!providerReady && (
        <Alert kind="warning">
          The local AI engine is not ready. Start it with <code>cd python-ai-service && python3 main.py</code> (no API key needed).
        </Alert>
      )}

      <div className="card translate-card">
        <div className="translate-lang-row">
          <div className="form-group">
            <label className="label" htmlFor="source-lang">
              From
            </label>
            <LanguageSelect
              id="source-lang"
              languages={languages}
              value={sourceLang}
              onChange={(value) => {
                setSourceLang(value)
                setResult(null)
              }}
              includeAuto
              disabled={loading}
            />
          </div>
          <button
            type="button"
            className="btn btn-secondary swap-btn"
            onClick={swapLanguages}
            title="Swap languages"
            aria-label="Swap languages"
            disabled={loading}
          >
            <ArrowRightLeft size={18} />
          </button>
          <div className="form-group">
            <label className="label" htmlFor="target-lang">
              To
            </label>
            <LanguageSelect
              id="target-lang"
              languages={languages}
              value={targetLang}
              onChange={(value) => {
                setTargetLang(value)
                setResult(null)
              }}
              disabled={loading}
            />
          </div>
        </div>

        <div className="translate-grid">
          <div className="translate-pane">
            <div className="pane-head">
              <label className="label" htmlFor="source-text">
                Source text
              </label>
              <span className="muted small">
                {text.length.toLocaleString()} / {maxChars.toLocaleString()}
              </span>
            </div>
            <textarea
              id="source-text"
              className="textarea translate-textarea"
              value={text}
              onChange={(event) => setText(event.target.value.slice(0, maxChars))}
              placeholder="Type or paste text here…"
              disabled={loading}
              rows={8}
            />
            <div className="pane-actions">
              <button
                type="button"
                className="btn btn-ghost btn-sm"
                onClick={() => {
                  setText('')
                  setResult(null)
                  setError(null)
                }}
                disabled={loading || !text}
              >
                <Trash2 size={14} /> Clear
              </button>
            </div>
          </div>

          <div className="translate-pane result-pane">
            <div className="pane-head">
              <span className="label">Translation</span>
              {result && (
                <span className="badge badge-info">
                  {languageLabel(
                    languageNames.get(result.detected_source_language) ??
                      result.detected_source_language,
                  )}{' '}
                  →{' '}
                  {languageLabel(
                    languageNames.get(result.translation.target_language) ??
                      result.translation.target_language,
                  )}
                </span>
              )}
            </div>
            {result ? (
              <div className="translation-output">
                <p className="translated-text">{result.translation.translated_text}</p>
                {result.translation.corrected_text && (
                  <div className="result-section">
                    <h4>Corrected source text</h4>
                    <p>{result.translation.corrected_text}</p>
                  </div>
                )}
                {result.translation.alternatives.length > 0 && (
                  <div className="result-section">
                    <h4>Alternatives</h4>
                    <ul className="bullet-list">
                      {result.translation.alternatives.map((alternative, index) => (
                        <li key={`${index}-${alternative}`}>{alternative}</li>
                      ))}
                    </ul>
                  </div>
                )}
                {result.translation.grammar_notes.length > 0 && (
                  <div className="result-section">
                    <h4>Grammar notes</h4>
                    <ul className="bullet-list">
                      {result.translation.grammar_notes.map((note, index) => (
                        <li key={`${index}-${note}`}>{note}</li>
                      ))}
                    </ul>
                  </div>
                )}
                {result.translation.word_explanations.length > 0 && (
                  <div className="result-section">
                    <h4>Word meanings (easy to understand)</h4>
                    <p className="muted small" style={{ marginTop: 4, marginBottom: 10 }}>
                      Simple explanations for each word or phrase. Slang and casual words are explained in plain language.
                    </p>
                    <div className="word-explanations" style={{ display: 'grid', gap: 10 }}>
                      {result.translation.word_explanations.map((item, index) => {
                        const term = String(item.term ?? item.word ?? item.phrase ?? '')
                        const meaning = String(item.meaning ?? item.explanation ?? item.definition ?? '')
                        const pos = String(item.part_of_speech ?? item.type ?? '')
                        const extra = Object.entries(item)
                          .filter(([k]) => !['term', 'word', 'phrase', 'meaning', 'explanation', 'definition', 'part_of_speech', 'type'].includes(k))
                          .map(([, v]) => String(v))
                          .filter(Boolean)
                          .join(' · ')
                        return (
                          <button
                            type="button"
                            className="word-chip"
                            key={index}
                            onClick={() => setSelectedExplanation({ term, meaning, pos, ...item })}
                            style={{ width: '100%', textAlign: 'left', cursor: 'pointer', padding: '10px 12px', borderRadius: 10, border: '1px solid rgba(0,0,0,0.08)', background: 'rgba(0,0,0,0.02)' }}
                          >
                            <div style={{ fontWeight: 700, marginBottom: 4 }}>
                              {term || `Word ${index + 1}`}
                              {pos ? <span style={{ fontWeight: 500, opacity: 0.7 }}> ({pos})</span> : null}
                            </div>
                            <div style={{ lineHeight: 1.5 }}>
                              {meaning || extra || 'Meaning shown in context of the translation.'}
                            </div>
                          </button>
                        )
                      })}
                    </div>
                  </div>
                )}
                {selectedExplanation && (
                  <div className="result-section" style={{ borderLeft: '3px solid var(--primary)', paddingLeft: 14 }}>
                    <h4>{String(selectedExplanation.term || 'Expression')} — explanation</h4>
                    <p>{String(selectedExplanation.meaning || 'Meaning shown in context.')}</p>
                    {String(selectedExplanation.example || '').trim() && (
                      <p className="muted small"><strong>Example:</strong> {String(selectedExplanation.example)}</p>
                    )}
                    {context.trim() && <p className="muted small"><strong>Context:</strong> {context}</p>}
                    <button type="button" className="btn btn-ghost btn-sm" onClick={() => setSelectedExplanation(null)}>Close</button>
                  </div>
                )}
                {result.warnings.length > 0 && (
                  <div className="result-section">
                    {result.warnings.map((warning, index) => (
                      <Alert key={index} kind="warning">
                        {warning}
                      </Alert>
                    ))}
                  </div>
                )}
                <div className="result-meta muted small">
                  {result.translation.provider && (
                    <span>
                      Provider: {result.translation.provider}
                      {result.translation.model ? ` · ${result.translation.model}` : ''}
                    </span>
                  )}
                  <span>{result.translation.word_count} words</span>
                </div>
              </div>
            ) : (
              <div className="result-placeholder">
                <Sparkles size={26} />
                <p>Your translation will appear here.</p>
              </div>
            )}

            {result && (
              <div className="pane-actions result-actions">
                <button
                  type="button"
                  className="btn btn-secondary btn-sm"
                  onClick={() => void copyText(result.translation.translated_text)}
                >
                  {copied ? <Check size={15} /> : <Copy size={15} />}
                  {copied ? 'Copied' : 'Copy'}
                </button>
                <button
                  type="button"
                  className="btn btn-secondary btn-sm"
                  onClick={() => void handleSpeak(result.translation)}
                  disabled={speaking}
                >
                  {speaking ? <Spinner size={15} /> : <Volume2 size={15} />}
                  Listen
                </button>
                {user ? (
                  <button
                    type="button"
                    className={`btn btn-sm ${result.translation.is_favorite ? 'btn-primary' : 'btn-secondary'}`}
                    onClick={() => void toggleFavorite(result.translation)}
                    disabled={favoriteBusy}
                  >
                    <Star
                      size={15}
                      fill={result.translation.is_favorite ? 'currentColor' : 'none'}
                    />
                    {result.translation.is_favorite ? 'Favorited' : 'Favorite'}
                  </button>
                ) : null}
              </div>
            )}
            {speakError && <Alert kind="error">{speakError}</Alert>}
          </div>
        </div>

        {error && (
          <Alert kind="error" onRetry={handleTranslate}>
            {error}
          </Alert>
        )}

        <div className="translate-options">
          <button
            type="button"
            className="btn btn-ghost btn-sm"
            onClick={() => setShowAdvanced((value) => !value)}
          >
            <Bot size={15} /> {showAdvanced ? 'Hide' : 'Show'} advanced options
          </button>
          <div className="translate-submit">
            <select
              className="input select mode-select"
              value={mode}
              onChange={(event) => setMode(event.target.value)}
              aria-label="Translation mode"
              disabled={loading}
            >
              {(config?.modes ?? ['standard']).map((option) => (
                <option key={option} value={option}>
                  {{
                    standard: 'Standard',
                    natural_conversation: 'Natural Conversation',
                    slang_internet: 'Slang and Internet Language',
                    professional: 'Professional',
                    academic: 'Academic',
                    social_media: 'Social Media',
                    formal: 'Formal',
                    informal: 'Informal',
                    casual: 'Casual',
                  }[option] ?? option}
                </option>
              ))}
            </select>
            <button
              type="button"
              className="btn btn-primary btn-lg"
              onClick={() => void handleTranslate()}
              disabled={loading || !text.trim() || !featureEnabled}
            >
              {loading ? (
                <>
                  <Spinner size={18} /> Translating…
                </>
              ) : (
                <>
                  <Sparkles size={17} /> Translate
                </>
              )}
            </button>
          </div>
        </div>

        {showAdvanced && (
          <div className="advanced-panel">
            <div className="checkbox-grid">
              <label className="checkbox">
                <input
                  type="checkbox"
                  checked={alternatives}
                  onChange={(event) => setAlternatives(event.target.checked)}
                />
                <span>Show alternative translations</span>
              </label>
              <label className="checkbox">
                <input
                  type="checkbox"
                  checked={grammarCorrection}
                  onChange={(event) => setGrammarCorrection(event.target.checked)}
                />
                <span>Correct source grammar</span>
              </label>
              <label className="checkbox">
                <input
                  type="checkbox"
                  checked={explainWords}
                  onChange={(event) => setExplainWords(event.target.checked)}
                />
                <span>Explain key words</span>
              </label>
            </div>
            <div className="form-group">
              <label className="label" htmlFor="translate-context">
                Context (optional)
              </label>
              <input
                id="translate-context"
                className="input"
                value={context}
                onChange={(event) => setContext(event.target.value.slice(0, 300))}
                list="translation-context-options"
                placeholder="e.g. Conversation between friends, workplace communication…"
                maxLength={300}
              />
              <datalist id="translation-context-options">
                <option value="Conversation between friends" />
                <option value="Workplace communication" />
                <option value="Romantic conversation" />
                <option value="Gaming conversation" />
                <option value="Social media comments" />
                <option value="School or academic writing" />
              </datalist>
            </div>
          </div>
        )}
      </div>

      {null}
    </div>
  )
}
