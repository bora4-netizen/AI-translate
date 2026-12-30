import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import type { ReactNode } from 'react'
import { api, errorMessage } from '../api'
import type { ConfigData } from '../types'
import { useAuth } from './AuthContext'

interface ConfigContextValue {
  config: ConfigData | null
  loading: boolean
  error: string | null
  refresh: () => Promise<void>
}

const ConfigContext = createContext<ConfigContextValue | null>(null)

export function ConfigProvider({ children }: { children: ReactNode }) {
  const { user } = useAuth()
  const [config, setConfig] = useState<ConfigData | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)

  const refresh = useCallback(async () => {
    try {
      const { data } = await api<ConfigData>('/config')
      setConfig(data)
      setError(null)
    } catch (err) {
      setError(errorMessage(err, 'Failed to load application configuration.'))
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    void refresh()
  }, [refresh, user?.id])

  const value = useMemo<ConfigContextValue>(
    () => ({ config, loading, error, refresh }),
    [config, loading, error, refresh],
  )

  return <ConfigContext.Provider value={value}>{children}</ConfigContext.Provider>
}

export function useConfig(): ConfigContextValue {
  const context = useContext(ConfigContext)
  if (!context) {
    throw new Error('useConfig must be used inside ConfigProvider')
  }
  return context
}
