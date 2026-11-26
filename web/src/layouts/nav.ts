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
      { label: 'Csoportos alkalmak', path: 'group-sessions', icon: Users, mode: 'group' },
      { label: 'Várólista', path: 'waitlist', icon: Clock },
      { label: 'Szünetek', path: 'calendar/breaks', icon: Pause },
      { label: 'Szabadságok', path: 'leaves', icon: Sun },
    ],
  },
  {
    title: 'Kínálat',
    items: [
      { label: 'Szolgáltatások', path: 'services', icon: List },
      { label: 'Munkatársak', path: 'staff', icon: Users, teamOnly: true },
      { label: 'Pályák és termek', path: 'resources', icon: Landmark, mode: 'rental' },
      { label: 'Termékek', path: 'products', icon: Box },
      { label: 'Beszerzés', path: 'purchasing', icon: Truck },
    ],
  },
  {
    title: 'Ügyfelek',
    items: [
      { label: 'Ügyfelek', path: 'customers', icon: IdCard },
      { label: 'Hűségprogram', path: 'loyalty', icon: Star },
      { label: 'Kampányok', path: 'campaigns', icon: Megaphone },
      { label: 'Bérletek és utalványok', path: 'passes', icon: Ticket },
      { label: 'Vélemények', path: 'reviews', icon: MessageSquare },
    ],
  },
  {
    title: 'Pénzügyek',
    items: [
      { label: 'Pénztár', path: 'register', icon: Wallet },
      { label: 'Számlák', path: 'invoices', icon: FileText },
      { label: 'Árajánlatok', path: 'quotes', icon: ClipboardList },
      { label: 'Kiadások', path: 'expenses', icon: CreditCard },
      { label: 'Cash-flow', path: 'reports/cashflow', icon: LineChart },
      { label: 'Könyvelői riport', path: 'reports/accounting', icon: BookOpen },
      { label: 'Stripe-kifizetések', path: 'reports/payouts', icon: Banknote, online: true },
      { label: 'Munkaidő és bér', path: 'timesheet', icon: Timer, teamOnly: true },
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
      { label: 'Számlázás', path: 'invoicing', icon: Receipt },
      { label: 'Naptár-szinkron', path: 'calendar-sync', icon: RefreshCw, soon: true },
      { label: 'Beágyazás', path: 'embed', icon: Code2, soon: true },
      { label: 'Tevékenységnapló', path: 'activity-log', icon: History },
      { label: 'Előfizetés és csomagok', path: 'subscription/plans', icon: Star, soon: true },
    ],
  },
]
