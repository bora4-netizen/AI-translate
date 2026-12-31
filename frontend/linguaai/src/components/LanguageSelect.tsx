import type { Language } from '../types'

export function LanguageSelect({
  languages,
  value,
  onChange,
  includeAuto = false,
  disabled = false,
  id,
  exclude,
  ariaLabel,
  placeholder,
}: {
  languages: Language[]
  value: string
  onChange: (value: string) => void
  includeAuto?: boolean
  disabled?: boolean
  id?: string
  exclude?: string
  ariaLabel?: string
  placeholder?: string
}) {
  const sorted = [...languages]
    .filter((language) => language.code !== exclude)
    .sort((a, b) => {
      if (a.is_popular !== b.is_popular) return a.is_popular ? -1 : 1
      return a.name.localeCompare(b.name)
    })

  return (
    <select
      id={id}
      aria-label={ariaLabel}
      className="input select"
      value={value}
      disabled={disabled}
      onChange={(event) => onChange(event.target.value)}
    >
      {includeAuto && <option value="auto">Auto-detect language</option>}
      {placeholder && <option value="">{placeholder}</option>}
      {sorted.map((language) => (
        <option key={language.code} value={language.code}>
          {language.flag_emoji ? `${language.flag_emoji} ` : ''}
          {language.name}
          {language.native_name && language.native_name !== language.name
            ? ` — ${language.native_name}`
            : ''}
        </option>
      ))}
    </select>
  )
}
