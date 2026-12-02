/**
 * Champs {{…}} dans l'éditeur : affichés comme des étiquettes non modifiables (valeur du marché,
 * ou libellé du champ dans un modèle), puis remis en {{…}} à l'enregistrement.
 */
const FIELD = /\{\{\s*([a-z_]+)\s*\}\}/g

const escape = (s: string) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')

export function chip(key: string, text: string, empty = false) {
  return `<span class="ph${empty ? ' ph-empty' : ''}" contenteditable="false" data-key="${escape(key)}">${escape(text)}</span>`
}

/** Texte du modèle → HTML de l'éditeur (valeurs du marché, sinon libellés des champs). */
export function toEditor(body: string, show: (key: string) => { text: string; empty?: boolean }) {
  return body.replace(FIELD, (_, key: string) => {
    const { text, empty } = show(key)
    return chip(key, text, empty)
  })
}

/** HTML de l'éditeur → texte du modèle avec {{…}}. */
export function fromEditor(root: HTMLElement): string {
  const clone = root.cloneNode(true) as HTMLElement
  clone.querySelectorAll<HTMLElement>('span.ph[data-key]').forEach((el) => {
    el.replaceWith(document.createTextNode(`{{${el.dataset.key}}}`))
  })
  return clone.innerHTML.replace(/&nbsp;/g, ' ').trim()
}
