import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { errorMessage } from '../../../shared/api/client'
import { fieldErrors } from '../../../shared/api/resources'
import { useToast } from '../../../shared/ui/Toast'
import { useMarketWrite, type MarketDetail, type StepKey } from '../api'

/**
 * Enregistrement d'une étape (PUT /markets/{id}/steps/{étape}).
 * Avec « complete », l'étape est terminée et on ouvre l'étape en cours suivante.
 */
export function useStepSave(market: MarketDetail, step: StepKey) {
  const write = useMarketWrite(market.id)
  const toast = useToast()
  const navigate = useNavigate()
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [error, setError] = useState<string | null>(null)
  const title = market.steps.find((s) => s.key === step)?.title

  async function save(data: Record<string, unknown>, complete: boolean, before?: () => Promise<unknown>) {
    setError(null)
    try {
      if (before) await before()
      const next = await write.mutateAsync({ method: 'put', url: `/steps/${step}`, data: { ...data, complete } })
      setErrors({})
      if (complete) {
        toast(`Étape « ${title} » terminée.`)
        navigate(`/marches/public/${market.id}/${next.current_step}`)
      } else {
        toast('Modifications enregistrées.')
      }
      return true
    } catch (err) {
      const f = fieldErrors(err)
      setErrors(f)
      setError(Object.keys(f).length ? Object.values(f).filter(Boolean)[0] ?? 'Vérifiez les champs signalés.' : errorMessage(err))
      return false
    }
  }

  return { save, errors, setErrors, error, busy: write.isPending }
}
