import type { Branding, DocResponse } from './api'
import { generatedHtml } from './letterheadHtml'

/**
 * « Télécharger (Word) » de la maquette : le document en HTML que Word ouvre directement,
 * pour signer à la main ou retoucher. L'en-tête et le pied de page sont repris en images.
 */
export function downloadWord(d: DocResponse, b: Branding) {
  const origin = window.location.origin
  const img = (url: string | null) => (url ? `<img src="${new URL(url, origin).href}" style="width:100%">` : '')
  const sign = `<p style="text-align:right;margin-top:24pt"><b>${d.sign.company}</b><br><b>${d.sign.title}</b><br><br><br><br><b><u>${d.sign.name ?? ''}</u></b><br>Fait à ${d.sign.place}, le ${d.sign.date}</p>`
  const images = (b.letterhead_mode ?? (b.header_url || b.footer_url ? 'image' : 'generated')) === 'image'
  const generated = images ? null : generatedHtml(b)
  const head = generated ? generated.header : img(b.header_url)
  const foot = generated ? generated.footer : img(b.footer_url)
  const body = d.sections.map((s, i) =>
    `${i ? '<br style="page-break-before:always">' : ''}${head}<div>${s.html}</div>${s.sign ? sign : ''}${foot}`).join('')
  const html = `<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word"><head><meta charset="utf-8">
<style>body{font-family:Arial,sans-serif;font-size:10.5pt} table{border-collapse:collapse;width:100%} td,th{border:1px solid #222;padding:3pt 4pt;vertical-align:middle}
th{background:#d9d9d9} .title{text-align:center;font-weight:bold;text-decoration:underline;font-size:13pt} .right{text-align:right} .center{text-align:center}
.justify{text-align:justify} .c{text-align:center} .r{text-align:right} .missing{background:#fff3c4}</style></head><body>${body}</body></html>`
  const url = URL.createObjectURL(new Blob(['﻿', html], { type: 'application/msword' }))
  const a = document.createElement('a')
  a.href = url
  a.download = `${d.title} - ${d.market.title.slice(0, 50)}.doc`.replace(/[\\/:*?"<>|]/g, '-')
  a.click()
  setTimeout(() => URL.revokeObjectURL(url), 2000)
}
