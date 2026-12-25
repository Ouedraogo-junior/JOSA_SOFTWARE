/**
 * Facture courte : le titre reste en haut de la page et des lignes vides prolongent le tableau,
 * si bien que les totaux et la signature arrivent en bas, comme sur une facture à carreaux.
 * Le nombre de lignes dépend de la place réellement libre (en-tête, longueur des désignations, cachet).
 */
const ROW = '<tr class="inv-fill"><td>&nbsp;</td><td></td><td></td><td></td><td></td><td></td><td></td></tr>'

/** Marge gardée en bas de page, en mm : Safari et l'iPhone impriment sur une page un peu plus courte. */
const RESERVE = 10

export const isInvoice = (html: string) => html.includes('class="inv"')

export function addRows(root: ParentNode, count: number) {
  const body = root.querySelector('.inv:not(.dn) .inv-table > tbody')
  if (body && count > 0) body.insertAdjacentHTML('beforeend', ROW.repeat(count))
}

/** Remet le tableau à la bonne longueur pour la feuille affichée. */
export function fillInvoice(paper: HTMLElement) {
  paper.querySelectorAll('.inv-fill').forEach((r) => r.remove())
  const sheet = paper.getBoundingClientRect()
  const mm = sheet.width / 210 // la feuille peut être affichée réduite ou agrandie
  const cell = paper.querySelector('.paper-body')
  const last = cell?.lastElementChild
  // Plus d'une page : le tableau remplit déjà la feuille.
  if (!cell || !last || !mm || sheet.height > 298 * mm) return
  const free = cell.getBoundingClientRect().bottom - last.getBoundingClientRect().bottom - RESERVE * mm
  addRows(paper, 1)
  const row = paper.querySelector('.inv-fill')
  if (!row) return
  const count = Math.floor(free / row.getBoundingClientRect().height)
  if (count < 1) row.remove()
  else addRows(paper, count - 1)
}

/** Suit les changements de taille (images de l'en-tête chargées, cachet affiché ou non). Renvoie l'arrêt du suivi. */
export function keepFilled(paper: HTMLElement): () => void {
  fillInvoice(paper)
  const watch = new ResizeObserver(() => fillInvoice(paper))
  paper.querySelectorAll('.paper-head, .paper-foot, .sign-block').forEach((el) => watch.observe(el))
  return () => watch.disconnect()
}
