const HEX_PATTERN = /^#([0-9a-f]{3,8})$/i
const HEX_LENGTHS = [3, 4, 6, 8]
const WHITE = { red: 255, green: 255, blue: 255, alpha: 1 }

export function parseHexColor(value) {
  const match = HEX_PATTERN.exec(String(value))
  if (!match || !HEX_LENGTHS.includes(match[1].length)) {
    throw new Error(`invalid hex color: ${value}`)
  }
  const digits = expand(match[1].toLowerCase())
  return {
    red: channel(digits, 0),
    green: channel(digits, 2),
    blue: channel(digits, 4),
    alpha: digits.length === 8 ? channel(digits, 6) / 255 : 1,
  }
}

export function isHexColor(value) {
  const match = HEX_PATTERN.exec(String(value))
  return Boolean(match) && HEX_LENGTHS.includes(match[1].length)
}

export function compositeOver(foreground, background) {
  const front = asColor(foreground)
  const back = asColor(background)
  const alpha = front.alpha + back.alpha * (1 - front.alpha)
  if (alpha === 0) {
    return { ...WHITE, alpha: 0 }
  }
  return {
    red: blend(front.red, back.red, front.alpha, back.alpha, alpha),
    green: blend(front.green, back.green, front.alpha, back.alpha, alpha),
    blue: blend(front.blue, back.blue, front.alpha, back.alpha, alpha),
    alpha,
  }
}

export function resolveLayers(layers) {
  return layers.reduce((background, layer) => compositeOver(layer, background), WHITE)
}

export function relativeLuminance(color) {
  const resolved = opaque(color)
  const red = linearChannel(resolved.red)
  const green = linearChannel(resolved.green)
  const blue = linearChannel(resolved.blue)
  return 0.2126 * red + 0.7152 * green + 0.0722 * blue
}

export function contrastRatio(foreground, background) {
  const back = opaque(background)
  const front = compositeOver(foreground, back)
  return ratio(relativeLuminance(front), relativeLuminance(back))
}

export function extractThemeTokens(css, selector) {
  return extractDeclarations(extractBlock(css, selector))
}

export function extractBlock(css, selector) {
  const start = css.indexOf(selector)
  if (start === -1) {
    return ''
  }
  const open = css.indexOf('{', start)
  const close = css.indexOf('}', open)
  return open === -1 || close === -1 ? '' : css.slice(open + 1, close)
}

export function extractDeclarations(body) {
  const found = new Map()
  for (const match of body.matchAll(/(--[\w-]+)\s*:\s*([^;}\n]+)/g)) {
    found.set(match[1], match[2].trim().toLowerCase())
  }
  return found
}

function expand(hex) {
  return hex.length === 3 || hex.length === 4
    ? [...hex].map((digit) => digit + digit).join('')
    : hex
}

function channel(digits, offset) {
  return Number.parseInt(digits.slice(offset, offset + 2), 16)
}

function asColor(value) {
  return typeof value === 'string' ? parseHexColor(value) : value
}

function opaque(value) {
  const color = asColor(value)
  return color.alpha >= 1 ? color : compositeOver(color, WHITE)
}

function blend(front, back, frontAlpha, backAlpha, alpha) {
  return (front * frontAlpha + back * backAlpha * (1 - frontAlpha)) / alpha
}

function linearChannel(value) {
  const normalized = value / 255
  return normalized <= 0.03928
    ? normalized / 12.92
    : ((normalized + 0.055) / 1.055) ** 2.4
}

function ratio(first, second) {
  const [lighter, darker] = first >= second ? [first, second] : [second, first]
  return (lighter + 0.05) / (darker + 0.05)
}
