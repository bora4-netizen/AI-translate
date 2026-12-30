import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { MessageSquare, Send, Star } from 'lucide-react'
import { api, errorMessage } from '../api'
import { Alert, EmptyState, LoadingBlock, PageHeader, Pagination, Spinner, StatusBadge } from '../components/ui'
import { useAuth } from '../context/AuthContext'
import { formatDate, paginationFromMeta, titleCase } from '../utils'
import type { Feedback, PaginationMeta } from '../types'

const CATEGORIES = ['bug', 'feature', 'translation_quality', 'performance', 'other']

export default function FeedbackPage() {
  const { user } = useAuth()

  const [category, setCategory] = useState('other')
  const [subject, setSubject] = useState('')
  const [message, setMessage] = useState('')
  const [rating, setRating] = useState('')
  const [email, setEmail] = useState(user?.email ?? '')
  const [website, setWebsite] = useState('')
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [success, setSuccess] = useState<string | null>(null)

  const [items, setItems] = useState<Feedback[]>([])
  const [meta, setMeta] = useState<PaginationMeta>({
    current_page: 1,
    last_page: 1,
    per_page: 15,
    total: 0,
  })
  const [page, setPage] = useState(1)
  const [loading, setLoading] = useState(false)
  const [listError, setListError] = useState<string | null>(null)
  const [reloadKey, setReloadKey] = useState(0)

  useEffect(() => {
    if (user?.email) setEmail(user.email)
  }, [user])

  useEffect(() => {
    if (!user) {
      setItems([])
      return
    }
    let cancelled = false
    setLoading(true)
    setListError(null)
    api<Feedback[]>('/feedback', { query: { page } })
      .then(({ data, meta: responseMeta }) => {
        if (cancelled) return
        setItems(data)
        setMeta(paginationFromMeta(responseMeta))
      })
      .catch((err) => {
        if (!cancelled) setListError(errorMessage(err, 'Unable to load your feedback.'))
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [user, page, reloadKey])

  const handleSubmit = async (event: FormEvent) => {
    event.preventDefault()
    setError(null)
    if (subject.trim().length < 2) {
      setError('Please enter a short subject.')
      return
    }
    if (message.trim().length < 5) {
      setError('Please write at least a few words in your message.')
      return
    }
    setSubmitting(true)
    setError(null)
    setSuccess(null)
    try {
      await api('/feedback', {
        method: 'POST',
        body: {
          category,
          subject: subject.trim(),
          message: message.trim(),
          rating: rating ? Number(rating) : null,
          email: email.trim() || null,
          page_url: window.location.href,
          website,
        },
      })
      setSuccess('Thank you for your feedback! Our team will review it.')
      setSubject('')
      setMessage('')
      setRating('')
      setWebsite('')
      if (user) setReloadKey((value) => value + 1)
    } catch (err) {
      setError(errorMessage(err, 'Unable to send feedback.'))
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="container page">
      <PageHeader
        title="Feedback"
        subtitle="Report a problem, request a feature or tell us how translation quality can improve."
      />

      <div className="feedback-layout">
        <form className="card form-card" onSubmit={handleSubmit}>
          <div className="card-head">
            <h2>
              <MessageSquare size={18} /> Send feedback
            </h2>
          </div>
          {error && <Alert kind="error">{error}</Alert>}
          {success && <Alert kind="success">{success}</Alert>}

          <div className="form-grid-2">
            <div className="form-group">
              <label className="label" htmlFor="feedback-category">
                Category
              </label>
              <select
                id="feedback-category"
                className="input select"
                value={category}
                onChange={(event) => setCategory(event.target.value)}
              >
                {CATEGORIES.map((item) => (
                  <option key={item} value={item}>
                    {titleCase(item)}
                  </option>
                ))}
              </select>
            </div>
            <div className="form-group">
              <label className="label" htmlFor="feedback-rating">
                Rating (optional)
              </label>
              <select
                id="feedback-rating"
                className="input select"
                value={rating}
                onChange={(event) => setRating(event.target.value)}
              >
                <option value="">No rating</option>
                {[1, 2, 3, 4, 5].map((value) => (
                  <option key={value} value={String(value)}>
                    {'★'.repeat(value)}
                    {'☆'.repeat(5 - value)}
                  </option>
                ))}
              </select>
            </div>
          </div>

          <div className="form-group">
            <label className="label" htmlFor="feedback-subject">
              Subject
            </label>
            <input
              id="feedback-subject"
              className="input"
              value={subject}
              onChange={(event) => setSubject(event.target.value.slice(0, 150))}
              placeholder="Brief summary of your feedback"
              maxLength={150}
              required
            />
          </div>

          <div className="form-group">
            <label className="label" htmlFor="feedback-message">
              Message
            </label>
            <textarea
              id="feedback-message"
              className="textarea"
              value={message}
              onChange={(event) => setMessage(event.target.value.slice(0, 5000))}
              placeholder="Tell us what happened or what you would like to see…"
              rows={6}
              maxLength={5000}
              required
            />
            <span className="field-hint">{message.length} / 5000</span>
          </div>

          <div className="form-group">
            <label className="label" htmlFor="feedback-email">
              Email (optional)
            </label>
            <input
              id="feedback-email"
              type="email"
              className="input"
              value={email}
              onChange={(event) => setEmail(event.target.value)}
              placeholder="you@example.com"
            />
          </div>

          <div className="honeypot" aria-hidden="true">
            <label htmlFor="feedback-website">Website</label>
            <input
              id="feedback-website"
              tabIndex={-1}
              autoComplete="off"
              value={website}
              onChange={(event) => setWebsite(event.target.value)}
            />
          </div>

          <div className="form-actions">
            <button type="submit" className="btn btn-primary" disabled={submitting}>
              {submitting ? <Spinner size={16} /> : <Send size={16} />} Send feedback
            </button>
          </div>
        </form>

        <section className="card">
          <div className="card-head">
            <h2>
              <Star size={18} /> Your submissions
            </h2>
          </div>
          {!user ? (
            <EmptyState
              title="Sign in to track feedback"
              description="You can send feedback as a guest. Sign in to see the status of your past submissions."
              action={
                <Link to="/auth" className="btn btn-primary">
                  Sign in
                </Link>
              }
            />
          ) : listError ? (
            <Alert kind="error" onRetry={() => setReloadKey((value) => value + 1)}>
              {listError}
            </Alert>
          ) : loading && items.length === 0 ? (
            <LoadingBlock label="Loading feedback…" />
          ) : items.length === 0 ? (
            <p className="muted">You have not submitted any feedback yet.</p>
          ) : (
            <div className="stack">
              {items.map((item) => (
                <article key={item.id} className="feedback-item">
                  <div className="row gap-sm wrap">
                    <strong>{item.subject}</strong>
                    <StatusBadge status={item.status} />
                    <span className="badge badge-neutral">{titleCase(item.category)}</span>
                  </div>
                  <p className="pre-line">{item.message}</p>
                  {item.admin_note && (
                    <div className="admin-note">
                      <strong>Team response:</strong> {item.admin_note}
                    </div>
                  )}
                  <span className="muted small">{formatDate(item.created_at)}</span>
                </article>
              ))}
              <Pagination meta={meta} onPage={setPage} />
            </div>
          )}
        </section>
      </div>
    </div>
  )
}
