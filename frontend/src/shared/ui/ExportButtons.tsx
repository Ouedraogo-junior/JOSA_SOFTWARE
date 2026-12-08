import { useState } from 'react'
import { errorMessage } from '../api/client'
import { exportExcel, exportPdf, type ExportSpec } from '../lib/exportList'
import { Icon } from './Icon'
import { useToast } from './Toast'

/** Boutons « Excel » et « PDF » d'une liste : exportent les lignes affichées (filtres compris). */
export function ExportButtons<T>({ spec, disabled }: { spec: () => ExportSpec<T>; disabled?: boolean }) {
  const toast = useToast()
  const [busy, setBusy] = useState(false)

  async function excel() {
    setBusy(true)
    try {
      await exportExcel(spec())
    } catch (err) {
      toast(errorMessage(err), 'error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="export-buttons" role="group" aria-label="Exporter la liste">
      <button type="button" className="btn btn-sm" disabled={disabled || busy} onClick={excel}><Icon name="download" /> Excel</button>
      <button type="button" className="btn btn-sm" disabled={disabled} onClick={() => exportPdf(spec())}><Icon name="print" /> PDF</button>
    </div>
  )
}
