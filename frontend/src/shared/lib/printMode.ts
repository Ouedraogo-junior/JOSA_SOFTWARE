/**
 * Navigateurs WebKit d'Apple : Safari sur Mac, et tous les navigateurs sur iPhone et iPad
 * (Chrome, Firefox et Edge y utilisent aussi WebKit).
 * À l'impression, ils placent les éléments « position: fixed » par rapport à l'endroit où la page
 * était défilée, et non en haut de chaque page : l'en-tête se retrouvait au milieu du texte.
 * Pour eux, les documents s'impriment donc avec l'en-tête et le pied de page dans la feuille.
 */
export function isAppleWebKit(): boolean {
  const ua = navigator.userAgent
  const ios = /iPad|iPhone|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1)
  const safari = /Safari\//.test(ua) && !/Chrome\/|Chromium\/|Edg\/|OPR\/|Firefox\//.test(ua)
  return ios || safari
}

export function applyPrintMode(): void {
  document.documentElement.classList.toggle('print-flow', isAppleWebKit())
}
