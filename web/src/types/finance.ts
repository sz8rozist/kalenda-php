import type { PageInfo } from './booking'

export type PaymentMethod = 'cash' | 'card' | 'transfer' | 'other'
export const METHOD_LABEL: Record<string, string> = { cash: 'Készpénz', card: 'Kártya', transfer: 'Átutalás', other: 'Egyéb' }
export const KIND_LABEL: Record<string, string> = { income: 'Bevétel', cash_in: 'Befizetés a kasszába', cash_out: 'Kivét a kasszából' }

export interface RegisterPayment {
  id: number
  kind: 'income' | 'cash_in' | 'cash_out'
  method: PaymentMethod
  amount_huf: number
  appointment_id: number | null
  customer_pass_id: number | null
  description: string | null
  paid_at: string
  appointment?: { id: number; customer: { id: number; name: string } | null }
  staff?: { id: number; name: string } | null
}

export interface RegisterClosure {
  id: number
  date: string
  opening_cash_huf: number
  expected_cash_huf: number
  counted_cash_huf: number
  difference_huf: number
  note: string | null
}

export interface RegisterDay {
  date: string
  is_today: boolean
  summary: {
    payments: RegisterPayment[]
    by_method: Record<string, number>
    income_total: number
    online_total: number
    cash_in: number
    cash_out: number
    opening_cash: number
    expected_cash: number
    unpaid_appointments: { id: number; time: string; customer: string | null; service: string | null; staff: string | null; total_price_huf: number; online_paid_huf: number; due_huf: number }[]
    closure: RegisterClosure | null
  }
  recent_closures: { id: number; date: string; counted_cash_huf: number; difference_huf: number }[]
  invoicing_ready: boolean
  vat_codes: string[]
  default_vat: string
}

export interface Expense {
  id: number
  category: string
  amount_huf: number
  expense_date: string
  vendor: string | null
  is_recurring: boolean
  next_occurrence_at: string | null
  has_receipt: boolean
}

export interface ExpenseListing {
  expenses: { content: Expense[]; page: PageInfo }
  categories: string[]
}

export interface Product {
  id: number
  name: string
  description: string | null
  sku: string | null
  price_huf: number
  vat: string | null
  cost_price_huf: number | null
  supplier_id: number | null
  stock_quantity: number
  open_fraction: number
  package_size: number | null
  package_unit: string | null
  low_stock_threshold: number | null
  is_low_stock: boolean
  is_active: boolean
  sales_count?: number
}

export interface Supplier {
  id: number
  name: string
  contact_name: string | null
  email: string | null
  phone: string | null
  tax_number: string | null
  note: string | null
  is_active: boolean
  products_count?: number
  purchase_orders_count?: number
}

export interface OrderLine {
  id: number
  product_id: number | null
  description: string
  quantity: number
  received_quantity: number | null
  unit_cost_huf: number
}

export interface PurchaseOrder {
  id: number
  number: string
  status: 'draft' | 'ordered' | 'received' | 'cancelled'
  order_date: string | null
  expected_date: string | null
  total_huf: number
  note: string | null
  supplier: { id: number; name: string } | null
  items: OrderLine[]
}

export const ORDER_STATUS: Record<string, string> = { draft: 'Piszkozat', ordered: 'Megrendelve', received: 'Bevételezve', cancelled: 'Sztornózva' }

export interface TimesheetRow {
  staff_id: number
  name: string
  color: string
  is_active: boolean
  pay_type: 'hourly' | 'monthly' | null
  pay_rate_huf: number | null
  hours_source: 'clock' | 'appointments'
  planned_minutes: number
  clocked_minutes: number
  appointment_minutes: number
  worked_minutes: number
  shift_count: number
  open_since: string | null
  open_entry_id: number | null
  open_is_stale: boolean
  overtime_minutes: number
  service_commission_percent: number | null
  product_commission_percent: number | null
  base_pay_huf: number | null
  commission_huf: number | null
  estimated_pay_huf: number | null
}

export interface TimeEntry {
  id: number
  staff: { id: number; name: string; color: string } | null
  clock_in_at: string
  clock_out_at: string | null
  break_minutes: number
  worked_minutes: number | null
  is_stale: boolean
  source: string
  note: string | null
}

export interface TimesheetListing {
  entries: { content: TimeEntry[]; page: PageInfo }
  month: string
  summary: { rows: TimesheetRow[]; totals: { planned_minutes: number; worked_minutes: number; estimated_pay_huf: number; missing_pay_setup: number; overtime_minutes: number; stale_open_count: number }; closed_at: string | null }
  staff_options: { id: number; name: string; is_active: boolean }[]
}

export const hoursText = (minutes: number) => `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, '0')}`
