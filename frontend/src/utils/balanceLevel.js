const HEALTHY_ABOVE = 50
const CRITICAL_UP_TO = 10

export function balanceLevel(percent) {
  const numeric = Number(percent)

  if (!Number.isFinite(numeric)) return { level: 'Critical' }

  const value = Math.max(0, Math.min(100, numeric))

  if (value > HEALTHY_ABOVE) return { level: 'Healthy' }
  if (value > CRITICAL_UP_TO) return { level: 'Low' }

  return { level: 'Critical' }
}
