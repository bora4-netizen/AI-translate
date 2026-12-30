import { useEffect, useRef, useState } from 'react'
import type { ReactNode } from 'react'
import {
  Link,
  Navigate,
  NavLink,
  Route,
  Routes,
  useLocation,
} from 'react-router-dom'
import {
  Bot,
  ChevronDown,
  CircleUser,
  FileText,
  History,
  Image as ImageIcon,
  Languages,
  LayoutDashboard,
  LogOut,
  Menu,
  MessageSquare,
  Mic,
  Moon,
  Settings,
  Shield,
  Star,
  Sun,
  X,
} from 'lucide-react'
import { LoadingBlock } from './components/ui'
import { useAuth } from './context/AuthContext'
import { useTheme } from './context/ThemeContext'
import AdminPage from './pages/AdminPage'
import AssistantPage from './pages/AssistantPage'
import AuthPage from './pages/AuthPage'
import DashboardPage from './pages/DashboardPage'
import DocumentsPage from './pages/DocumentsPage'
import FavoritesPage from './pages/FavoritesPage'
import FeedbackPage from './pages/FeedbackPage'
import HistoryPage from './pages/HistoryPage'
import ImagePage from './pages/ImagePage'
import LandingPage from './pages/LandingPage'
import SettingsPage from './pages/SettingsPage'
import TranslatePage from './pages/TranslatePage'
import VoicePage from './pages/VoicePage'
import type { User } from './types'

const PRIMARY_LINKS = [
  { to: '/translate', label: 'Translate', icon: Languages },
  { to: '/voice', label: 'Voice', icon: Mic },
  { to: '/image', label: 'Image', icon: ImageIcon },
  { to: '/documents', label: 'Documents', icon: FileText },
  { to: '/assistant', label: 'Assistant', icon: Bot },
]

const ACCOUNT_LINKS = [
  { to: '/dashboard', label: 'Dashboard', icon: LayoutDashboard },
  { to: '/history', label: 'History', icon: History },
  { to: '/favorites', label: 'Favorites', icon: Star },
  { to: '/settings', label: 'Settings', icon: Settings },
]

function initials(user: User): string {
  const names = user.name.trim().split(/\s+/)
  return names
    .slice(0, 2)
    .map((part) => part.charAt(0).toUpperCase())
    .join('')
}

function SiteHeader() {
  const { user, logout } = useAuth()
  const { resolvedTheme, toggleTheme } = useTheme()
  const location = useLocation()
  const [mobileOpen, setMobileOpen] = useState(false)
  const [menuOpen, setMenuOpen] = useState(false)
  const menuRef = useRef<HTMLDivElement | null>(null)

  useEffect(() => {
    setMobileOpen(false)
    setMenuOpen(false)
  }, [location.pathname])

  useEffect(() => {
    if (!menuOpen) return
    const onPointerDown = (event: MouseEvent) => {
      if (menuRef.current && !menuRef.current.contains(event.target as Node)) {
        setMenuOpen(false)
      }
    }
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setMenuOpen(false)
    }
    document.addEventListener('mousedown', onPointerDown)
    document.addEventListener('keydown', onKeyDown)
    return () => {
      document.removeEventListener('mousedown', onPointerDown)
      document.removeEventListener('keydown', onKeyDown)
    }
  }, [menuOpen])

  const linkClass = ({ isActive }: { isActive: boolean }) =>
    `nav-link ${isActive ? 'active' : ''}`

  return (
    <header className="site-header">
      <div className="container header-inner">
        <Link to="/" className="brand" aria-label="LinguaAI home">
          <span className="brand-mark">
            <Languages size={18} />
          </span>
          <span className="brand-text">LinguaAI</span>
        </Link>

        <nav className="nav-links" aria-label="Main navigation">
          {PRIMARY_LINKS.map((link) => {
            const Icon = link.icon
            return (
              <NavLink key={link.to} to={link.to} className={linkClass}>
                <Icon size={15} /> {link.label}
              </NavLink>
            )
          })}
        </nav>

        <div className="header-actions">
          <button
            type="button"
            className="icon-btn"
            onClick={toggleTheme}
            aria-label={`Switch to ${resolvedTheme === 'dark' ? 'light' : 'dark'} theme`}
            title={`Switch to ${resolvedTheme === 'dark' ? 'light' : 'dark'} theme`}
          >
            {resolvedTheme === 'dark' ? <Sun size={17} /> : <Moon size={17} />}
          </button>

          {user ? (
            <div className="user-menu" ref={menuRef}>
              <button
                type="button"
                className="user-trigger"
                onClick={() => setMenuOpen((open) => !open)}
                aria-haspopup="menu"
                aria-expanded={menuOpen}
              >
                {user.avatar_url ? (
                  <img src={user.avatar_url} alt="" className="avatar avatar-img" />
                ) : (
                  <span className="avatar">{initials(user) || <CircleUser size={16} />}</span>
                )}
                <span className="user-name">{user.name.split(' ')[0]}</span>
                <ChevronDown size={14} />
              </button>
              {menuOpen && (
                <div className="dropdown-menu" role="menu">
                  <div className="dropdown-head">
                    <strong>{user.name}</strong>
                    <span className="muted small">{user.email}</span>
                  </div>
                  {ACCOUNT_LINKS.map((link) => {
                    const Icon = link.icon
                    return (
                      <Link key={link.to} to={link.to} className="dropdown-item" role="menuitem">
                        <Icon size={15} /> {link.label}
                      </Link>
                    )
                  })}
                  {user.is_admin && (
                    <Link to="/admin" className="dropdown-item" role="menuitem">
                      <Shield size={15} /> Admin panel
                    </Link>
                  )}
                  <div className="dropdown-divider" />
                  <button
                    type="button"
                    className="dropdown-item dropdown-danger"
                    role="menuitem"
                    onClick={() => {
                      setMenuOpen(false)
                      void logout()
                    }}
                  >
                    <LogOut size={15} /> Sign out
                  </button>
                </div>
              )}
            </div>
          ) : (
            <div className="auth-links">
              <Link to="/auth" className="btn btn-ghost btn-sm">
                Sign in
              </Link>
              <Link to="/auth" className="btn btn-primary btn-sm">
                Get started
              </Link>
            </div>
          )}

          <button
            type="button"
            className="icon-btn nav-toggle"
            onClick={() => setMobileOpen((open) => !open)}
            aria-label={mobileOpen ? 'Close menu' : 'Open menu'}
            aria-expanded={mobileOpen}
          >
            {mobileOpen ? <X size={20} /> : <Menu size={20} />}
          </button>
        </div>
      </div>

      {mobileOpen && (
        <div className="mobile-nav">
          <div className="container mobile-nav-inner">
            <span className="mobile-nav-label">Tools</span>
            {PRIMARY_LINKS.map((link) => {
              const Icon = link.icon
              return (
                <NavLink key={link.to} to={link.to} className={linkClass}>
                  <Icon size={16} /> {link.label}
                </NavLink>
              )
            })}
            {user && (
              <>
                <span className="mobile-nav-label">Account</span>
                {ACCOUNT_LINKS.map((link) => {
                  const Icon = link.icon
                  return (
                    <NavLink key={link.to} to={link.to} className={linkClass}>
                      <Icon size={16} /> {link.label}
                    </NavLink>
                  )
                })}
                {user.is_admin && (
                  <NavLink to="/admin" className={linkClass}>
                    <Shield size={16} /> Admin panel
                  </NavLink>
                )}
                <button
                  type="button"
                  className="nav-link nav-logout"
                  onClick={() => {
                    setMobileOpen(false)
                    void logout()
                  }}
                >
                  <LogOut size={16} /> Sign out
                </button>
              </>
            )}
            {!user && (
              <NavLink to="/auth" className={linkClass}>
                <CircleUser size={16} /> Sign in
              </NavLink>
            )}
          </div>
        </div>
      )}
    </header>
  )
}

