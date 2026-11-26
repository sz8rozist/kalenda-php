/** Dátum-segédek: helyi naptári napok "YYYY-MM-DD" szövegként (időzóna-eltolódás nélkül). */

export function toISO(date: Date): string {
  const y = date.getFullYear()
  const m = String(date.getMonth() + 1).padStart(2, '0')
  const d = String(date.getDate()).padStart(2, '0')
  return `${y}-${m}-${d}`
}

export function parseISO(iso: string): Date {
  const [y, m, d] = iso.split('-').map(Number)
  return new Date(y!, m! - 1, d!)
}

export function addDays(date: Date, days: number): Date {
  const next = new Date(date)
  next.setDate(next.getDate() + days)
  return next
}

export function addMonths(date: Date, months: number): Date {
  return new Date(date.getFullYear(), date.getMonth() + months, 1)
}

/** A hét hétfője. */
export function startOfWeek(date: Date): Date {
  const dow = (date.getDay() + 6) % 7
  return addDays(new Date(date.getFullYear(), date.getMonth(), date.getDate()), -dow)
}

/** A hónap rácsa: 6 hét (42 nap), hétfőtől. */
export function monthGrid(cursor: Date): Date[] {
  const first = new Date(cursor.getFullYear(), cursor.getMonth(), 1)
  const start = startOfWeek(first)
  return Array.from({ length: 42 }, (_, i) => addDays(start, i))
}

export function weekDays(cursor: Date): Date[] {
  const start = startOfWeek(cursor)
  return Array.from({ length: 7 }, (_, i) => addDays(start, i))
}

export const DAY_SHORT = ['H', 'K', 'Sze', 'Cs', 'P', 'Szo', 'V'] as const

const MONTHS = ['január', 'február', 'március', 'április', 'május', 'június', 'július', 'augusztus', 'szeptember', 'október', 'november', 'december']

export function monthLabel(date: Date): string {
  return `${date.getFullYear()}. ${MONTHS[date.getMonth()]}`
}

const WEEKDAYS = ['vasárnap', 'hétfő', 'kedd', 'szerda', 'csütörtök', 'péntek', 'szombat']

export function dayLabel(date: Date): string {
  return `${date.getMonth() + 1}. ${String(date.getDate()).padStart(2, '0')}. ${WEEKDAYS[date.getDay()]}`
}

/** "2026-11-30T10:00:00" → "10:00" */
export function timeOf(local: string): string {
  return local.slice(11, 16)
}

/** "2026-11-30T10:00:00" → perc éjféltől */
export function minutesOf(local: string): number {
  return Number(local.slice(11, 13)) * 60 + Number(local.slice(14, 16))
}

export function dateOf(local: string): string {
  return local.slice(0, 10)
}
