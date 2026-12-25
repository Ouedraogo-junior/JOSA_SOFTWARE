import { useLayoutEffect, useRef, type ReactNode } from 'react'
import type { Branding, DocResponse } from './api'
import { keepFilled } from './invoiceFill'
import { GeneratedFooter, GeneratedHeader } from './Letterhead'

const usesImages = (b: Branding) => (b.letterhead_mode ?? (b.header_url || b.footer_url ? 'image' : 'generated')) === 'image'

/** Bandeau du haut : papier à en-tête importé (images) ou généré (modèle choisi dans Paramètres › Entreprise). */
export function LetterHeader({ b }: { b: Branding }) {
  if (usesImages(b)) return b.header_url ? <img className="lh-img" src={b.header_url} alt="" /> : null
  return <GeneratedHeader b={b} />
}

export function LetterFooter({ b }: { b: Branding }) {
  if (usesImages(b)) return b.footer_url ? <img className="lh-img" src={b.footer_url} alt="" /> : null
  return <GeneratedFooter b={b} />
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
export function PaperSheet({ b, fill, children }: {
  b: Branding
  /** Facture : contenu à prolonger par des lignes vides jusqu'en bas de la page. */
  fill?: string
  children: ReactNode
}) {
  const sheet = useRef<HTMLElement>(null)
  useLayoutEffect(() => (fill && sheet.current ? keepFilled(sheet.current) : undefined), [fill, b])
  return (
    <section ref={sheet} className="paper" style={{ ['--brand-doc' as string]: b.brand_color ?? '#1f3a5f' }}>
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
