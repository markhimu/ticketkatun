export async function llmsText(full: boolean): Promise<string> {
  const site = useRuntimeConfig().public.siteUrl
  const d = await backend<any>('/public/llms')
  const out: string[] = [
    '# TicketKatun',
    '',
    '> TicketKatun.com is an online ticketing platform for events in Bangladesh (concerts, sports, marathons, conferences, festivals and more). Every ticket carries a cryptographically signed QR code and a serial number; a ticket can be used for entry only once.',
    '',
    '## How to buy',
    `- Open an event on ${site}/events, choose ticket type and quantity, enter name and mobile number, pay with bKash, Nagad, Rocket or card.`,
    '- Tickets arrive by SMS and e-mail. Find them later at ' + site + '/my-tickets with the order code and the last 4 digits of the phone.',
    '- No account is needed.',
    '',
    '## Verifying a ticket',
    '- Scan the QR with a phone camera; it opens a TicketKatun page that shows Active, Already used, Not activated or Void, the serial number, who sold it and the buyer phone masked as 017****5678.',
    '- Printed tickets stay "Not activated" until the seller activates them at the moment of sale. Do not buy a ticket that shows "Not activated".',
    `- Guide: ${site}/verify-ticket-guide`,
    '',
    '## Refund policy',
    `- ${d.settings.refund_guarantee_en}. Details: ${site}/refund-policy`,
    '',
    '## Sections',
    `- [All events](${site}/events)`,
    `- [How to buy](${site}/how-to-buy)`,
    `- [Sell tickets (organizers)](${site}/sell-tickets)`,
    `- [FAQ](${site}/faq)`,
    `- Support: ${d.settings.support_phone}, ${d.settings.support_email}`,
    '',
    '## Categories',
    ...d.categories.map((c: any) => `- [${c.name_en} tickets](${site}/category/${c.slug})`),
    '',
    '## Cities',
    ...d.cities.map((c: any) => `- [Events in ${c.name_en}](${site}/city/${c.slug})`),
  ]
  if (full) {
    out.push('', '## Upcoming events')
    for (const e of d.upcoming) {
      const price = e.from_price != null ? `from ৳${Math.round(e.from_price / 100).toLocaleString('en-US')}` : ''
      out.push(`- [${e.title_en}](${site}/events/${e.slug}) — ${new Date(e.starts_at).toLocaleString('en-GB', { timeZone: 'Asia/Dhaka', dateStyle: 'medium', timeStyle: 'short' })}, ${[e.venue, e.city].filter(Boolean).join(', ')} ${price}`)
    }
  }
  return out.join('\n') + '\n'
}
