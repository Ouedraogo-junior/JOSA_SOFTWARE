const LABELS: Record<string, [string, string]> = {
  valide: ['Valide', 'badge-green'],
  expire_bientot: ['Expire bientôt', 'badge-amber'],
  expiree: ['Expirée', 'badge-red'],
  manquante: ['Manquante', 'badge-red'],
  sans_expiration: ['Sans expiration', 'badge-grey'],
}

/** État d'une pièce administrative. */
export function StatusBadge({ status }: { status: string }) {
  const [label, tone] = LABELS[status] ?? [status, 'badge-grey']
  return <span className={`badge ${tone}`}>{label}</span>
}
