/** Bangladesh mobile numbers (mirrors App\Support\Phone on the API). */
export const BD_LOCAL = /^01[3-9]\d{8}$/

export function localPhone(input: string | null | undefined): string | null {
  if (!input) return null
  let d = input.replace(/\D+/g, '')
  if (d.startsWith('880')) d = d.slice(2)
  else if (d.startsWith('88') && d.length === 13) d = d.slice(2)
  return BD_LOCAL.test(d) ? d : null
}

export function isValidBdPhone(input: string | null | undefined): boolean {
  return localPhone(input) !== null
}

/** First 3 + last 3 digits: 017*****678 (the 5 hidden digits are checked on the server at the gate). */
export function maskPhone(input: string | null | undefined): string | null {
  const l = localPhone(input)
  return l ? l.slice(0, 3) + '*****' + l.slice(-3) : null
}
