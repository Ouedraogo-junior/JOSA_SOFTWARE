import { useState } from 'react'
import { Navigate, useNavigate } from 'react-router-dom'
import { api, errorMessage } from '../../shared/api/client'
import { fieldErrors } from '../../shared/api/resources'
import { FormFields } from '../../shared/ui/form/FormFields'
import type { Values } from '../../shared/ui/form/fields'
import { useSession } from '../core/auth/session'
import '../core/structure/structure.css'

/** Mot de passe provisoire (donné par FasoDev ou l'administrateur) : à remplacer avant d'entrer. */
export function FirstPasswordPage() {
  const { session, refresh, logout } = useSession()
  const navigate = useNavigate()
  const [values, setValues] = useState<Values>({})
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  if (!session) return <Navigate to="/connexion" replace />
  if (!session.user.must_change_password) return <Navigate to="/" replace />

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    try {
      await api.put('/me/password', values)
      await refresh()
      navigate('/', { replace: true })
    } catch (err) {
      setErrors(fieldErrors(err))
      setError(Object.keys(fieldErrors(err)).length ? null : errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="picker">
      <h1>Choisissez votre mot de passe</h1>
      <p className="muted">Bienvenue {session.user.name}. Votre mot de passe actuel est provisoire : remplacez-le par un mot de passe personnel.</p>
      <form className="card first-password" onSubmit={submit} noValidate>
        {error && <div className="alert alert-error" role="alert">{error}</div>}
        <FormFields
          fields={[
            { name: 'current_password', label: 'Mot de passe provisoire', type: 'password', required: true, autoComplete: 'current-password', wide: true },
            { name: 'password', label: 'Nouveau mot de passe', type: 'password', required: true, autoComplete: 'new-password', hint: 'Au moins 6 caractères.' },
            { name: 'password_confirmation', label: 'Confirmer le nouveau mot de passe', type: 'password', required: true, autoComplete: 'new-password' },
          ]}
          values={values} errors={errors} onChange={(n, v) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }} />
        <button className="btn btn-primary btn-block" disabled={busy}>{busy ? 'Enregistrement…' : 'Enregistrer et continuer'}</button>
      </form>
      <button className="btn btn-ghost" onClick={() => logout()}>Se déconnecter</button>
    </div>
  )
}
