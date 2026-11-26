/** A GET /api/v1/me válasza (a Java MeResponse tükre, snake_case mezőkkel). */
export interface Me {
  id: number
  name: string
  email: string
  email_verified_at: string | null
  created_at: string | null
  roles: { admin: boolean; staff: boolean; business_owner: boolean }
  /** Hová kerüljön a kliens belépés után. */
  home: 'staff' | 'business' | 'admin' | 'setup'
  business: MeBusiness | null
  staff: { id: number; name: string; business: { id: number; name: string } } | null
  features: { stripe: boolean }
}

export interface MeBusiness {
  id: number
  name: string
  slug: string
  city: string | null
  is_solo: boolean
  plan: 'trial' | 'basic' | 'professional' | 'expired' | string
  plan_features: Record<string, number | boolean>
}

export interface AuthResponse {
  user: Me
  token: string | null
}
