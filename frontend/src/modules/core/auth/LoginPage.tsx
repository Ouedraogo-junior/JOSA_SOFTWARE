import { useState, type FormEvent } from 'react'
import { Navigate } from 'react-router-dom'
import { errorMessage } from '../../../shared/api/client'
import { PwaBanner } from '../../../shared/pwa/PwaBanner'
import { useSession } from './session'
import './auth.css'

export function LoginPage() {
  const { session, login: signIn } = useSession()
  const [login, setLogin] = useState('')
  const [password, setPassword] = useState('')
  const [remember, setRemember] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  if (session) return <Navigate to="/" replace />

  async function onSubmit(e: FormEvent) {
    e.preventDefault()
    setError(null)
    setBusy(true)
    try {
      await signIn({ login, password, remember })
    } catch (err) {
      setError(errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="auth">
      <PwaBanner />
      <section className="auth-hero">
        <div className="auth-mark" aria-hidden="true" />
        <h1>Suivi des marchés</h1>
        <p>De l'achat du dossier jusqu'au paiement, avec chaque dépense validée.</p>
      </section>

      <form className="auth-card card" onSubmit={onSubmit} noValidate>
        <h2>Connexion</h2>
        {error && (
          <div className="alert alert-error" role="alert">
            {error}
          </div>
        )}
        <div className="field">
          <label htmlFor="login">Identifiant</label>
          <input
            id="login"
            type="text"
            autoComplete="username"
            autoCapitalize="none"
            autoCorrect="off"
            spellCheck={false}
            value={login}
            onChange={(e) => setLogin(e.target.value)}
            aria-describedby="login-hint"
            required
          />
          <span id="login-hint" className="field-hint">
            Votre pseudo ou votre adresse e-mail
          </span>
        </div>
        <div className="field">
          <label htmlFor="password">Mot de passe</label>
          <input
            id="password"
            type="password"
            autoComplete="current-password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            required
          />
        </div>
        <label className="auth-remember">
          <input type="checkbox" checked={remember} onChange={(e) => setRemember(e.target.checked)} />
          Rester connecté sur cet appareil
        </label>
        <button className="btn btn-primary btn-block" disabled={busy || !login.trim() || !password}>
          {busy ? 'Connexion…' : 'Se connecter'}
        </button>
      </form>
    </div>
  )
}
