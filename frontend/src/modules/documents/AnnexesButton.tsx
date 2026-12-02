import { useState } from 'react'
import { api, errorMessage } from '../../shared/api/client'
import type { StoredFile } from '../../shared/api/resources'
import { Icon } from '../../shared/ui/Icon'
import { useToast } from '../../shared/ui/Toast'
import type { MarketDetail } from '../markets/api'
import { download, mergeAnnexes, type Annex } from './annexes'

type OverviewRow = { type: { code: string; name: string }; status: string; piece: { file: StoredFile | null } | null }

/**
 * Pièces scannées de l'offre technique en un seul PDF :
 * pièces administratives à jour (Paramètres › Pièces administratives) puis pièces jointes à l'étape 4.
 */
export function AnnexesButton({ market, block = false }: { market: MarketDetail; block?: boolean }) {
  const toast = useToast()
  const [busy, setBusy] = useState(false)

  async function run() {
    setBusy(true)
    try {
      const { data } = await api.get<OverviewRow[]>('/company-admin-pieces/overview')
      const pieces: Annex[] = data
        .filter((r) => r.piece?.file && r.status !== 'expiree')
        .map((r) => ({ label: `${r.type.code} — ${r.type.name}`, url: r.piece!.file!.url, mime: r.piece!.file!.mime, name: r.piece!.file!.original_name }))
      const scans: Annex[] = market.files.filter((f) => f.step === 'technique')
        .map((f) => ({ label: f.label || f.file.original_name, url: f.file.url, mime: f.file.mime, name: f.file.original_name }))
      const all = [...pieces, ...scans]
      if (all.length === 0) {
        toast('Aucune pièce scannée à assembler.', 'error')
        return
      }
      const { bytes, skipped } = await mergeAnnexes(all)
      download(bytes, `Annexes offre technique - ${market.authority?.acronym ?? market.id}.pdf`)
      toast(skipped.length
        ? `PDF prêt (${all.length - skipped.length} pièce(s)). Non incluses : ${skipped.join(', ')}.`
        : `PDF prêt : ${all.length} pièce(s) assemblée(s).`)
    } catch (err) {
      toast(errorMessage(err), 'error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <button type="button" className={`btn${block ? ' btn-block' : ''}`} disabled={busy} onClick={run}>
      <Icon name="paperclip" /> {busy ? 'Assemblage…' : 'Pièces scannées en un PDF'}
    </button>
  )
}
