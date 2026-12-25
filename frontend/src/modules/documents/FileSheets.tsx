import { useEffect, useState } from 'react'
import type { DocSection } from './api'
import { filePages, isImage, isPdf } from './filePages'

type Own = NonNullable<DocSection['file']>

/**
 * Document fourni par l'utilisateur, affiché et imprimé à la place du document généré :
 * un PDF page par page (rendu en images), une image telle quelle ; un fichier Word ne peut pas être affiché ici.
 */
export function FileSheets({ file }: { file: Own }) {
  const pdf = isPdf(file)
  const [pages, setPages] = useState<string[] | null>(null)
  const [failed, setFailed] = useState(false)

  useEffect(() => {
    if (!pdf) return
    let cancelled = false
    filePages(file)
      .then((out) => { if (!cancelled) setPages(out) })
      .catch(() => { if (!cancelled) setFailed(true) })
    return () => { cancelled = true }
  }, [file, pdf])

  if (isImage(file)) {
    return <section className="paper paper-file"><img src={file.url} alt={file.original_name} /></section>
  }
  if (pdf && pages) {
    return <>{pages.map((src, i) => <section key={i} className="paper paper-file"><img src={src} alt={`${file.original_name}, page ${i + 1}`} /></section>)}</>
  }
  return (
    <section className="paper paper-file paper-file-note">
      {pdf && !failed ? <div className="spinner" /> : (
        <p>
          <b>Document fourni : {file.original_name}</b><br />
          {pdf ? 'Ce PDF ne peut pas être affiché.' : 'Un fichier Word ne peut pas être affiché ici.'}{' '}
          <a href={file.url} target="_blank" rel="noopener">Ouvrir le fichier</a> pour l'imprimer séparément, ou envoyez-le en PDF.
        </p>
      )}
    </section>
  )
}
