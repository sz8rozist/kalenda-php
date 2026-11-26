import type { Component } from 'vue'
import {
  Banknote, BookOpen, Box, Building2, CalendarDays, Clock, Code2, CreditCard, FileText, History, Home, IdCard,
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
      { label: 'Naptár', path: 'calendar', icon: CalendarDays, exact: true, soon: true },
      { label: 'Csoportos alkalmak', path: 'group-sessions', icon: Users, mode: 'group', soon: true },
      { label: 'Várólista', path: 'waitlist', icon: Clock, soon: true },
      { label: 'Szünetek', path: 'calendar/breaks', icon: Pause, soon: true },
      { label: 'Szabadságok', path: 'leaves', icon: Sun, soon: true },
    ],
  },
  {
    title: 'Kínálat',
    items: [
      { label: 'Szolgáltatások', path: 'services', icon: List, soon: true },
      { label: 'Munkatársak', path: 'staff', icon: Users, teamOnly: true, soon: true },
      { label: 'Pályák és termek', path: 'resources', icon: Landmark, mode: 'rental', soon: true },
      { label: 'Termékek', path: 'products', icon: Box, soon: true },
      { label: 'Beszerzés', path: 'purchasing', icon: Truck, soon: true },
    ],
  },
  {
    title: 'Ügyfelek',
    items: [
      { label: 'Ügyfelek', path: 'customers', icon: IdCard, soon: true },
      { label: 'Hűségprogram', path: 'loyalty', icon: Star, soon: true },
      { label: 'Kampányok', path: 'campaigns', icon: Megaphone, soon: true },
      { label: 'Bérletek és utalványok', path: 'passes', icon: Ticket, soon: true },
      { label: 'Vélemények', path: 'reviews', icon: MessageSquare, soon: true },
    ],
  },
  {
    title: 'Pénzügyek',
    items: [
      { label: 'Pénztár', path: 'register', icon: Wallet, soon: true },
      { label: 'Számlák', path: 'invoices', icon: FileText, soon: true },
      { label: 'Kiadások', path: 'expenses', icon: CreditCard, soon: true },
      { label: 'Cash-flow', path: 'reports/cashflow', icon: LineChart, soon: true },
      { label: 'Könyvelői riport', path: 'reports/accounting', icon: BookOpen, soon: true },
      { label: 'Stripe-kifizetések', path: 'reports/payouts', icon: Banknote, online: true, soon: true },
      { label: 'Munkaidő és bér', path: 'timesheet', icon: Timer, teamOnly: true, soon: true },
    ],
  },
  {
    title: 'Beállítások',
    items: [
      { label: 'Vállalkozás és foglalási oldal', path: 'settings', icon: Building2, soon: true },
      { label: 'Lemondási szabályok', path: 'policy', icon: Shield, soon: true },
      { label: 'Nyitvatartás', path: 'hours', icon: Clock, soon: true },
      { label: 'Online fizetés', path: 'payment-settings', icon: CreditCard, soon: true },
      { label: 'Számlázás', path: 'invoicing', icon: Receipt, soon: true },
      { label: 'Naptár-szinkron', path: 'calendar-sync', icon: RefreshCw, soon: true },
      { label: 'Beágyazás', path: 'embed', icon: Code2, soon: true },
      { label: 'Tevékenységnapló', path: 'activity-log', icon: History, soon: true },
      { label: 'Előfizetés és csomagok', path: 'subscription/plans', icon: Star, soon: true },
    ],
  },
]
