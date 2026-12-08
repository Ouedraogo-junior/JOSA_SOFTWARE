export type Role = 'admin' | 'agent'

export interface StructureSummary {
  id: number
  name: string
  acronym: string | null
  role: Role
  brand_color: string | null
  accent_color: string | null
  logo_url: string | null
  /** Accès du support FasoDev (« Entrer dans une structure »). */
  support?: boolean
  support_until?: string
}

export interface SessionUser {
  id: number
  name: string
  username: string | null
  email: string | null
  is_platform_admin: boolean
  must_change_password: boolean
}

export interface Session {
  user: SessionUser
  structures: StructureSummary[]
}
