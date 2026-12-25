import type { DocSection } from './api'

type Own = NonNullable<DocSection['file']>

export const isPdf = (f: Own) => f.mime === 'application/pdf' || f.original_name.toLowerCase().endsWith('.pdf')
export const isImage = (f: Own) => f.mime.startsWith('image/')

/** Pages d'un document fourni, en images : une image telle quelle, un PDF page par page ; rien pour un fichier Word. */
export async function filePages(file: Own): Promise<string[]> {
  if (isImage(file)) return [file.url]
  if (!isPdf(file)) return []
  const pdfjs = await import('pdfjs-dist')
  const worker = (await import('pdfjs-dist/build/pdf.worker.min.mjs?url')).default
  pdfjs.GlobalWorkerOptions.workerSrc = worker
  const data = new Uint8Array(await (await fetch(file.url, { credentials: 'include' })).arrayBuffer())
  const pdf = await pdfjs.getDocument({ data }).promise
  const out: string[] = []
  for (let i = 1; i <= Math.min(pdf.numPages, 60); i++) {
    const page = await pdf.getPage(i)
    const viewport = page.getViewport({ scale: 2 })
    const canvas = document.createElement('canvas')
    canvas.width = viewport.width
    canvas.height = viewport.height
    await page.render({ canvasContext: canvas.getContext('2d')!, viewport }).promise
    out.push(canvas.toDataURL('image/jpeg', 0.9))
  }
  return out
}
