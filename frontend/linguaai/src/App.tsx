import { useState, useEffect } from 'react'
import { Link } from 'react-router-dom'
import './App.css'

// Inline SVG icons (no external icon library dependency)
const InfoIcon = () => (
  <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
    <circle cx="12" cy="12" r="10" />
    <path d="m9 12-2 2 4 4" />
  </svg>
)

const TranslationWorkspace = () => {
  const [sourceLang, setSourceLang] = useState('auto')
  const [targetLang, setTargetLang] = useState('en')
  const [text, setText] = useState('')
  const [translated, setTranslated] = useState<string>('')
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [quota, setQuota] = useState({ used: 0, limit: 150, remaining: 150 })

  const handleTranslate = async () => {
    if (!text.trim()) {
      setError('Please enter text to translate')
      return
    }
    setLoading(true)
    setError(null)
    try {
      const hasToken = typeof window !== 'undefined' && window.localStorage.getItem('token')
      const response = await fetch('/api/v1/translations', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          ...(hasToken ? { Authorization: `Bearer ${window.localStorage.getItem('token')}` } : {}),
        },
        body: JSON.stringify({
          text,
          source_language: sourceLang,
          target_language: targetLang,
        }),
      })

      if (!response.ok) {
        const errorData = await response.json()
        setError(errorData.error?.message || 'Translation failed')
        return
      }

      const data = await response.json()
      setTranslated(data.data?.translation?.translated_text || '')
      setQuota(data.data?.quota || { used: 0, limit: 150, remaining: 150 })
      setError(null)
    } catch (err) {
      setError('Network error or AI provider not configured')
    } finally {
      setLoading(false)
    }
  }

  const copyToClipboard = async (txt: string) => {
    try {
      await navigator.clipboard.writeText(txt)
    } catch {
      const textarea = document.createElement('textarea')
      textarea.value = txt
      textarea.select()
      document.body.appendChild(textarea)
      document.execCommand('copy')
      document.body.removeChild(textarea)
    }
  }

  // Determine button label based on loading state
  const translateButtonLabel = loading ? (
    <span className="align-middle inline-block mr-2">
      <svg className="h-4 w-4 animate-spin" viewBox="0 0 24 24">
        <circle cx="12" cy="12" r="10" fill="none" stroke="currentColor" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" />
      </svg>
      Translating...
    </span>
  ) : (
    <span>Translate</span>
  )

  return (
    <section className="p-6">
      <h2 className="mb-4 text-xl font-bold">Text Translation</h2>

      <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
        <div>
          <label className="block text-sm font-medium mb-2">Source Language</label>
          <select
            className="w-full rounded border px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary"
            onChange={(e) => setSourceLang(e.target.value)}
          >
            <option value="auto">Auto-detect</option>
            <option value="en">English</option>
            <option value="km">Khmer</option>
            <option value="fr">French</option>
            <option value="de">German</option>
            <option value="es">Spanish</option>
            <option value="zh-CN">Chinese (Simplified)</option>
            <option value="ja">Japanese</option>
            <option value="ko">Korean</option>
          </select>
        </div>
        <div>
          <label className="block text-sm font-medium mb-2">Target Language</label>
          <select
            className="w-full rounded border px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary"
            onChange={(e) => setTargetLang(e.target.value)}
          >
            <option value="en">English</option>
            <option value="km">Khmer</option>
            <option value="fr">French</option>
            <option value="de">German</option>
            <option value="es">Spanish</option>
            <option value="zh-CN">Chinese (Simplified)</option>
            <option value="ja">Japanese</option>
            <option value="ko">Korean</option>
          </select>
        </div>
      </div>

      <div className="mb-4">
        <label className="block text-sm font-medium mb-2">Enter text to translate</label>
        <textarea
          className="w-full rounded border px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary min-h-[120px] resize-y"
          value={text}
          onChange={(e) => setText(e.target.value)}
          placeholder="Type or paste text here..."
          disabled={loading}
        ></textarea>
        {error && <p className="mt-2 text-red-600 text-sm">{error}</p>}
      </div>

      <div className="flex gap-3">
        <button
          onClick={handleTranslate}
          className="flex-1 flex py-3 rounded border transition-colors"
          disabled={loading || !text.trim()}
        >
          {translateButtonLabel}
        </button>
        <button
          onClick={() => copyToClipboard(translated || '')}
          className="flex-1 py-3 rounded border transition-colors opacity-50 cursor-not-allowed disabled:opacity-100"
          disabled={!translated}
        >
          Copy
        </button>
      </div>

      {translated && (
        <div className="mt-6 p-4 rounded bg-muted">
          <h3 className="font-medium mb-2">Translation Result</h3>
          <p className="whitespace-pre-wrap">{translated}</p>
          <p className="text-xs text-muted-ctr mt-2">
            Detected: {sourceLang} &rarr; Target: {targetLang}
          </p>
        </div>
      )}

      <div className="mt-6 text-sm text-muted-ctr">
        {quota.used !== undefined && <div>Used: {quota.used}/{quota.limit} &bull; Remaining: {quota.remaining}</div>}
      </div>
    </section>
  )
}

