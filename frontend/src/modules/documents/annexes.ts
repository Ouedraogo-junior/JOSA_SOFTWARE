import { PDFDocument } from 'pdf-lib'

/** Une pièce à joindre : fichier stocké (PDF ou image) et son libellé. */
export interface Annex {
  label: string
  url: string
  mime: string | null
  name: string
}

const A4: [number, number] = [595.28, 841.89]

/**
 * Assemble les pièces scannées (PDF et images) en un seul PDF, dans l'ordre donné.
 * Les fichiers Word ou Excel sont ignorés et signalés.
 */
export async function mergeAnnexes(annexes: Annex[]): Promise<{ bytes: Uint8Array; skipped: string[] }> {
  const out = await PDFDocument.create()
  const skipped: string[] = []

  for (const a of annexes) {
    const res = await fetch(a.url, { credentials: 'include' })
    if (!res.ok) {
      skipped.push(a.label)
      continue
    }
    const data = new Uint8Array(await res.arrayBuffer())
    const type = (a.mime || res.headers.get('content-type') || '').toLowerCase()
    const isPdf = type.includes('pdf') || a.name.toLowerCase().endsWith('.pdf')
    try {
      if (isPdf) {
        const src = await PDFDocument.load(data, { ignoreEncryption: true })
        const pages = await out.copyPages(src, src.getPageIndices())
        pages.forEach((p) => out.addPage(p))
      } else if (type.includes('png') || type.includes('jpeg') || type.includes('jpg')) {
        const img = type.includes('png') ? await out.embedPng(data) : await out.embedJpg(data)
        const page = out.addPage(A4)
        const margin = 28
        const scale = Math.min((A4[0] - margin * 2) / img.width, (A4[1] - margin * 2) / img.height)
        const w = img.width * scale
        const h = img.height * scale
        page.drawImage(img, { x: (A4[0] - w) / 2, y: (A4[1] - h) / 2, width: w, height: h })
      } else {
        skipped.push(a.label)
      }
    } catch {
      skipped.push(a.label)
    }
  }

  return { bytes: await out.save(), skipped }
}

export function download(bytes: Uint8Array, filename: string) {
  const url = URL.createObjectURL(new Blob([bytes as BlobPart], { type: 'application/pdf' }))
  const a = document.createElement('a')
  a.href = url
  a.download = filename
  a.click()
  setTimeout(() => URL.revokeObjectURL(url), 2000)
}
