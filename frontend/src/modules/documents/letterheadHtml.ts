import type { Branding } from './api'

/** Identifiants, contacts et activités imprimés sur le papier à en-tête généré. */
export const ids = (b: Branding) => [b.rccm && `RCCM : ${b.rccm}`, b.ifu && `IFU : ${b.ifu}`, b.bank_account].filter(Boolean) as string[]
export const contacts = (b: Branding) => [b.address, b.city, b.phone, b.email].filter(Boolean) as string[]
export const lines = (b: Branding) => (b.letterhead_tagline ?? '').split('\n').map((x) => x.trim()).filter(Boolean)

/** Même papier à en-tête, en HTML simple pour le fichier Word. */
export function generatedHtml(b: Branding): { header: string; footer: string } {
  const brand = b.brand_color ?? '#0b2d63'
  const accent = b.accent_color ?? '#f07f0a'
  const esc = (s: string) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]!)
  const logo = b.logo_url ? `<img src="${new URL(b.logo_url, window.location.origin).href}" style="height:60pt">` : ''
  const header = `<table style="width:100%;border:0;border-bottom:3pt solid ${accent}"><tr>
    ${logo ? `<td style="border:0;width:80pt">${logo}</td>` : ''}
    <td style="border:0"><b style="font-size:15pt;color:${brand}">${esc(b.name)}</b>${lines(b).map((l) => `<br><span style="font-size:8.5pt;color:#444">${esc(l)}</span>`).join('')}</td>
    <td style="border:0;text-align:right;font-size:8.5pt;color:#444">${ids(b).map(esc).join('<br>')}</td></tr></table>`
  const footer = contacts(b).length
    ? `<p style="border-top:2pt solid ${brand};padding-top:4pt;text-align:center;font-size:8.5pt;color:#444">${contacts(b).map(esc).join(' • ')}</p>` : ''
  return { header, footer }
}
