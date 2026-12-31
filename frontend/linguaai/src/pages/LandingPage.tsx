import { Link } from 'react-router-dom'
import {
  ArrowRight,
  Bot,
  FileText,
  Image as ImageIcon,
  Languages,
  Mic,
  ShieldCheck,
  Sparkles,
  Star,
  History,
} from 'lucide-react'
import { useAuth } from '../context/AuthContext'
import { useConfig } from '../context/ConfigContext'
import { Alert } from '../components/ui'

const FEATURES = [
  {
    key: 'text_translation',
    icon: Languages,
    title: 'Text Translation',
    description: 'Translate text across 100+ languages with AI-powered accuracy, alternatives and grammar notes.',
    to: '/translate',
  },
  {
    key: 'voice_translation',
    icon: Mic,
    title: 'Voice Translation',
    description: 'Upload or record speech and get a transcript with translated text and synthesized audio.',
    to: '/voice',
  },
  {
    key: 'image_translation',
    icon: ImageIcon,
    title: 'Image Translation',
    description: 'Upload an image containing text and get OCR text plus a translated image.',
    to: '/image',
  },
  {
    key: 'document_translation',
    icon: FileText,
    title: 'Document Translation',
    description: 'Translate PDF, DOCX, PPTX, XLSX and TXT documents while preserving layout.',
    to: '/documents',
  },
  {
    key: 'ai_assistant',
    icon: Bot,
    title: 'AI Assistant',
    description: 'Ask questions about translations, rephrase text and get grammar advice in conversation.',
    to: '/assistant',
  },
  {
    key: 'history',
    icon: History,
    title: 'History & Favorites',
    description: 'Keep your translation history in sync and save your favorite phrases for later.',
    to: '/history',
  },
]

