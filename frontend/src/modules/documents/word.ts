import type { Branding, DocResponse } from './api'
import { filePages } from './filePages'
import { isInvoice } from './invoiceFill'

/**
 * « Télécharger (Word) » : un vrai fichier .docx, fidèle à l'aperçu et modifiable dans Word.
 * La bibliothèque n'est chargée qu'au premier téléchargement.
 */
export async function downloadWord(d: DocResponse, b: Branding, withSign: boolean) {
  const { buildWord } = await import('./wordDocument')
  const shown = preview(d)
  const blob = await buildWord(d, b, { withSign, short: shown.map((s) => s.short), fill: shown.map((s) => s.fill), pages: (s) => filePages(s.file!).catch(() => []) })
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = `${d.title} - ${d.market.title.slice(0, 50).trim()}.docx`.replace(/[\\/:*?"<>|\n]/g, '-')
  a.click()
  setTimeout(() => URL.revokeObjectURL(url), 2000)
}

/**
 * Repris de l'aperçu, pour chaque section : tient-elle sur une feuille (elle est alors centrée en hauteur),
 * et combien de lignes vides prolongent la facture (son titre, lui, reste en haut).
 */
function preview(d: DocResponse): { short: boolean; fill: number }[] {
  const sheets = Array.from(document.querySelectorAll('.papers > .paper:not(.paper-file)'))
  let k = 0
  return d.sections.map((s) => {
    if (s.file) return { short: false, fill: 0 }
    const sheet = sheets[k++]
    const r = sheet?.getBoundingClientRect()
    const fill = sheet?.querySelectorAll('.inv-fill').length ?? 0
    const short = !isInvoice(s.html) && !!r && r.width > 0 && r.height / r.width <= (297 / 210) * 1.01
    return { short, fill }
  })
}
