import type { Branding, DocResponse } from './api'
import { filePages } from './filePages'

/**
 * « Télécharger (Word) » : un vrai fichier .docx, fidèle à l'aperçu et modifiable dans Word.
 * La bibliothèque n'est chargée qu'au premier téléchargement.
 */
export async function downloadWord(d: DocResponse, b: Branding, withSign: boolean) {
  const { buildWord } = await import('./wordDocument')
  const blob = await buildWord(d, b, { withSign, short: onePage(d), pages: (s) => filePages(s.file!).catch(() => []) })
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = `${d.title} - ${d.market.title.slice(0, 50).trim()}.docx`.replace(/[\\/:*?"<>|\n]/g, '-')
  a.click()
  setTimeout(() => URL.revokeObjectURL(url), 2000)
}

/** Sections qui tiennent sur une feuille dans l'aperçu : elles seules sont centrées en hauteur. */
function onePage(d: DocResponse): boolean[] {
  const sheets = Array.from(document.querySelectorAll('.papers > .paper:not(.paper-file)'))
  let k = 0
  return d.sections.map((s) => {
    if (s.file) return false
    const r = sheets[k++]?.getBoundingClientRect()
    return !!r && r.width > 0 && r.height / r.width <= (297 / 210) * 1.01
  })
}
