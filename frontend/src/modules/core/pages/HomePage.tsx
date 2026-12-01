import { useSession } from '../auth/session'
import './home.css'

/** Accueil provisoire : le tableau de bord complet arrive dans la partie 10. */
export function HomePage() {
  const { session, structure } = useSession()
  const firstName = session?.user.name.split(' ')[0]

  return (
    <div className="home">
      <h1>Bonjour {firstName}</h1>
      <p className="muted">
        Vous êtes connecté à <b>{structure?.name}</b> en tant que{' '}
        <span className={structure?.role === 'admin' ? 'badge badge-accent' : 'badge'}>
          {structure?.role === 'admin' ? 'administrateur' : 'agent'}
        </span>
      </p>
      <div className="card home-card">
        <h2>Le logiciel se construit partie par partie</h2>
        <p className="muted">
          Les modules (marchés publics, marchés privés, dépenses, documents) apparaîtront ici et dans le menu au fil
          des livraisons.
        </p>
      </div>
    </div>
  )
}