export default function LandingPage() {
  const { config } = useConfig()
  const { user } = useAuth()

  const languages = config?.languages ?? []
  const popular = languages.filter((language) => language.is_popular).slice(0, 14)
  const enabledCount = FEATURES.filter((feature) => !config || config.features[feature.key] !== false).length
  const providerReady = config?.capabilities.translation !== false

  return (
    <div className="landing">
      <section className="hero">
        <div className="hero-glow" aria-hidden="true" />
        <div className="container hero-inner">
          <div className="hero-copy">
            <span className="eyebrow">
              <Sparkles size={14} /> AI-powered language platform
            </span>
            <h1>
              Break language barriers <span className="gradient-text">without the friction.</span>
            </h1>
            <p className="hero-lead">
              Translate text, voice, images and documents in {languages.length || '100+'} languages.
              LinguaAI brings translation, speech and an AI assistant into one clean workspace.
            </p>
            <div className="hero-actions">
              <Link to="/translate" className="btn btn-primary btn-lg">
                Start translating <ArrowRight size={18} />
              </Link>
              {user ? (
                <Link to="/dashboard" className="btn btn-secondary btn-lg">
                  Open dashboard
                </Link>
              ) : (
                <Link to="/auth" className="btn btn-secondary btn-lg">
                  Create free account
                </Link>
              )}
            </div>
            <div className="hero-meta">
              <span>
                <strong>{languages.length || 80}+</strong> languages
              </span>
              <span>
                <strong>{enabledCount}</strong> tools enabled
              </span>
              <span>
                <ShieldCheck size={15} /> Private file storage
              </span>
            </div>
          </div>

          <div className="hero-panel" aria-hidden="true">
            <div className="hero-card">
              <div className="hero-card-head">
                <span className="dot dot-red" />
                <span className="dot dot-yellow" />
                <span className="dot dot-green" />
                <span className="hero-card-title">Live translation</span>
              </div>
              <div className="hero-preview-row">
                <span className="lang-pill">English</span>
                <ArrowRight size={14} />
                <span className="lang-pill">ភាសាខ្មែរ</span>
              </div>
              <p className="hero-preview-source">Good morning! How can I help you today?</p>
              <p className="hero-preview-result">អរុណសួស្តី! តើខ្ញុំអាចជួយអ្នកយ៉ាងដូចម្តេចនៅថ្ងៃនេះ?</p>
              <div className="hero-preview-footer">
                <span className="badge badge-success">AI translated</span>
                <span className="muted small">Text · Voice · Image · Docs</span>
              </div>
            </div>
          </div>
        </div>
      </section>

      {!providerReady && (
        <div className="container section-tight">
          <Alert kind="warning">
            <strong>Translation provider not configured yet.</strong> Add an OpenAI or Google
            Translate API key in Admin → Providers to enable live translations.
          </Alert>
        </div>
      )}

      <section className="section">
        <div className="container">
          <div className="section-head">
            <div>
              <span className="eyebrow">Everything in one place</span>
              <h2>One workspace for every translation task</h2>
            </div>
            <p>
              Switch between tools without losing context. Your account keeps history, favorites and
              usage in sync.
            </p>
          </div>
          <div className="feature-grid">
            {FEATURES.map((feature) => {
              const Icon = feature.icon
              const enabled = !config || config.features[feature.key] !== false
              return (
                <Link key={feature.key} to={feature.to} className="feature-card">
                  <div className="feature-icon">
                    <Icon size={22} />
                  </div>
                  <div className="feature-card-body">
                    <div className="feature-title-row">
                      <h3>{feature.title}</h3>
                      {!enabled && <span className="badge badge-danger">Disabled</span>}
                    </div>
                    <p>{feature.description}</p>
                  </div>
                  <ArrowRight size={16} className="feature-arrow" />
                </Link>
              )
            })}
          </div>
        </div>
      </section>

      {popular.length > 0 && (
        <section className="section section-muted">
          <div className="container">
            <div className="section-head compact">
              <div>
                <span className="eyebrow">Popular languages</span>
                <h2>Translate to and from the languages you use</h2>
              </div>
            </div>
            <div className="chip-grid">
              {popular.map((language) => (
                <Link
                  key={language.code}
                  to="/translate"
                  className="language-chip"
                  title={`Translate ${language.name}`}
                >
                  <span className="language-flag">{language.flag_emoji || '🌐'}</span>
                  <span>
                    <strong>{language.name}</strong>
                    <small>{language.native_name}</small>
                  </span>
                </Link>
              ))}
            </div>
          </div>
        </section>
      )}

      <section className="section">
        <div className="container">
          <div className="section-head">
            <div>
              <span className="eyebrow">How it works</span>
              <h2>From text to translation in seconds</h2>
            </div>
          </div>
          <div className="steps">
            <div className="step-card">
              <span className="step-number">01</span>
              <h3>Paste or upload</h3>
              <p>Type text, upload a document or image, or record your voice directly in the browser.</p>
            </div>
            <div className="step-card">
              <span className="step-number">02</span>
              <h3>Choose languages</h3>
              <p>Pick a source language or let LinguaAI auto-detect it, then choose your target language.</p>
            </div>
            <div className="step-card">
              <span className="step-number">03</span>
              <h3>Translate &amp; refine</h3>
              <p>Get results instantly, listen with text-to-speech, save favorites and keep your history.</p>
            </div>
          </div>
        </div>
      </section>

      <section className="section">
        <div className="container">
          <div className="cta-banner">
            <div>
              <span className="eyebrow">
                <Star size={14} /> Ready when you are
              </span>
              <h2>Start translating in under a minute</h2>
              <p>
                Try the translator as a guest, or create an account for higher quotas, history,
                favorites, documents and the AI assistant.
              </p>
            </div>
            <div className="cta-actions">
              <Link to="/translate" className="btn btn-primary btn-lg">
                Try it now <ArrowRight size={18} />
              </Link>
              {!user && (
                <Link to="/auth" className="btn btn-secondary btn-lg">
                  Sign up free
                </Link>
              )}
            </div>
          </div>
        </div>
      </section>
    </div>
  )
}
