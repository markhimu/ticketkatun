import type { MoneyValue } from '~/utils/money'

export interface NamedRef { slug: string; name_bn: string; name_en: string }

export interface EventCardData {
  id: string
  slug: string
  title_bn: string
  title_en: string
  starts_at: string
  sales_start_at: string | null
  sales_end_at: string | null
  sales_phase: 'upcoming' | 'open' | 'closed'
  status: string
  cover_image: string | null
  category: NamedRef | null
  city: NamedRef | null
  venue: { slug: string; name: string } | null
  min_price: MoneyValue | null
  is_featured: boolean
}

export interface TicketTypePublic {
  id: number
  name_bn: string
  name_en: string
  description: string | null
  price: MoneyValue
  min_per_order: number
  max_per_order: number
  availability: 'available' | 'few_left' | 'sold_out' | 'pre_order' | 'ended' | 'unavailable'
  sales_start_at: string | null
  sales_end_at: string | null
  color: string | null
}

export interface EventDetail extends EventCardData {
  summary_bn: string | null
  summary_en: string | null
  description_bn: string | null
  description_en: string | null
  lineup: string[]
  ends_at: string | null
  doors_open_at: string | null
  age_limit: number | null
  terms_bn: string | null
  terms_en: string | null
  faq: Array<{ q_bn?: string; q_en?: string; a_bn?: string; a_en?: string }>
  seo_title: string | null
  seo_description: string | null
  og_image: string | null
  cancelled_reason: string | null
  has_ended: boolean
  on_sale: boolean
  queue_enabled: boolean
  price_range: { min: MoneyValue; max: MoneyValue } | null
  ticket_types: TicketTypePublic[]
  refund_policy: string | null
  venue: { slug: string; name: string; address: string | null; city_bn: string | null; city_en: string | null; lat: number | null; lng: number | null; map_url: string | null } | null
  organizer: { slug: string; name: string; logo: string | null; phone: string | null }
  updated_at: string
}

export interface VerifyData {
  status: 'active' | 'used' | 'inactive' | 'void'
  serial_label: string
  ticket_type: { name_bn: string; name_en: string }
  used_at: string | null
  used_gate: string | null
  sold_via: { type: 'online' | 'seller' | 'organizer'; name?: string | null; phone?: string | null } | null
  buyer_phone_masked: string | null
  event: { slug: string; title_bn: string; title_en: string; starts_at: string; status: string; venue: { name: string; city_bn: string | null; city_en: string | null } | null; helpline: string | null; organizer: string }
}

export interface OrderSummary {
  code: string
  status: string
  event: { id: string; slug: string; title_bn: string; title_en: string; starts_at: string }
  buyer_name: string
  buyer_phone_masked: string
  items: Array<{ ticket_type_id: number; name_bn: string; name_en: string; quantity: number; unit_price: MoneyValue }>
  subtotal: MoneyValue
  discount: MoneyValue
  service_fee: MoneyValue
  total: MoneyValue
  gateway: string | null
  reserved_until: string | null
  paid_at: string | null
  access_token?: string
}