function SiteFooter() {
  return (
    <footer className="site-footer">
      <div className="container footer-inner">
        <div className="footer-brand">
          <span className="brand-mark">
            <Languages size={16} />
          </span>
          <div>
            <strong>LinguaAI</strong>
            <p className="muted small">Translation, speech and AI assistance in one workspace.</p>
          </div>
        </div>
        <div className="footer-links">
          <Link to="/translate">Translate</Link>
          <Link to="/voice">Voice</Link>
          <Link to="/documents">Documents</Link>
          <Link to="/assistant">Assistant</Link>
          <Link to="/feedback">
            <MessageSquare size={13} /> Feedback
          </Link>
        </div>
      </div>
    </footer>
  )
}

function RequireAuth({ children }: { children: ReactNode }) {
  const { user, loading } = useAuth()
  const location = useLocation()

  if (loading) {
    return (
      <div className="container page">
        <LoadingBlock label="Checking your session…" />
      </div>
    )
  }

  if (!user) {
    const from = `${location.pathname}${location.search}`
    return <Navigate to="/auth" replace state={{ from }} />
  }

  return <>{children}</>
}

function RequireAdmin({ children }: { children: ReactNode }) {
  const { user, loading } = useAuth()

  if (loading) {
    return (
      <div className="container page">
        <LoadingBlock label="Checking permissions…" />
      </div>
    )
  }

  if (!user) {
    return <Navigate to="/auth" replace state={{ from: '/admin' }} />
  }

  if (!user.is_admin && user.role !== 'admin') {
    return <Navigate to="/dashboard" replace />
  }

  return <>{children}</>
}

function NotFoundPage() {
  return (
    <div className="container page">
      <div className="card not-found">
        <span className="eyebrow">404</span>
        <h1>Page not found</h1>
        <p className="muted">
          The page you are looking for does not exist or has been moved.
        </p>
        <Link to="/" className="btn btn-primary">
          Back to home
        </Link>
      </div>
    </div>
  )
}

export default function App() {
  const location = useLocation()

  useEffect(() => {
    window.scrollTo(0, 0)
  }, [location.pathname])

  return (
    <div className="app-shell">
      <SiteHeader />
      <main className="app-main">
        <Routes>
          <Route path="/" element={<LandingPage />} />
          <Route path="/auth" element={<AuthPage />} />
          <Route path="/translate" element={<TranslatePage />} />
          <Route path="/voice" element={<VoicePage />} />
          <Route path="/image" element={<ImagePage />} />
          <Route path="/documents" element={<DocumentsPage />} />
          <Route path="/assistant" element={<AssistantPage />} />
          <Route path="/feedback" element={<FeedbackPage />} />

          <Route
            path="/dashboard"
            element={
              <RequireAuth>
                <DashboardPage />
              </RequireAuth>
            }
          />
          <Route
            path="/history"
            element={
              <RequireAuth>
                <HistoryPage />
              </RequireAuth>
            }
          />
          <Route
            path="/favorites"
            element={
              <RequireAuth>
                <FavoritesPage />
              </RequireAuth>
            }
          />
          <Route
            path="/settings"
            element={
              <RequireAuth>
                <SettingsPage />
              </RequireAuth>
            }
          />
          <Route
            path="/admin"
            element={
              <RequireAdmin>
                <AdminPage />
              </RequireAdmin>
            }
          />

          <Route path="*" element={<NotFoundPage />} />
        </Routes>
      </main>
      <SiteFooter />
    </div>
  )
}
