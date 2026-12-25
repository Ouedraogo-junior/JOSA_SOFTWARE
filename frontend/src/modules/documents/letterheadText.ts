import type { Branding } from './api'

/** Identifiants, contacts et activités imprimés sur le papier à en-tête généré. */
export const ids = (b: Branding) => [b.rccm && `RCCM : ${b.rccm}`, b.ifu && `IFU : ${b.ifu}`, b.bank_account].filter(Boolean) as string[]
export const contacts = (b: Branding) => [b.address, b.city, b.phone, b.email].filter(Boolean) as string[]
export const lines = (b: Branding) => (b.letterhead_tagline ?? '').split('\n').map((x) => x.trim()).filter(Boolean)
