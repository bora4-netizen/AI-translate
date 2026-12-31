import { useEffect, useState } from 'react'
import type { FormEvent } from 'react'
import { useNavigate } from 'react-router-dom'
import { Check, KeyRound, Palette, Save, ShieldAlert, User as UserIcon } from 'lucide-react'
import { ApiError, api, errorMessage } from '../api'
import { Alert, LoadingBlock, PageHeader, Spinner } from '../components/ui'
import { LanguageSelect } from '../components/LanguageSelect'
import { useAuth } from '../context/AuthContext'
import { useConfig } from '../context/ConfigContext'
import { useTheme } from '../context/ThemeContext'
import type { ThemeMode } from '../context/ThemeContext'
import type { User } from '../types'

interface SettingsPayload {
  preferred_source_language: string
  preferred_target_language: string
  theme: ThemeMode
  formality_mode: string
  auto_speak: boolean
  save_history: boolean
  default_voice: string
}

export default function SettingsPage() {
  const { user, updateUser, logout } = useAuth()
  const { config } = useConfig()
  const { setTheme } = useTheme()
  const navigate = useNavigate()

  const [activeTab, setActiveTab] = useState<'profile' | 'preferences' | 'security' | 'danger'>('profile')

  const [profileName, setProfileName] = useState(user?.name ?? '')
  const [profileEmail, setProfileEmail] = useState(user?.email ?? '')
  const [avatarUrl, setAvatarUrl] = useState(user?.avatar_url ?? '')
  const [profileSaving, setProfileSaving] = useState(false)
  const [profileError, setProfileError] = useState<string | null>(null)
  const [profileSuccess, setProfileSuccess] = useState<string | null>(null)

  const [settings, setSettings] = useState<SettingsPayload | null>(null)
  const [settingsLoading, setSettingsLoading] = useState(true)
  const [settingsError, setSettingsError] = useState<string | null>(null)
  const [prefsSaving, setPrefsSaving] = useState(false)
  const [prefsSuccess, setPrefsSuccess] = useState<string | null>(null)

  const [currentPassword, setCurrentPassword] = useState('')
  const [newPassword, setNewPassword] = useState('')
  const [confirmPassword, setConfirmPassword] = useState('')
  const [passwordSaving, setPasswordSaving] = useState(false)
  const [passwordError, setPasswordError] = useState<string | null>(null)
  const [passwordSuccess, setPasswordSuccess] = useState<string | null>(null)

  const [deletePassword, setDeletePassword] = useState('')
  const [deleteConfirm, setDeleteConfirm] = useState(false)
  const [deleting, setDeleting] = useState(false)
  const [deleteError, setDeleteError] = useState<string | null>(null)

  useEffect(() => {
    if (!user) return
    setProfileName(user.name)
    setProfileEmail(user.email)
    setAvatarUrl(user.avatar_url ?? '')
  }, [user])

  useEffect(() => {
    let cancelled = false
    setSettingsLoading(true)
    setSettingsError(null)
    api<SettingsPayload>('/settings')
      .then(({ data }) => {
        if (cancelled) return
        setSettings(data)
        setTheme(data.theme)
      })
      .catch((err) => {
        if (!cancelled) setSettingsError(errorMessage(err, 'Unable to load preferences.'))
      })
      .finally(() => {
        if (!cancelled) setSettingsLoading(false)
      })
    return () => {
      cancelled = true
    }
  }, [setTheme])

  const saveProfile = async (event: FormEvent) => {
    event.preventDefault()
    setProfileSaving(true)
    setProfileError(null)
    setProfileSuccess(null)
    try {
      const { data } = await api<User>('/auth/profile', {
        method: 'PATCH',
        body: {
          name: profileName.trim(),
          email: profileEmail.trim(),
          avatar_url: avatarUrl.trim() || null,
        },
      })
      updateUser(data)
      setProfileSuccess('Profile updated.')
    } catch (err) {
      setProfileError(errorMessage(err, 'Unable to update profile.'))
    } finally {
      setProfileSaving(false)
    }
  }

  const savePreferences = async (event: FormEvent) => {
    event.preventDefault()
    if (!settings) return
    setPrefsSaving(true)
    setSettingsError(null)
    setPrefsSuccess(null)
    try {
      const { data, meta } = await api<SettingsPayload>('/settings', {
        method: 'PUT',
        body: settings,
      })
      setSettings(data)
      setTheme(data.theme)
      const metaUser = meta.user as User | undefined
      if (metaUser) updateUser(metaUser)
      setPrefsSuccess('Preferences saved.')
    } catch (err) {
      if (err instanceof ApiError) {
        const fields = err.fieldErrors()
        setSettingsError(
          Object.keys(fields).length
            ? `${err.message} ${Object.values(fields).join(' ')}`
            : err.message,
        )
      } else {
        setSettingsError(errorMessage(err, 'Unable to save preferences.'))
      }
    } finally {
      setPrefsSaving(false)
    }
  }

  const changePassword = async (event: FormEvent) => {
    event.preventDefault()
    setPasswordError(null)
    setPasswordSuccess(null)
    if (newPassword !== confirmPassword) {
      setPasswordError('New passwords do not match.')
      return
    }
    setPasswordSaving(true)
    try {
      await api('/auth/change-password', {
        method: 'POST',
        body: {
          current_password: currentPassword,
          password: newPassword,
          password_confirmation: confirmPassword,
        },
      })
      setPasswordSuccess('Password updated. Other sessions have been signed out.')
      setCurrentPassword('')
      setNewPassword('')
      setConfirmPassword('')
    } catch (err) {
      setPasswordError(errorMessage(err, 'Unable to change password.'))
    } finally {
      setPasswordSaving(false)
    }
  }

  const deleteAccount = async (event: FormEvent) => {
    event.preventDefault()
    setDeleteError(null)
    if (!deleteConfirm) {
      setDeleteError('Please confirm that you want to delete your account.')
      return
    }
    if (!window.confirm('This permanently deletes your account and all data. Continue?')) return
    setDeleting(true)
    try {
      await api('/auth/account', {
        method: 'DELETE',
        body: { password: deletePassword, confirm: true },
      })
      await logout()
      navigate('/', { replace: true })
    } catch (err) {
      setDeleteError(errorMessage(err, 'Unable to delete account.'))
    } finally {
      setDeleting(false)
    }
  }

  const tabs = [
    { id: 'profile', label: 'Profile' },
    { id: 'preferences', label: 'Preferences' },
    { id: 'security', label: 'Security' },
    { id: 'danger', label: 'Danger zone' },
  ] as const

  return (
    <div className="container page">
      <PageHeader
        title="Account settings"
        subtitle="Manage your profile, translation preferences and account security."
      />

      <div className="tabs" role="tablist">
        {tabs.map((tab) => (
          <button
            key={tab.id}
            type="button"
            role="tab"
            aria-selected={activeTab === tab.id}
            className={`tab ${activeTab === tab.id ? 'active' : ''}`}
            onClick={() => setActiveTab(tab.id)}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {activeTab === 'profile' && (
        <form className="card form-card" onSubmit={saveProfile}>
          <div className="card-head">
            <h2>
              <UserIcon size={18} /> Profile information
            </h2>
          </div>
          {profileError && <Alert kind="error">{profileError}</Alert>}
          {profileSuccess && (
            <Alert kind="success">
              <Check size={14} /> {profileSuccess}
            </Alert>
          )}
          <div className="form-grid-2">
            <div className="form-group">
              <label className="label" htmlFor="profile-name">
                Full name
              </label>
              <input
                id="profile-name"
                className="input"
                value={profileName}
                onChange={(event) => setProfileName(event.target.value)}
                required
                minLength={2}
                maxLength={100}
              />
            </div>
            <div className="form-group">
              <label className="label" htmlFor="profile-email">
                Email address
              </label>
              <input
                id="profile-email"
                type="email"
                className="input"
                value={profileEmail}
                onChange={(event) => setProfileEmail(event.target.value)}
                required
              />
            </div>
          </div>
          <div className="form-group">
            <label className="label" htmlFor="profile-avatar">
              Avatar URL (optional)
            </label>
            <input
              id="profile-avatar"
              type="url"
              className="input"
              value={avatarUrl}
              onChange={(event) => setAvatarUrl(event.target.value)}
              placeholder="https://example.com/avatar.png"
            />
          </div>
          <div className="form-actions">
            <button type="submit" className="btn btn-primary" disabled={profileSaving}>
              {profileSaving ? <Spinner size={16} /> : <Save size={16} />} Save profile
            </button>
          </div>
        </form>
      )}

      {activeTab === 'preferences' && (
        <div className="card form-card">
          <div className="card-head">
            <h2>
              <Palette size={18} /> Translation preferences
            </h2>
          </div>
          {settingsError && <Alert kind="error">{settingsError}</Alert>}
          {prefsSuccess && (
            <Alert kind="success">
              <Check size={14} /> {prefsSuccess}
            </Alert>
          )}
          {settingsLoading && !settings ? (
            <LoadingBlock label="Loading preferences…" />
          ) : settings ? (
            <form className="form-stack" onSubmit={savePreferences}>
              <div className="form-grid-2">
                <div className="form-group">
                  <label className="label" htmlFor="pref-source">
                    Preferred source language
                  </label>
                  <LanguageSelect
                    id="pref-source"
                    languages={config?.languages ?? []}
                    value={settings.preferred_source_language}
                    onChange={(value) =>
                      setSettings({ ...settings, preferred_source_language: value })
                    }
                    includeAuto
                  />
                </div>
                <div className="form-group">
                  <label className="label" htmlFor="pref-target">
                    Preferred target language
                  </label>
                  <LanguageSelect
                    id="pref-target"
                    languages={config?.languages ?? []}
                    value={settings.preferred_target_language}
                    onChange={(value) =>
                      setSettings({ ...settings, preferred_target_language: value })
                    }
                    exclude={
                      settings.preferred_source_language === 'auto'
                        ? undefined
                        : settings.preferred_source_language
                    }
                  />
                </div>
                <div className="form-group">
                  <label className="label" htmlFor="pref-mode">
                    Default translation tone
                  </label>
                  <select
                    id="pref-mode"
                    className="input select"
                    value={settings.formality_mode}
                    onChange={(event) =>
                      setSettings({ ...settings, formality_mode: event.target.value })
                    }
                  >
                    {(config?.modes ?? ['standard']).map((mode) => (
                      <option key={mode} value={mode}>
                        {mode}
                      </option>
                    ))}
                  </select>
                </div>
                <div className="form-group">
                  <label className="label" htmlFor="pref-theme">
                    Appearance
                  </label>
                  <select
                    id="pref-theme"
                    className="input select"
                    value={settings.theme}
                    onChange={(event) => {
                      const theme = event.target.value as ThemeMode
                      setSettings({ ...settings, theme })
                      setTheme(theme)
                    }}
                  >
                    <option value="dark">Dark</option>
                    <option value="light">Light</option>
                    <option value="system">System</option>
                  </select>
                </div>
                <div className="form-group">
                  <label className="label" htmlFor="pref-voice">
                    Default TTS voice
                  </label>
                  <select
                    id="pref-voice"
                    className="input select"
                    value={settings.default_voice}
                    onChange={(event) =>
                      setSettings({ ...settings, default_voice: event.target.value })
                    }
                  >
                    {(config?.voices ?? []).map((voice) => (
                      <option key={voice} value={voice}>
                        {voice}
                      </option>
                    ))}
                  </select>
                </div>
              </div>
              <div className="checkbox-grid">
                <label className="checkbox">
                  <input
                    type="checkbox"
                    checked={settings.save_history}
                    onChange={(event) =>
                      setSettings({ ...settings, save_history: event.target.checked })
                    }
                  />
                  <span>Save translation history</span>
                </label>
                <label className="checkbox">
                  <input
                    type="checkbox"
                    checked={settings.auto_speak}
                    onChange={(event) =>
                      setSettings({ ...settings, auto_speak: event.target.checked })
                    }
                  />
                  <span>Auto-play speech for translations</span>
                </label>
              </div>
              <div className="form-actions">
                <button type="submit" className="btn btn-primary" disabled={prefsSaving}>
                  {prefsSaving ? <Spinner size={16} /> : <Save size={16} />} Save preferences
                </button>
              </div>
            </form>
          ) : null}
        </div>
      )}

      {activeTab === 'security' && (
        <div className="stack">
          <form className="card form-card" onSubmit={changePassword}>
            <div className="card-head">
              <h2>
                <KeyRound size={18} /> Change password
              </h2>
            </div>
            {passwordError && <Alert kind="error">{passwordError}</Alert>}
            {passwordSuccess && (
              <Alert kind="success">
                <Check size={14} /> {passwordSuccess}
              </Alert>
            )}
            <div className="form-grid-3">
              <div className="form-group">
                <label className="label" htmlFor="current-password">
                  Current password
                </label>
                <input
                  id="current-password"
                  type="password"
                  className="input"
                  value={currentPassword}
                  onChange={(event) => setCurrentPassword(event.target.value)}
                  autoComplete="current-password"
                  required
                />
              </div>
              <div className="form-group">
                <label className="label" htmlFor="new-password">
                  New password
                </label>
                <input
                  id="new-password"
                  type="password"
                  className="input"
                  value={newPassword}
                  onChange={(event) => setNewPassword(event.target.value)}
                  autoComplete="new-password"
                  required
                />
              </div>
              <div className="form-group">
                <label className="label" htmlFor="confirm-password">
                  Confirm new password
                </label>
                <input
                  id="confirm-password"
                  type="password"
                  className="input"
                  value={confirmPassword}
                  onChange={(event) => setConfirmPassword(event.target.value)}
                  autoComplete="new-password"
                  required
                />
              </div>
            </div>
            <p className="field-hint">
              Use at least 8 characters with upper and lower case letters and a number.
            </p>
            <div className="form-actions">
              <button type="submit" className="btn btn-primary" disabled={passwordSaving}>
                {passwordSaving ? <Spinner size={16} /> : <KeyRound size={16} />} Update password
              </button>
            </div>
          </form>
        </div>
      )}

      {activeTab === 'danger' && (
        <form className="card form-card danger-card" onSubmit={deleteAccount}>
          <div className="card-head">
            <h2>
              <ShieldAlert size={18} /> Delete account
            </h2>
          </div>
          <p className="muted">
            This permanently removes your account, translations, favorites, documents, images, voice
            recordings and conversations. This action cannot be undone.
          </p>
          {deleteError && <Alert kind="error">{deleteError}</Alert>}
          <div className="form-group">
            <label className="label" htmlFor="delete-password">
              Confirm your password
            </label>
            <input
              id="delete-password"
              type="password"
              className="input"
              value={deletePassword}
              onChange={(event) => setDeletePassword(event.target.value)}
              autoComplete="current-password"
              required
            />
          </div>
          <label className="checkbox">
            <input
              type="checkbox"
              checked={deleteConfirm}
              onChange={(event) => setDeleteConfirm(event.target.checked)}
            />
            <span>I understand this will permanently delete my account and all data.</span>
          </label>
          <div className="form-actions">
            <button type="submit" className="btn btn-danger" disabled={deleting}>
              {deleting ? <Spinner size={16} /> : <ShieldAlert size={16} />} Delete my account
            </button>
          </div>
        </form>
      )}
    </div>
  )
}
