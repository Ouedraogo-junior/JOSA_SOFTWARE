/**
 * Découpe automatique d'un papier à en-tête (page A4 vierge) : on repère le bandeau du haut et celui du bas
 * d'après les lignes « encrées » (pixels non blancs), séparés du milieu blanc de la page.
 */
export interface Bands {
  /** Bas de l'en-tête, en fraction de la hauteur (0 à 1). */
  headerEnd: number
  /** Haut du pied de page, en fraction de la hauteur (0 à 1). */
  footerStart: number
}

export function detectBands(canvas: HTMLCanvasElement): Bands {
  const ctx = canvas.getContext('2d', { willReadFrequently: true })!
  const { width: w, height: h } = canvas
  const data = ctx.getImageData(0, 0, w, h).data
  const ink = new Float32Array(h)
  const step = Math.max(1, Math.floor(w / 400)) // une colonne sur « step » : assez précis, rapide
  for (let y = 0; y < h; y++) {
    let n = 0
    let total = 0
    for (let x = 0; x < w; x += step) {
      const i = (y * w + x) * 4
      const min = Math.min(data[i], data[i + 1], data[i + 2])
      if (data[i + 3] > 20 && min < 232) n++
      total++
    }
    ink[y] = n / total
  }
  const blank = (y: number) => ink[y] < 0.004
  const gap = Math.round(h * 0.02) // 2 % de la page sans encre = séparation

  // En-tête : du premier contenu en haut jusqu'au premier blanc assez long (dans les 45 % du haut).
  let headerEnd = 0.15
  const top = Array.from({ length: Math.round(h * 0.45) }, (_, y) => y).find((y) => !blank(y))
  if (top !== undefined) {
    let run = 0
    for (let y = top; y < h * 0.45; y++) {
      run = blank(y) ? run + 1 : 0
      if (run >= gap) { headerEnd = (y - run + 1 + Math.round(h * 0.006)) / h; break }
    }
  } else {
    headerEnd = 0
  }

  // Pied de page : symétrique, depuis le bas (dans les 40 % du bas).
  let footerStart = 0.88
  let bottom = -1
  for (let y = h - 1; y > h * 0.6; y--) if (!blank(y)) { bottom = y; break }
  if (bottom >= 0) {
    let run = 0
    for (let y = bottom; y > h * 0.6; y--) {
      run = blank(y) ? run + 1 : 0
      if (run >= gap) { footerStart = (y + run - 1 - Math.round(h * 0.006)) / h; break }
    }
  } else {
    footerStart = 1
  }

  return { headerEnd: clamp(headerEnd, 0, 0.45), footerStart: clamp(footerStart, 0.55, 1) }
}

const clamp = (v: number, a: number, b: number) => Math.min(b, Math.max(a, v))

/** Première page d'un PDF, ou une image, dessinée sur un canvas d'environ 1650 px de large (A4 à 200 dpi). */
export async function renderToCanvas(file: File): Promise<HTMLCanvasElement> {
  const canvas = document.createElement('canvas')
  if (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')) {
    const pdfjs = await import('pdfjs-dist')
    const worker = (await import('pdfjs-dist/build/pdf.worker.min.mjs?url')).default
    pdfjs.GlobalWorkerOptions.workerSrc = worker
    const pdf = await pdfjs.getDocument({ data: new Uint8Array(await file.arrayBuffer()) }).promise
    const page = await pdf.getPage(1)
    const base = page.getViewport({ scale: 1 })
    const viewport = page.getViewport({ scale: 1650 / base.width })
    canvas.width = Math.round(viewport.width)
    canvas.height = Math.round(viewport.height)
    const ctx = canvas.getContext('2d')!
    ctx.fillStyle = '#fff'
    ctx.fillRect(0, 0, canvas.width, canvas.height)
    await page.render({ canvasContext: ctx, viewport }).promise
    return canvas
  }
  const url = URL.createObjectURL(file)
  try {
    const img = await new Promise<HTMLImageElement>((resolve, reject) => {
      const i = new Image()
      i.onload = () => resolve(i)
      i.onerror = () => reject(new Error('Image illisible : utilisez un PDF, un PNG ou un JPG.'))
      i.src = url
    })
    const scale = Math.min(1, 1650 / img.naturalWidth)
    canvas.width = Math.round(img.naturalWidth * scale)
    canvas.height = Math.round(img.naturalHeight * scale)
    const ctx = canvas.getContext('2d')!
    ctx.fillStyle = '#fff'
    ctx.fillRect(0, 0, canvas.width, canvas.height)
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height)
    return canvas
  } finally {
    URL.revokeObjectURL(url)
  }
}

/** Bande découpée, en JPEG de bonne qualité (léger, net à l'impression). */
export function cropBand(canvas: HTMLCanvasElement, from: number, to: number): Promise<Blob> {
  const y0 = Math.round(from * canvas.height)
  const y1 = Math.round(to * canvas.height)
  const out = document.createElement('canvas')
  out.width = canvas.width
  out.height = Math.max(1, y1 - y0)
  out.getContext('2d')!.drawImage(canvas, 0, y0, canvas.width, out.height, 0, 0, canvas.width, out.height)
  return new Promise((resolve, reject) => out.toBlob((b) => (b ? resolve(b) : reject(new Error('Découpe impossible.'))), 'image/jpeg', 0.92))
}