const FeaturesSection = () => (
  <section className="py-12">
    <div className="max-w-6xl mx-auto px-6">
      <h2 className="text-3xl font-bold mb-8">Platform Features</h2>
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        <div className="group rounded-xl border p-6 hover:border-primary transition-colors">
          <div className="w-12 h-12 rounded-xl flex items-center justify-center group-hover:bg-primary/10 transition-colors mb-4">
            <svg viewBox="0 0 24 24" className="w-6 h-6 text-primary"><path d="M12 2L2 7l10 5 10-5-10-5z"/></svg>
          </div>
          <h3 className="font-semibold mb-2">Text Translation</h3>
          <p className="text-muted-max group-hover:text-primary transition-colors">
            Translate text between 100+ languages with AI-powered accuracy.
          </p>
        </div>
        <div className="group rounded-xl border p-6 hover:border-primary transition-colors">
          <div className="w-12 h-12 rounded-xl flex items-center justify-center group-hover:bg-primary/10 transition-colors mb-4">
            <svg viewBox="0 0 24 24" className="w-6 h-6"><path d="M21 15v2a2 2 0 01-2 2H5a2 2 0 01-2-2v-2M21 3a2 2 0 00-2-2H5a2 2 0 00-2 2v2M10 7a2 2 0 012 2h2a2 2 0 012-2h-2m0 4a2 2 0 012 2h-2a2 2 0 100-4h2m-5-5a2 2 0 002 2h2a2 2 0 002-2h-2m5 5a2 2 0 01-2 2h-2a2 2 0 110-4h2a2 2 0 012 2z"/></svg>
          </div>
          <h3 className="font-semibold mb-2">Image Translation</h3>
          <p className="text-muted-max group-hover:text-primary transition-colors">
            Upload images with text and translate them using OCR and AI.
          </p>
        </div>
        <div className="group rounded-xl border p-6 hover:border-primary transition-colors">
          <div className="w-12 h-12 rounded-xl flex items-center justify-center group-hover:bg-primary/10 transition-colors mb-4">
            <svg viewBox="0 0 24 24" className="w-6 h-6"><path d="M12 2L2 7l10 5 10-5-10-5z"/></svg>
          </div>
          <h3 className="font-semibold mb-2">Voice Translation</h3>
          <p className="text-muted-max group-hover:text-primary transition-colors">
            Real-time speech translation with microphone input.
          </p>
        </div>
        <div className="group rounded-xl border p-6 hover:border-primary transition-colors">
          <div className="w-12 h-12 rounded-xl flex items-center justify-center group-hover:bg-primary/10 transition-colors mb-4">
            <svg viewBox="0 0 24 24" className="w-6 h-6"><path d="M14 2H6a2 2 0 00-2 2v20a2 2 0 002 2h12a2 2 0 002-2V4c0-1.1-.9-2-2-2zm-4 16H8v2h8v-2zM7 3H5c-1 0-2 1-2 2v20c0 1 1 2 2 2h14c1 0 2-1 2-2V7c0-1-1-2-2-2h-2zm2 20H5V7h14v18z"/></svg>
          </div>
          <h3 className="font-semibold mb-2">Document Translation</h3>
          <p className="text-muted-max group-hover:text-primary transition-colors">
            PDF, DOCX, PPTX and TXT document translation preserving formatting.
          </p>
        </div>
        <div className="group rounded-xl border p-6 hover:border-primary transition-colors">
          <div className="w-12 h-12 rounded-xl flex items-center justify-center group-hover:bg-primary/10 transition-colors mb-4">
            <svg viewBox="0 0 24 24" className="w-6 h-6 text-primary"><path d="M8 16.5L12 8l4 4-4 4H8zM4 4h16c1.1 0 2 .9 2 2v2c0 1.1-.9 2-2 2H6c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/></svg>
          </div>
          <h3 className="font-semibold mb-2">AI Assistant</h3>
          <p className="text-muted-max group-hover:text-primary transition-colors">
            Get help with translations, explain words, rephrase, and grammar advice.
          </p>
        </div>
        <div className="group rounded-xl border p-6 hover:border-primary transition-colors">
          <div className="w-12 h-12 rounded-xl flex items-center justify-center group-hover:bg-primary/10 transition-colors mb-4">
            <svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
          </div>
          <h3 className="font-semibold mb-2">History</h3>
          <p className="text-muted-max group-hover:text-primary transition-colors">
            Save and manage your translation history across devices.
          </p>
        </div>
      </div>
    </div>
  </section>
)

