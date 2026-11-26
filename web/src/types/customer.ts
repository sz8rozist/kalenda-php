import type { AppointmentStatus, PageInfo } from './booking'

export interface CustomerListItem {
  id: number
  name: string
  email: string | null
  phone: string | null
  total_count: number
  completed_count: number
  no_show_count: number
  cancelled_count: number
  upcoming_count: number
  total_spent_huf: number
  last_visit_at: string | null
}

export interface CustomerListing {
  customers: { content: CustomerListItem[]; page: PageInfo }
  no_show_threshold: number | null
}

export interface CustomerProfile {
  internal_note: string | null
  deposit_exempt: boolean
  marketing_consent: boolean
  marketing_consent_at: string | null
  billing_post_code: string | null
  billing_city: string | null
  billing_address: string | null
  billing_tax_number: string | null
  billing_email: string | null
}

export interface CustomerLoyalty {
  balance: number
  reward_points: number
  reward_value_huf: number
  transactions: { id: number; points: number; reason: string; note: string | null; created_at: string | null }[]
}

export interface CustomerDetail {
  customer: { id: number; name: string; email: string | null; phone: string | null; created_at: string | null }
  stats: { total: number; completed: number; no_show: number; cancelled: number; total_spent_huf: number }
  profile: CustomerProfile
  has_campaigns: boolean
  no_show_protection: { enabled: boolean; threshold: number | null; flagged: boolean }
  loyalty: CustomerLoyalty | null
}

export interface CustomerAppointment {
  id: number
  starts_at: string
  status: AppointmentStatus
  service_name: string
  staff_name: string
  price_huf: number | null
  notes: string | null
}

export const LOYALTY_REASON: Record<string, string> = { earn: 'Pontszerzés', redeem: 'Beváltás', adjust: 'Kézi módosítás' }

export interface LoyaltySettings {
  loyalty_enabled: boolean
  loyalty_points_per_1000_huf: number
  loyalty_reward_points: number
  loyalty_reward_value_huf: number
}

export interface LoyaltyOverview {
  settings: LoyaltySettings
  leaderboard: { customer_id: number; name: string; email: string | null; balance: number; earned: number }[]
  recent: { id: number; customer_id: number; points: number; reason: string; note: string | null; created_at: string | null; customer: { id: number; name: string } | null }[]
  stats: { outstanding_points: number; members: number; redeemed_this_month: number }
}

export type SegmentType = 'all' | 'inactive' | 'service' | 'new' | 'loyalty_reward'

export interface CampaignSegment {
  type: SegmentType
  days?: number
  service_id?: number
}

export interface Campaign {
  id: number
  name: string
  subject: string
  body: string
  segment: CampaignSegment
  status: 'draft' | 'sending' | 'sent' | string
  recipients_count: number
  sent_at: string | null
  created_at: string | null
}

export interface CampaignListing {
  campaigns: { content: Campaign[]; page: import('./booking').PageInfo }
  consent_count: number
  daily_limit: number
  segments: SegmentType[]
}

export const SEGMENT_LABEL: Record<SegmentType, string> = {
  all: 'Minden hozzájárult ügyfél',
  inactive: 'Régen nem járt vendégek',
  service: 'Egy szolgáltatást igénybe vevők',
  new: 'Új vendégek',
  loyalty_reward: 'Hűségjutalomra elég pontot gyűjtők',
}
