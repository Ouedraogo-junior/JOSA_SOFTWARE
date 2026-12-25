import { useRef, useState } from 'react'
import { errorMessage } from '../../../shared/api/client'
import { uploadFile } from '../../../shared/api/resources'
import { Icon } from '../../../shared/ui/Icon'
import { useToast } from '../../../shared/ui/Toast'
import { useMarketWrite, type MarketDetail } from '../api'

/**
 * Dossier de paiement (étape 12) : les cinq pièces à remettre pour être payé. Une pièce déjà présente dans
 * le logiciel (PV, contrat, bordereau signé, attestation AJE du dossier) est reprise d'office ; on peut la remplacer.
 */
export function PaymentDossier({ market: m, closed }: { market: MarketDetail; closed: boolean }) {
  const toast = useToast()
  const write = useMarketWrite(m.id)
  const [busy, setBusy] = useState<string | null>(null)
  const input = useRef<HTMLInputElement>(null)
  const target = useRef<string | null>(null)
  const pieces = m.payment_dossier
  const have = pieces.filter((p) => p.file).length

  async function attach(file: File) {
    const key = target.current
    if (!key) return
    setBusy(key)
    try {
      const stored = await uploadFile(file)
      await write.mutateAsync({ method: 'post', url: '/files', data: { file_id: stored.id, step: 'paiement', label: key } })
      toast('Pièce ajoutée au dossier de paiement.')
    } catch (err) {
      toast(errorMessage(err), 'error')
    } finally {
      setBusy(null)
    }
  }

  async function remove(id: number) {
    try {
      await write.mutateAsync({ method: 'delete', url: `/files/${id}` })
    } catch (err) {
      toast(errorMessage(err), 'error')
    }
  }

  return (
    <section className="card step-card">
      <div className="card-h">
        <h3>Dossier de paiement</h3>
        <span className={`badge ${have === pieces.length ? 'badge-green' : 'badge-amber'}`}>{have} / {pieces.length} pièces</span>
      </div>
      <div className="card-b">
        <div className="progress"><i style={{ width: `${(have / pieces.length) * 100}%` }} /></div>
        <ul className="provide-list pay-dossier">
          {pieces.map((p) => (
            <li key={p.key} className={p.file ? 'is-provided' : undefined}>
              <span className="provide-name">
                {p.file ? <Icon name="check" className="icon ok" /> : <Icon name="doc" className="icon muted" />}
                <span>
                  <b className="small">{p.label}</b>
                  {p.file && (
                    <span className="tiny muted pay-source">
                      <a href={p.file.url} target="_blank" rel="noopener">{p.file.original_name}</a>
                      {p.source === 'auto' && p.source_label ? ` · ${p.source_label}` : ''}
                    </span>
                  )}
                </span>
              </span>
              {!closed && (
                <span className="provide-at">
                  {p.attachment_id && (
                    <button type="button" className="btn btn-ghost icon-btn" aria-label={`Retirer ${p.label}`} onClick={() => remove(p.attachment_id!)}>
                      <Icon name="trash" />
                    </button>
                  )}
                  <button type="button" className="btn btn-sm" disabled={busy === p.key}
                    onClick={() => { target.current = p.key; input.current?.click() }}>
                    <Icon name="upload" /> {busy === p.key ? 'Envoi…' : p.file ? 'Remplacer' : 'Joindre'}
                  </button>
                </span>
              )}
            </li>
          ))}
        </ul>
        <input ref={input} type="file" hidden accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.doc,.docx,image/*"
          onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) attach(f) }} />
        <p className="tiny muted">Le dossier ne bloque pas la clôture ; tant qu'il est incomplet, une alerte le rappelle après la facture.</p>
      </div>
    </section>
  )
}
