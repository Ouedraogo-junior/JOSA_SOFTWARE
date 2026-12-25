import { useEffect, useState } from 'react'
import type { DocSection } from './api'

type Own = NonNullable<DocSection['file']>

/**
 * Document fourni par l'utilisateur, affiché et imprimé à la place du document généré :
 * un PDF page par page (rendu en images), une image telle quelle ; un fichier Word ne peut pas être affiché ici.
 */
export function FileSheets({ file }: { file: Own }) {
  const isPdf = file.mime === 'application/pdf' || file.original_name.toLowerCase().endsWith('.pdf')
  const isImage = file.mime.startsWith('image/')
  const [pages, setPages] = useState<string[] | null>(null)
  const [failed, setFailed] = useState(false)

  useEffect(() => {
    if (!isPdf) return
    let cancelled = false
    ;(async () => {
      try {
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
        if (!cancelled) setPages(out)
      } catch {
        if (!cancelled) setFailed(true)
      }
    })()
    return () => { cancelled = true }
  }, [file.url, isPdf])

  if (isImage) {
    return <section className="paper paper-file"><img src={file.url} alt={file.original_name} /></section>
  }
  if (isPdf && pages) {
    return <>{pages.map((src, i) => <section key={i} className="paper paper-file"><img src={src} alt={`${file.original_name}, page ${i + 1}`} /></section>)}</>
  }
  return (
    <section className="paper paper-file paper-file-note">
      {isPdf && !failed ? <div className="spinner" /> : (
        <p>
          <b>Document fourni : {file.original_name}</b><br />
          {isPdf ? 'Ce PDF ne peut pas être affiché.' : 'Un fichier Word ne peut pas être affiché ici.'}{' '}
          <a href={file.url} target="_blank" rel="noopener">Ouvrir le fichier</a> pour l'imprimer séparément, ou envoyez-le en PDF.
        </p>
      )}
    </section>
  )
}
