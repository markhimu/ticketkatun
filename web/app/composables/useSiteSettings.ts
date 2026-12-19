export interface SiteSettings {
  brand_name: string
  logo: string | null
  contact_phone: string | null
  contact_whatsapp: string | null
  contact_email: string | null
  contact_address: string | null
  contact_hours: string | null
  facebook_url: string | null
  linkedin_url: string | null
  x_url: string | null
  instagram_url: string | null
  youtube_url: string | null
  trade_license: string | null
  refund_guarantee_bn: string
  refund_guarantee_en: string
  gateways: Array<'bkash' | 'sslcommerz'>
  auth: { google_client_id: string | null; email_otp: boolean; sms_otp: boolean }
}

/** Brand, contact details and sign-in options edited in Admin → Settings. Loaded once per visit. */
export async function useSiteSettings() {
  const { data } = await useAsyncData<{ data: SiteSettings }>('site-settings', () => api('/public/settings'), {
    getCachedData: (key, nuxt) => nuxt.payload.data[key] || nuxt.static.data[key],
  })
  return computed<SiteSettings>(() => data.value?.data || {
    brand_name: 'TicketKatun', logo: null, contact_phone: null, contact_whatsapp: null, contact_email: null, contact_address: null,
    contact_hours: null, facebook_url: null, instagram_url: null, linkedin_url: null, x_url: null, youtube_url: null, trade_license: null,
    refund_guarantee_bn: '', refund_guarantee_en: '', gateways: ['bkash', 'sslcommerz'], auth: { google_client_id: null, email_otp: true, sms_otp: true },
  })
}

/** wa.me link from any phone format. */
export function whatsappLink(phone: string | null | undefined): string | null {
  const digits = String(phone || '').replace(/\D/g, '')
  return digits ? 'https://wa.me/' + (digits.startsWith('0') ? '88' + digits : digits) : null
}
