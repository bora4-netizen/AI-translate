import type { PaginationMeta } from './types'

export function formatDate(value: string | null | undefined): string {
  if (!value) return '—'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return value
  return date.toLocaleString(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

export function formatDateShort(value: string | null | undefined): string {
  if (!value) return '—'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return value
  return date.toLocaleDateString(undefined, { month: 'short', day: 'numeric' })
}

export function formatBytes(bytes: number | null | undefined): string {
  if (bytes === null || bytes === undefined) return '—'
  if (bytes < 1024) return `${bytes} B`
  const units = ['KB', 'MB', 'GB']
  let value = bytes / 1024
  let index = 0
  while (value >= 1024 && index < units.length - 1) {
    value /= 1024
    index += 1
  }
  return `${value.toFixed(value >= 10 ? 0 : 1)} ${units[index]}`
}

export function formatCost(value: number | null | undefined): string {
  if (value === null || value === undefined) return '$0.00'
  if (value === 0) return '$0.00'
  if (value < 0.01) return `$${value.toFixed(6)}`
  return `$${value.toFixed(4)}`
}

export function formatNumber(value: number | null | undefined): string {
  return (value ?? 0).toLocaleString()
}

export function percent(value: number, total: number): number {
  if (!total) return 0
  return Math.round((value / total) * 100)
}

export function titleCase(value: string): string {
  return value
    .replace(/[_-]+/g, ' ')
    .replace(/\b\w/g, (char) => char.toUpperCase())
}

export function formatDuration(seconds: number | null | undefined): string {
  if (seconds === null || seconds === undefined) return '—'
  const total = Math.max(0, Math.round(seconds))
  const mins = Math.floor(total / 60)
  const secs = total % 60
  return mins > 0 ? `${mins}m ${secs}s` : `${secs}s`
}

export function languageLabel(code: string | null | undefined): string {
  if (!code) return 'Unknown'
  if (code === 'auto') return 'Auto-detect'
  return code
}

export function paginationFromMeta(meta: Record<string, unknown>): PaginationMeta {
  return {
    current_page: Number(meta.current_page ?? 1),
    last_page: Math.max(1, Number(meta.last_page ?? 1)),
    per_page: Number(meta.per_page ?? 15),
    total: Number(meta.total ?? 0),
    from: typeof meta.from === 'number' ? meta.from : null,
    to: typeof meta.to === 'number' ? meta.to : null,
  }
}
