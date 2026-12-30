import { useState } from 'react'
import type { FormEvent } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { ArrowRight, Lock, Mail, User as UserIcon } from 'lucide-react'
import { ApiError, errorMessage } from '../api'
import { Alert, Spinner } from '../components/ui'
import { useAuth } from '../context/AuthContext'

type Mode = 'login' | 'register'

export default function AuthPage() {
  const { user, login, register, logout, loading: authLoading } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const from = (location.state as { from?: string } | null)?.from || '/dashboard'

  const [mode, setMode] = useState<Mode>('login')
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [passwordConfirmation, setPasswordConfirmation] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({})
  const [submitting, setSubmitting] = useState(false)

  const switchMode = (next: Mode) => {
    setMode(next)
    setError(null)
    setFieldErrors({})
  }

  const handleSubmit = async (event: FormEvent) => {
    event.preventDefault()
    setError(null)
    setFieldErrors({})

    if (!email.trim() || !password) {
      setError('Please enter your email and password.')
      return
    }
    if (mode === 'register') {
      if (name.trim().length < 2) {
        setFieldErrors({ name: 'Name must be at least 2 characters.' })
        return
      }
      if (password !== passwordConfirmation) {
        setFieldErrors({ password_confirmation: 'Passwords do not match.' })
        return
      }
    }

    setSubmitting(true)
    try {
      if (mode === 'login') {
        await login(email.trim(), password)
      } else {
        await register(name.trim(), email.trim(), password, passwordConfirmation)
      }
      navigate(from, { replace: true })
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message)
        setFieldErrors(err.fieldErrors())
      } else {
        setError(errorMessage(err, 'Authentication failed. Please try again.'))
      }
    } finally {
      setSubmitting(false)
    }
  }

  if (authLoading) {
    return (
      <div className="container auth-page">
        <div className="card auth-card">
          <Spinner size={22} />
        </div>
      </div>
    )
  }

  if (user) {
    return (
      <div className="container auth-page">
        <div className="card auth-card signed-in-card">
          <span className="eyebrow">Signed in</span>
          <h1>Welcome back, {user.name}</h1>
          <p className="muted">
            You are signed in as <strong>{user.email}</strong>
            {user.is_admin ? ' (administrator)' : ''}.
          </p>
          <div className="auth-actions">
            <Link to="/dashboard" className="btn btn-primary">
              Go to dashboard <ArrowRight size={16} />
            </Link>
            {user.is_admin && (
              <Link to="/admin" className="btn btn-secondary">
                Admin panel
              </Link>
            )}
            <button
              type="button"
              className="btn btn-ghost"
              onClick={() => {
                void logout()
              }}
            >
              Sign out
            </button>
          </div>
        </div>
      </div>
    )
  }

  return (
    <div className="container auth-page">
      <div className="card auth-card">
        <div className="auth-head">
          <span className="eyebrow">{mode === 'login' ? 'Welcome back' : 'Get started free'}</span>
          <h1>{mode === 'login' ? 'Sign in to LinguaAI' : 'Create your LinguaAI account'}</h1>
          <p className="muted">
            {mode === 'login'
              ? 'Access your history, favorites, documents and higher daily quotas.'
              : 'Free account with higher daily quotas, synced history and all translation tools.'}
          </p>
        </div>

        <div className="auth-tabs" role="tablist">
          <button
            type="button"
            role="tab"
            aria-selected={mode === 'login'}
            className={`auth-tab ${mode === 'login' ? 'active' : ''}`}
            onClick={() => switchMode('login')}
          >
            Sign in
          </button>
          <button
            type="button"
            role="tab"
            aria-selected={mode === 'register'}
            className={`auth-tab ${mode === 'register' ? 'active' : ''}`}
            onClick={() => switchMode('register')}
          >
            Create account
          </button>
        </div>

        {error && (
          <Alert kind="error">
            {error}
            {Object.keys(fieldErrors).length > 0 && (
              <ul className="error-list">
                {Object.entries(fieldErrors).map(([field, message]) => (
                  <li key={field}>{message}</li>
                ))}
              </ul>
            )}
          </Alert>
        )}

        <form className="form-stack" onSubmit={handleSubmit} noValidate>
          {mode === 'register' && (
            <div className="form-group">
              <label className="label" htmlFor="auth-name">
                Full name
              </label>
              <div className="input-icon">
                <UserIcon size={16} />
                <input
                  id="auth-name"
                  className="input"
                  value={name}
                  onChange={(event) => setName(event.target.value)}
                  placeholder="Your name"
                  autoComplete="name"
                  disabled={submitting}
                />
              </div>
              {fieldErrors.name && <span className="field-error">{fieldErrors.name}</span>}
            </div>
          )}

          <div className="form-group">
            <label className="label" htmlFor="auth-email">
              Email address
            </label>
            <div className="input-icon">
              <Mail size={16} />
              <input
                id="auth-email"
                type="email"
                className="input"
                value={email}
                onChange={(event) => setEmail(event.target.value)}
                placeholder="you@example.com"
                autoComplete="email"
                disabled={submitting}
              />
            </div>
            {fieldErrors.email && <span className="field-error">{fieldErrors.email}</span>}
          </div>

          <div className="form-group">
            <label className="label" htmlFor="auth-password">
              Password
            </label>
            <div className="input-icon">
              <Lock size={16} />
              <input
                id="auth-password"
                type="password"
                className="input"
                value={password}
                onChange={(event) => setPassword(event.target.value)}
                placeholder="••••••••"
                autoComplete={mode === 'login' ? 'current-password' : 'new-password'}
                disabled={submitting}
              />
            </div>
            {fieldErrors.password && <span className="field-error">{fieldErrors.password}</span>}
            {mode === 'register' && !fieldErrors.password && (
              <span className="field-hint">
                At least 8 characters with upper &amp; lowercase letters and a number.
              </span>
            )}
          </div>

          {mode === 'register' && (
            <div className="form-group">
              <label className="label" htmlFor="auth-password-confirm">
                Confirm password
              </label>
              <div className="input-icon">
                <Lock size={16} />
                <input
                  id="auth-password-confirm"
                  type="password"
                  className="input"
                  value={passwordConfirmation}
                  onChange={(event) => setPasswordConfirmation(event.target.value)}
                  placeholder="••••••••"
                  autoComplete="new-password"
                  disabled={submitting}
                />
              </div>
              {fieldErrors.password_confirmation && (
                <span className="field-error">{fieldErrors.password_confirmation}</span>
              )}
            </div>
          )}

          <button type="submit" className="btn btn-primary btn-lg btn-block" disabled={submitting}>
            {submitting ? (
              <>
                <Spinner size={18} /> {mode === 'login' ? 'Signing in…' : 'Creating account…'}
              </>
            ) : (
              <>
                {mode === 'login' ? 'Sign in' : 'Create account'} <ArrowRight size={18} />
              </>
            )}
          </button>
        </form>

        <p className="auth-foot muted small">
          {mode === 'login' ? (
            <>
              New to LinguaAI?{' '}
              <button type="button" className="link-btn" onClick={() => switchMode('register')}>
                Create an account
              </button>
            </>
          ) : (
            <>
              Already have an account?{' '}
              <button type="button" className="link-btn" onClick={() => switchMode('login')}>
                Sign in
              </button>
            </>
          )}
        </p>
      </div>
    </div>
  )
}
