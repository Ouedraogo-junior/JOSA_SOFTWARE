import { useEffect, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useNavigate } from 'react-router-dom'
import { api } from '../../../shared/api/client'
import { Icon, type IconName } from '../../../shared/ui/Icon'

interface Hit {
  type: string
  icon: IconName
  label: string
  sub: string | null
  link: string
}

/**
 * Recherche de la barre du haut : marchés publics (intitulé, autorité, référence, n° de proforma ou de facture),
 * commandes privées et clients ; suggestions pendant la saisie, Entrée ouvre la liste des marchés filtrée.
 */
export function GlobalSearch() {
  const navigate = useNavigate()
  const [q, setQ] = useState('')
  const [term, setTerm] = useState('')
  const [open, setOpen] = useState(false)
  const [active, setActive] = useState(-1)
  const box = useRef<HTMLFormElement>(null)

  useEffect(() => {
    const t = setTimeout(() => setTerm(q.trim()), 220)
    return () => clearTimeout(t)
  }, [q])
  useEffect(() => {
    const close = (e: MouseEvent) => { if (!box.current?.contains(e.target as Node)) setOpen(false) }
    document.addEventListener('mousedown', close)
    return () => document.removeEventListener('mousedown', close)
  }, [])

  const hits = useQuery({
    queryKey: ['/search', term],
    queryFn: async () => (await api.get<{ data: Hit[] }>('/search', { params: { q: term } })).data.data,
    enabled: term.length >= 2,
    staleTime: 30_000,
  })
  const list = term.length >= 2 ? hits.data ?? [] : []

  const go = (link: string) => {
    setOpen(false)
    setQ('')
    setActive(-1)
    navigate(link)
  }

  return (
    <form ref={box} className="topbar-search" role="search" onSubmit={(e) => {
      e.preventDefault()
      if (active >= 0 && list[active]) go(list[active].link)
      else if (q.trim()) go(`/marches/public?q=${encodeURIComponent(q.trim())}`)
    }}>
      <Icon name="search" />
      <input type="search" value={q} placeholder="Rechercher un marché, une autorité, une référence…" aria-label="Rechercher"
        role="combobox" aria-expanded={open && list.length > 0} aria-controls="search-results" autoComplete="off"
        onFocus={() => setOpen(true)}
        onChange={(e) => { setQ(e.target.value); setOpen(true); setActive(-1) }}
        onKeyDown={(e) => {
          if (e.key === 'ArrowDown') { e.preventDefault(); setActive((i) => Math.min(list.length - 1, i + 1)) }
          if (e.key === 'ArrowUp') { e.preventDefault(); setActive((i) => Math.max(-1, i - 1)) }
          if (e.key === 'Escape') setOpen(false)
        }} />
      {open && term.length >= 2 && (
        <div className="search-pop" id="search-results" role="listbox">
          {hits.isLoading ? <p className="muted small">Recherche…</p> : list.length === 0 ? (
            <p className="muted small">Aucun résultat pour « {term} ».</p>
          ) : list.map((h, i) => (
            <button key={`${h.link}-${i}`} type="button" role="option" aria-selected={i === active} className={i === active ? 'is-active' : ''}
              onMouseEnter={() => setActive(i)} onClick={() => go(h.link)}>
              <span className="bell-ic tone-blue"><Icon name={h.icon} /></span>
              <span className="bell-text">
                <b>{h.label}</b>
                <span>{h.type}{h.sub ? ` · ${h.sub}` : ''}</span>
              </span>
            </button>
          ))}
          {term.length >= 2 && (
            <button type="button" className="search-all" onClick={() => go(`/marches/public?q=${encodeURIComponent(term)}`)}>
              Tous les marchés publics contenant « {term} » <Icon name="arrowRight" className="icon icon-sm" />
            </button>
          )}
        </div>
      )}
    </form>
  )
}
