import { useEffect, useState } from 'react'
import { Bookmark, Copy, History, Search, Sparkles } from 'lucide-react'
import { api, errorMessage } from '../api'
import { Alert, Spinner } from '../components/ui'
import { LanguageSelect } from '../components/LanguageSelect'
import { useConfig } from '../context/ConfigContext'

interface Explanation {
  original: string
  main_meaning: string
  easy_english: string
  khmer_explanation: string
  translation: string
  examples: string[]
  similar_words: string[]
  opposites: string[]
  pronunciation: string
  formality: string
  common_situations: string[]
  ambiguous: boolean
  likely_meaning: string | null
}

const VOCAB_KEY = 'linguaai-vocabulary'
const HISTORY_KEY = 'linguaai-word-history'

export default function WordExplainerPage() {
  const { config } = useConfig()
  const [text, setText] = useState('')
  const [target, setTarget] = useState('km')
  const [context, setContext] = useState('')
  const [mode, setMode] = useState('natural_conversation')
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [result, setResult] = useState<Explanation | null>(null)
  const [copied, setCopied] = useState(false)
  const [history, setHistory] = useState<string[]>([])
  const [vocabulary, setVocabulary] = useState<string[]>([])

  useEffect(() => {
    setHistory(JSON.parse(localStorage.getItem(HISTORY_KEY) ?? '[]'))
    setVocabulary(JSON.parse(localStorage.getItem(VOCAB_KEY) ?? '[]'))
  }, [])

  const explain = async () => {
    if (!text.trim()) {
      setError('Enter a word, phrase, slang expression, or sentence.')
      return
    }
    setLoading(true)
    setError(null)
    try {
      const { data } = await api<Explanation>('/language/explain', {
        method: 'POST',
        body: {
          text: text.trim(),
          target_language: target,
          context: context.trim(),
          mode,
        },
      })
      setResult(data)
      const nextHistory = [text.trim(), ...history.filter((item) => item !== text.trim())].slice(0, 20)
      setHistory(nextHistory)
      localStorage.setItem(HISTORY_KEY, JSON.stringify(nextHistory))
    } catch (err) {
      setError(errorMessage(err, 'Unable to explain this expression.'))
    } finally {
      setLoading(false)
    }
  }

  const copyResult = async () => {
    if (!result) return
    await navigator.clipboard.writeText([
      result.original,
      `Meaning: ${result.main_meaning}`,
      `Easy English: ${result.easy_english}`,
      `Khmer: ${result.khmer_explanation}`,
      `Translation: ${result.translation}`,
    ].join('\n'))
    setCopied(true)
    window.setTimeout(() => setCopied(false), 1500)
  }

  const saveVocabulary = () => {
    if (!result) return
    const next = [result.original, ...vocabulary.filter((item) => item !== result.original)].slice(0, 100)
    setVocabulary(next)
    localStorage.setItem(VOCAB_KEY, JSON.stringify(next))
  }

  const modeLabels: Record<string, string> = {
    natural_conversation: 'Natural conversation',
    slang_internet: 'Slang and internet language',
    professional: 'Professional',
    academic: 'Academic',
    social_media: 'Social media',
    standard: 'Standard',
  }

  return (
    <div className="container page">
      <div className="page-heading">
        <div>
          <h1>AI Word Explainer</h1>
          <p>Understand slang, idioms, difficult words and expressions in context.</p>
        </div>
      </div>

      <div className="card" style={{ padding: 18, marginBottom: 18 }}>
        <div className="form-group">
          <label className="label" htmlFor="word-input">Word, phrase or sentence</label>
          <div style={{ display: 'flex', gap: 10 }}>
            <input
              id="word-input"
              className="input"
              value={text}
              onChange={(event) => setText(event.target.value)}
              onKeyDown={(event) => {
                if (event.key === 'Enter') void explain()
              }}
              placeholder="Try “ghosted”, “piece of cake”, or “rizz”…"
            />
            <button className="btn btn-primary" type="button" onClick={() => void explain()} disabled={loading || !text.trim()}>
              {loading ? <Spinner size={16} /> : <Search size={16} />}
              Explain
            </button>
          </div>
        </div>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))', gap: 12 }}>
          <div className="form-group">
            <label className="label" htmlFor="explainer-language">Translate into</label>
            {config?.languages?.length ? (
              <LanguageSelect
                id="explainer-language"
                value={target}
                languages={config.languages}
                onChange={setTarget}
              />
            ) : (
              <select id="explainer-language" className="input select" value={target} onChange={(event) => setTarget(event.target.value)}>
                <option value="km">Khmer</option>
                <option value="en">English</option>
              </select>
            )}
          </div>
          <div className="form-group">
            <label className="label" htmlFor="explainer-mode">Understanding mode</label>
            <select id="explainer-mode" className="input select" value={mode} onChange={(event) => setMode(event.target.value)}>
              {Object.entries(modeLabels).map(([value, label]) => (
                <option key={value} value={value}>{label}</option>
              ))}
            </select>
          </div>
        </div>
        <div className="form-group" style={{ marginTop: 12 }}>
          <label className="label" htmlFor="explainer-context">Context (optional)</label>
          <input
            id="explainer-context"
            className="input"
            value={context}
            onChange={(event) => setContext(event.target.value.slice(0, 300))}
            placeholder="Friends, workplace, gaming, romantic chat, school, social media…"
          />
        </div>
        {error && <Alert kind="error">{error}</Alert>}
      </div>

      {result && (
        <div style={{ display: 'grid', gridTemplateColumns: 'minmax(0, 2fr) minmax(220px, 1fr)', gap: 18 }}>
          <div className="card" style={{ padding: 18 }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12 }}>
              <div>
                <span className="muted small">Original expression</span>
                <h2 style={{ marginTop: 4 }}>{result.original}</h2>
              </div>
              <span className="badge">{result.formality}</span>
            </div>

            {result.ambiguous && (
              <Alert kind="warning">
                {result.likely_meaning ?? 'The meaning is ambiguous without more context.'}
              </Alert>
            )}

            <div className="result-section">
              <h4>Main meaning</h4>
              <p>{result.main_meaning}</p>
            </div>
            <div className="result-section">
              <h4>Simple explanation</h4>
              <p>{result.easy_english}</p>
            </div>
            <div className="result-section">
              <h4>Khmer explanation</h4>
              <p>{result.khmer_explanation}</p>
            </div>
            {result.examples.length > 0 && (
              <div className="result-section">
                <h4>Examples</h4>
                <ul className="bullet-list">{result.examples.map((item, index) => <li key={index}>{item}</li>)}</ul>
              </div>
            )}
            {(result.similar_words.length > 0 || result.opposites.length > 0) && (
              <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))', gap: 12 }}>
                {result.similar_words.length > 0 && (
                  <div className="card" style={{ padding: 12 }}>
                    <h4>Similar</h4>
                    <p className="muted">{result.similar_words.join(', ')}</p>
                  </div>
                )}
                {result.opposites.length > 0 && (
                  <div className="card" style={{ padding: 12 }}>
                    <h4>Opposites</h4>
                    <p className="muted">{result.opposites.join(', ')}</p>
                  </div>
                )}
              </div>
            )}
            <div className="pane-actions">
              <button className="btn btn-secondary" type="button" onClick={() => void copyResult()}>
                <Copy size={15} /> {copied ? 'Copied' : 'Copy'}
              </button>
              <button className="btn btn-secondary" type="button" onClick={saveVocabulary}>
                <Bookmark size={15} /> Save to vocabulary
              </button>
            </div>
          </div>

          <aside className="card" style={{ padding: 18 }}>
            <h3><History size={16} /> Recent searches</h3>
            {history.length === 0 ? (
              <p className="muted">No word history yet.</p>
            ) : (
              <div style={{ display: 'grid', gap: 8 }}>
                {history.map((item) => (
                  <button
                    key={item}
                    type="button"
                    className="btn btn-ghost"
                    onClick={() => setText(item)}
                    style={{ justifyContent: 'flex-start' }}
                  >
                    <Sparkles size={14} /> {item}
                  </button>
                ))}
              </div>
            )}
            <h3 style={{ marginTop: 20 }}><Bookmark size={16} /> Vocabulary</h3>
            {vocabulary.length === 0 ? (
              <p className="muted">Saved words will appear here.</p>
            ) : (
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8 }}>
                {vocabulary.map((item) => <span className="badge" key={item}>{item}</span>)}
              </div>
            )}
          </aside>
        </div>
      )}
    </div>
  )
}
