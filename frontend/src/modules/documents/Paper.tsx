import type { ReactNode } from 'react'
import type { Branding, DocResponse } from './api'

/** Bandeau du haut : image du papier à en-tête, sinon nom et identifiants de la structure. */
export function LetterHeader({ b }: { b: Branding }) {
  if (b.header_url) return <img className="lh-img" src={b.header_url} alt="" />
  return (
    <div className="lh-text" style={{ borderColor: b.brand_color ?? undefined }}>
      <b style={{ color: b.brand_color ?? undefined }}>{b.name}</b>
      <span>{[b.rccm && `RCCM : ${b.rccm}`, b.ifu && `IFU : ${b.ifu}`, b.bank_account].filter(Boolean).join('  |  ')}</span>
    </div>
  )
}

export function LetterFooter({ b }: { b: Branding }) {
  if (b.footer_url) return <img className="lh-img" src={b.footer_url} alt="" />
  if (b.header_url) return null
  return (
    <div className="lf-text" style={{ borderColor: b.brand_color ?? undefined }}>
      {[b.address, b.city, b.phone, b.email].filter(Boolean).join('  •  ')}
    </div>
  )
}

/** Bloc de signature des documents du client : structure, fonction, signature et cachet, nom, lieu et date. */
export function SignBlock({ sign, b, withImages }: { sign: DocResponse['sign']; b: Branding; withImages: boolean }) {
  return (
    <div className="sign-block">
      <b>{sign.company}</b>
      <b>{sign.title.startsWith('Le ') || sign.title.startsWith('La ') ? sign.title : `Le ${sign.title}`}</b>
      <div className="sign-images">
        {withImages && b.signature_url && <img className="sign-img" src={b.signature_url} alt="Signature" />}
        {withImages && b.stamp_url && <img className="stamp-img" src={b.stamp_url} alt="Cachet" />}
      </div>
      <b className="sign-name">{sign.name}</b>
      <span>Fait à {sign.place}, le {sign.date}</span>
    </div>
  )
}

/**
 * Une feuille A4. À l'écran : en-tête et pied de page dans la feuille.
 * À l'impression : le tableau réserve leur place sur chaque page, et les bandeaux fixes s'y impriment.
 */
export function PaperSheet({ b, children }: { b: Branding; children: ReactNode }) {
  return (
    <section className="paper" style={{ ['--brand-doc' as string]: b.brand_color ?? '#1f3a5f' }}>
      <table className="paper-frame">
        <thead><tr><td><div className="paper-head"><LetterHeader b={b} /></div></td></tr></thead>
        <tfoot><tr><td><div className="paper-foot"><LetterFooter b={b} /></div></td></tr></tfoot>
        <tbody><tr><td className="paper-body">{children}</td></tr></tbody>
      </table>
    </section>
  )
}

/** Bandeaux répétés sur chaque page imprimée (invisibles à l'écran). */
export function PrintBands({ b }: { b: Branding }) {
  return (
    <>
      <div className="print-band print-band-head"><LetterHeader b={b} /></div>
      <div className="print-band print-band-foot"><LetterFooter b={b} /></div>
    </>
  )
}
