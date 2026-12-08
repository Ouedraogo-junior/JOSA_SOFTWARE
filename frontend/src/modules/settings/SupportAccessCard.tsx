import { useQuery } from '@tanstack/react-query'
import { api } from '../../shared/api/client'
import { Icon } from '../../shared/ui/Icon'

interface Entry { id: number; user: string; reason: string; started_at: string; ended_at: string | null; open: boolean }

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }) : '—')

/** Transparence : les accès du support FasoDev à cette structure, avec leur motif. */
export function SupportAccessCard() {
  const log = useQuery({ queryKey: ['/support-sessions'], queryFn: async () => (await api.get<{ data: Entry[] }>('/support-sessions')).data.data })
  return (
    <section className="card step-card support-access">
      <div className="card-h"><h3><Icon name="shield" className="icon icon-sm" /> Accès du support FasoDev</h3></div>
      <div className="card-b">
        {!log.data?.length ? <p className="muted small">Le support n'est jamais entré dans cette structure.</p> : (
          <ul className="support-list">
            {log.data.map((e) => (
              <li key={e.id}>
                <b>{e.reason}</b>
                <span className="small muted">{e.user} · {when(e.started_at)} → {e.open ? <span className="badge badge-amber">en cours</span> : when(e.ended_at)}</span>
              </li>
            ))}
          </ul>
        )}
        <p className="tiny muted">Le support n'entre qu'avec un motif, pour 8 heures au plus ; chaque accès est noté ici.</p>
      </div>
    </section>
  )
}
