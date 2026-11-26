import type { Component } from 'vue'
import {
  Banknote, BookOpen, Box, Building2, CalendarDays, ClipboardList, Clock, Code2, CreditCard, FileText, History, Home, IdCard,
  Landmark, LineChart, List, Megaphone, MessageSquare, Pause, Receipt, RefreshCw, Shield, Star, Timer, Sun,
  Ticket, Truck, Users, Wallet,
} from 'lucide-vue-next'

/** A vállalkozói felület menüje (az Angular-felület `nav.ts`-ének tükre). */
export interface NavItem {
  label: string
  /** A `/business/:id/` utáni útvonal. */
  path: string
  icon: Component
  /** Csak csapat módban jelenik meg. */
  teamOnly?: boolean
  /** Opcionális foglalási mód: csak akkor látszik, ha a vállalkozó bekapcsolta. */
  mode?: 'group' | 'rental'
  /** Csak az pontosan egyező útvonalon aktív. */
  exact?: boolean
  /** Az online fizetéshez kötött funkció. */
  online?: boolean
  /** A csomag funkciója (Plans::FLAGS): ha a csomag nem tartalmazza, a menüpont tiltott. */
  feature?: string
  /** Még nincs átírva – a menüben „hamarosan". */
  soon?: boolean
}

export interface NavGroup {
  title: string
  items: NavItem[]
}

export const BUSINESS_NAV: NavGroup[] = [
  { title: 'Áttekintés', items: [{ label: 'Irányítópult', path: 'dashboard', icon: Home }] },
  {
    title: 'Foglalások',
    items: [
      { label: 'Naptár', path: 'calendar', icon: CalendarDays, exact: true },
      { label: 'Csoportos alkalmak', path: 'group-sessions', icon: Users, feature: 'group_sessions', mode: 'group' },
      { label: 'Várólista', path: 'waitlist', icon: Clock, feature: 'waitlist' },
      { label: 'Szünetek', path: 'calendar/breaks', icon: Pause },
      { label: 'Szabadságok', path: 'leaves', icon: Sun },
    ],
  },
  {
    title: 'Kínálat',
    items: [
      { label: 'Szolgáltatások', path: 'services', icon: List },
      { label: 'Munkatársak', path: 'staff', icon: Users, teamOnly: true },
      { label: 'Pályák és termek', path: 'resources', icon: Landmark, feature: 'rentals', mode: 'rental' },
      { label: 'Termékek', path: 'products', icon: Box, feature: 'inventory' },
      { label: 'Beszerzés', path: 'purchasing', icon: Truck, feature: 'purchasing' },
    ],
  },
  {
    title: 'Ügyfelek',
    items: [
      { label: 'Ügyfelek', path: 'customers', icon: IdCard, feature: 'crm' },
      { label: 'Hűségprogram', path: 'loyalty', icon: Star, feature: 'loyalty' },
      { label: 'Kampányok', path: 'campaigns', icon: Megaphone, feature: 'campaigns' },
      { label: 'Bérletek és utalványok', path: 'passes', icon: Ticket, feature: 'passes' },
      { label: 'Vélemények', path: 'reviews', icon: MessageSquare, feature: 'reviews' },
    ],
  },
  {
    title: 'Pénzügyek',
    items: [
      { label: 'Pénztár', path: 'register', icon: Wallet, feature: 'register' },
      { label: 'Számlák', path: 'invoices', icon: FileText },
      { label: 'Árajánlatok', path: 'quotes', icon: ClipboardList },
      { label: 'Kiadások', path: 'expenses', icon: CreditCard, feature: 'expenses' },
      { label: 'Cash-flow', path: 'reports/cashflow', icon: LineChart, feature: 'cashflow' },
      { label: 'Könyvelői riport', path: 'reports/accounting', icon: BookOpen, feature: 'accounting_report' },
      { label: 'Stripe-kifizetések', path: 'reports/payouts', icon: Banknote, online: true },
      { label: 'Munkaidő és bér', path: 'timesheet', icon: Timer, feature: 'timesheet', teamOnly: true },
    ],
  },
  {
    title: 'Beállítások',
    items: [
      { label: 'Vállalkozás és foglalási oldal', path: 'settings', icon: Building2 },
      { label: 'Lemondási szabályok', path: 'policy', icon: Shield },
      { label: 'Előfizetés', path: 'subscription', icon: CreditCard },
      { label: 'Nyitvatartás', path: 'hours', icon: Clock },
      { label: 'Online fizetés', path: 'payment-settings', icon: CreditCard },
      { label: 'Számlázás', path: 'invoicing', icon: Receipt, feature: 'own_invoicing' },
      { label: 'Naptár-szinkron', path: 'calendar-sync', icon: RefreshCw, feature: 'calendar_sync' },
      { label: 'Beágyazás', path: 'embed', icon: Code2, feature: 'embed_widget' },
      { label: 'Tevékenységnapló', path: 'activity-log', icon: History, feature: 'activity_log' },
    ],
  },
]
