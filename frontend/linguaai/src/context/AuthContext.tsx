import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import type { ReactNode } from 'react'
import { api, getToken, saveToken } from '../api'
import type { User } from '../types'

interface AuthContextValue {
  user: User | null
  loading: boolean
  login: (email: string, password: string) => Promise<User>
  register: (name: string, email: string, password: string, passwordConfirmation: string) => Promise<User>
  logout: () => Promise<void>
  refreshUser: () => Promise<User | null>
  updateUser: (user: User) => void
}

const AuthContext = createContext<AuthContextValue | null>(null)

interface AuthResponse {
  user: User
  token: string
  token_type: string
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null)
  const [loading, setLoading] = useState(true)

  const refreshUser = useCallback(async (): Promise<User | null> => {
    if (!getToken()) {
      setUser(null)
      return null
    }
    try {
      const { data } = await api<User>('/auth/me')
      setUser(data)
      return data
    } catch {
      saveToken(null)
      setUser(null)
      return null
    }
  }, [])

  useEffect(() => {
    let active = true
    async function bootstrap() {
      if (!getToken()) {
        setLoading(false)
        return
      }
      try {
        const { data } = await api<User>('/auth/me')
        if (active) setUser(data)
      } catch {
        saveToken(null)
        if (active) setUser(null)
      } finally {
        if (active) setLoading(false)
      }
    }
    void bootstrap()
    return () => {
      active = false
    }
  }, [])

  useEffect(() => {
    const onUnauthorized = () => {
      saveToken(null)
      setUser(null)
    }
    window.addEventListener('lingua:unauthorized', onUnauthorized)
    return () => window.removeEventListener('lingua:unauthorized', onUnauthorized)
  }, [])

  const login = useCallback(async (email: string, password: string) => {
    const { data } = await api<AuthResponse>('/auth/login', {
      method: 'POST',
      auth: false,
      body: { email, password },
    })
    saveToken(data.token)
    setUser(data.user)
    return data.user
  }, [])

  const register = useCallback(
    async (name: string, email: string, password: string, passwordConfirmation: string) => {
      const { data } = await api<AuthResponse>('/auth/register', {
        method: 'POST',
        auth: false,
        body: {
          name,
          email,
          password,
          password_confirmation: passwordConfirmation,
        },
      })
      saveToken(data.token)
      setUser(data.user)
      return data.user
    },
    [],
  )

  const logout = useCallback(async () => {
    try {
      if (getToken()) {
        await api('/auth/logout', { method: 'POST' })
      }
    } catch {
      // Clearing local credentials is what matters on sign out.
    } finally {
      saveToken(null)
      setUser(null)
    }
  }, [])

  const updateUser = useCallback((nextUser: User) => {
    setUser(nextUser)
  }, [])

  const value = useMemo<AuthContextValue>(
    () => ({ user, loading, login, register, logout, refreshUser, updateUser }),
    [user, loading, login, register, logout, refreshUser, updateUser],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext)
  if (!context) {
    throw new Error('useAuth must be used inside AuthProvider')
  }
  return context
}
