import type { CalendarAppointment, CalendarClosure, CalendarData, CalendarLeave } from '@/types/booking'
import { dateOf } from './dates'

/** A naptár-adatok napok szerinti lekérdezése (a nézetek közös segédje). */
export function dayIndex(data: CalendarData) {
  const byDay = new Map<string, CalendarAppointment[]>()
  for (const a of data.appointments) {
    const key = dateOf(a.start)
    const list = byDay.get(key)
    if (list) list.push(a)
    else byDay.set(key, [a])
  }

  const within = <T extends { date_from: string; date_to: string }>(items: T[], iso: string): T[] =>
    items.filter((i) => i.date_from <= iso && iso <= i.date_to)

  return {
    appointmentsOn: (iso: string): CalendarAppointment[] => byDay.get(iso) ?? [],
    closuresOn: (iso: string): CalendarClosure[] => within(data.closures, iso),
    leavesOn: (iso: string): CalendarLeave[] => within(data.leaves, iso),
  }
}

/** A foglalás megjelenítése a státusz szerint (a szín a szolgáltatásé). */
export function eventClass(status: string): string {
  switch (status) {
    case 'pending':
      return 'border-dashed opacity-90'
    case 'completed':
      return 'opacity-60'
    case 'cancelled':
    case 'no_show':
      return 'line-through opacity-40'
    default:
      return ''
  }
}
