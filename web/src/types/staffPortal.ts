import type { Appointment, AppointmentStatus } from './booking'

/** A munkatársi portál válaszai (a Java Portal*Response tükre, snake_case mezőkkel). */
export interface PortalStaff {
  id: number
  name: string
  email: string | null
  phone: string | null
  bio: string | null
  color: string
  calendar_feed_url?: string | null
}

export interface PortalClockState {
  open_since: string | null
  is_stale: boolean
}

/** A foglalás a portálon: a munkatárs mezője nélkül, `can_manage` jelzi, hogy még kezelhető. */
export type PortalAppointment = Omit<Appointment, 'staff'> & { can_manage?: boolean }

export interface PortalDashboard {
  staff: PortalStaff
  business: { id: number; name: string; slug: string; plan_features: Record<string, number | boolean> }
  today_count: number
  upcoming: PortalAppointment[]
  /** null = a munkaidő-modul nem elérhető a csomagban. */
  time_clock: PortalClockState | null
}

export interface PortalCalendar {
  appointments: PortalAppointment[]
  leaves: { date_from: string; date_to: string; reason: string }[]
}

export interface PortalTimesheet {
  month: string
  entries: { id: number; clock_in_at: string; clock_out_at: string | null; break_minutes: number; worked_minutes: number | null; note: string | null }[]
  planned_minutes: number
  clocked_minutes: number
  appointment_minutes: number
  time_clock: PortalClockState | null
}

export interface PortalLeaveRequest {
  id: number
  date_from: string
  date_to: string
  reason: string | null
  status: 'pending' | 'approved' | 'rejected' | 'cancelled'
  response_note: string | null
}

export const LEAVE_STATUS_LABEL: Record<PortalLeaveRequest['status'], string> = {
  pending: 'Elbírálásra vár',
  approved: 'Jóváhagyva',
  rejected: 'Elutasítva',
  cancelled: 'Visszavonva',
}

export type { AppointmentStatus }
