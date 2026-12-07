export function versionLabel(value) {
  const text = String(value ?? '').trim()
  return text === '' ? 'dev' : text
}

export const appVersion = versionLabel(import.meta.env.VITE_ENSEMBLE_VERSION)
