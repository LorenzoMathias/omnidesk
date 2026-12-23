export type ThemeMode = 'light' | 'dark'

const THEME_STORAGE_KEY = 'omnidesk_theme'

function readStoredTheme(): ThemeMode {
  if (typeof document === 'undefined') return 'light'
  try {
    const cookieMatch = document.cookie.match(/(?:^|; )omnidesk_theme=(dark|light)/)
    if (cookieMatch?.[1] === 'dark' || cookieMatch?.[1] === 'light') {
      return cookieMatch[1]
    }
    const stored = localStorage.getItem(THEME_STORAGE_KEY)
    if (stored === 'dark' || stored === 'light') {
      return stored
    }
  } catch {
    // Fallback para tema claro
  }
  return 'light'
}

function applyThemeToDom(mode: ThemeMode): void {
  if (typeof document === 'undefined') return
  document.documentElement.classList.toggle('dark', mode === 'dark')
  try {
    localStorage.setItem(THEME_STORAGE_KEY, mode)
    document.cookie = `${THEME_STORAGE_KEY}=${mode}; path=/; max-age=31536000; SameSite=Lax`
  } catch {
    // Ignora erro de storage bloqueado
  }
}

export function useTheme() {
  const theme = useState<ThemeMode>('ui:theme', () => 'light')
  const initialized = useState<boolean>('ui:themeInitialized', () => false)

  function initTheme(): void {
    if (initialized.value) return
    initialized.value = true
    const mode = readStoredTheme()
    theme.value = mode
    applyThemeToDom(mode)
  }

  function setTheme(mode: ThemeMode): void {
    theme.value = mode
    applyThemeToDom(mode)
  }

  function toggleTheme(): void {
    setTheme(theme.value === 'dark' ? 'light' : 'dark')
  }

  const isDark = computed(() => theme.value === 'dark')

  return {
    theme,
    isDark,
    initTheme,
    setTheme,
    toggleTheme,
  }
}
