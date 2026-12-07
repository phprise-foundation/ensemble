const INK_DARK = '#000000'
const INK_LIGHT = '#ffffff'
const INK_THRESHOLD = 0.179

function channel(value) {
  const normalized = value / 255
  return normalized <= 0.03928
    ? normalized / 12.92
    : ((normalized + 0.055) / 1.055) ** 2.4
}

export function readableInk(background) {
  const value = String(background ?? '').replace('#', '')
  if (!/^[0-9a-f]{6}$/i.test(value)) {
    return INK_LIGHT
  }
  const channels = [0, 2, 4].map((offset) =>
    channel(parseInt(value.slice(offset, offset + 2), 16)),
  )
  const luminance =
    0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2]
  return luminance > INK_THRESHOLD ? INK_DARK : INK_LIGHT
}