const HeroSection = () => (
  <section className="hero-section">
    <div className="hero-content">
      <h1 className="hero-title">Break Language Barriers with AI</h1>
      <p className="hero-desc">
        Premium translation platform powered by artificial intelligence.
        Translate text, images, documents, and voice in over 100 languages.
      </p>
      <div className="hero-buttons">
        <Link to="/translate" className="btn-primary">
          Start Translating
        </Link>
        <Link to="/features" className="btn-secondary">
          Explore Features
        </Link>
      </div>
    </div>
    <div className="hero-visual">
      <div className="hero-shape">
        <svg viewBox="0 0 24 24" className="w-64 h-64 opacity-20">
          <path d="M12 2L2 7l10 5 10-5-10-5z" />
          <path d="M2 17l10 5 10-5" />
          <path d="M2 12l10 5 10-5" />
        </svg>
      </div>
    </div>
  </section>
)

const AboutSection = () => (
  <section className="py-12">
    <div className="max-w-6xl mx-auto px-6">
      <h2 className="text-3xl font-bold mb-8">About LinguaAI</h2>
      <p className="text-lg text-muted-max max-w-2xl">
        We break language barriers using artificial intelligence. Our platform supports
        over 100 languages for text, image, document, and voice translation.
      </p>
    </div>
  </section>
)

export default function App() {
  const [quota, setQuota] = useState({ used: 0, limit: 150, remaining: 150 })

  // Initialize translation state on mount
  useEffect(() => {
    if (typeof window !== 'undefined') {
      const savedQuota = localStorage.getItem('lingua_quota')
      if (savedQuota) {
        setQuota(JSON.parse(savedQuota))
      }
    }
  }, [])

  // Save quota on state change
  useEffect(() => {
    if (typeof window !== 'undefined') {
      localStorage.setItem('lingua_quota', JSON.stringify(quota))
    }
  }, [quota])

  return (
    <div className="min-h-screen bg-background text-foreground">
      <header className="navbar">
        <div className="navbar-left">
          <Link to="/" className="navbar-logo">
            <span className="icon"><InfoIcon /></span>LinguaAI
          </Link>
        </div>
        <ul className="navbar-links">
          <li><Link to="/">Home</Link></li>
          <li><Link to="/translate">Translate</Link></li>
          <li><Link to="/features">Features</Link></li>
          <li><Link to="/about">About</Link></li>
        </ul>
        <div className="navbar-actions">
          {typeof window !== 'undefined' && window.localStorage.getItem('token') ? (
            <button className="navbar-btn navbar-profile">Profile</button>
          ) : (
            <Link to="/auth" className="navbar-btn">Login</Link>
          )}
        </div>
      </header>

      <main className="min-h-screen">
        <HeroSection />
        <TranslationWorkspace />
        <FeaturesSection />
        <AboutSection />
      </main>

      <footer>
        <div className="footer-container">
          <div className="footer-links">
            <Link to="/" className="footer-link">Home</Link>
            <Link to="/features" className="footer-link">Features</Link>
            <Link to="/about" className="footer-link">About</Link>
            <Link to="/auth" className="footer-link">Login</Link>
          </div>
          <div className="footer-bottom">
            <p>2026 LinguaAI. All rights reserved.</p>
            <p>Privacy · Terms</p>
          </div>
        </div>
      </footer>
    </div>
  )
}
