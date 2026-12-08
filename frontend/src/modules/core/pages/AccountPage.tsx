import { useState } from 'react'
import { api, errorMessage } from '../../../shared/api/client'
import { fieldErrors } from '../../../shared/api/resources'
import { FormFields } from '../../../shared/ui/form/FormFields'
import type { FieldDef, Values } from '../../../shared/ui/form/fields'
import { useToast } from '../../../shared/ui/Toast'
import { useSession } from '../auth/session'
import { NotificationSettings } from './NotificationSettings'

const FIELDS: FieldDef[] = [
  { name: 'current_password', label: 'Mot de passe actuel', type: 'password', required: true, autoComplete: 'current-password', wide: true },
  { name: 'password', label: 'Nouveau mot de passe', type: 'password', required: true, autoComplete: 'new-password', hint: 'Au moins 6 caractères.' },
  { name: 'password_confirmation', label: 'Confirmer le nouveau mot de passe', type: 'password', required: true, autoComplete: 'new-password' },
]

/** Informations du compte connecté et changement de mot de passe. */
export function AccountPage() {
  const { session, structure } = useSession()
  const toast = useToast()
  const [values, setValues] = useState<Values>({})
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const user = session?.user

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    try {
      await api.put('/me/password', values)
      setValues({})
      setErrors({})
      toast('Mot de passe modifié.')
    } catch (err) {
      setErrors(fieldErrors(err))
      toast(errorMessage(err), 'error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="account">
      <div className="resource-head">
        <div>
          <h1>Mon compte</h1>
        </div>
      </div>
      <section className="card account-card">
        <dl>
          <dt>Nom</dt><dd>{user?.name}</dd>
          <dt>Pseudo</dt><dd>{user?.username ?? '—'}</dd>
          <dt>E-mail</dt><dd>{user?.email ?? '—'}</dd>
          <dt>Rôle</dt><dd>{structure?.role === 'admin' ? 'Administrateur' : 'Agent'} — {structure?.name}</dd>
        </dl>
      </section>
      {user && <NotificationSettings userId={user.id} />}
      <form className="card account-card" onSubmit={submit} noValidate>
        <h2>Changer de mot de passe</h2>
        <FormFields fields={FIELDS} values={values} errors={errors}
          onChange={(n, v) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }} />
        <button className="btn btn-primary btn-block" disabled={busy}>{busy ? 'Enregistrement…' : 'Changer le mot de passe'}</button>
      </form>
    </div>
  )
}
