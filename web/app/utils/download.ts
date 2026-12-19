/** Download an API file through the BFF with the right headers (org context), then save it. */
export async function downloadApi(path: string, filename: string): Promise<void> {
  const headers: Record<string, string> = { Accept: '*/*' }
  const org = useState<string | null>('tk-org').value
  if (org && path.startsWith('/organizer')) headers['X-Organization-Id'] = org
  const r = await fetch('/api/v1' + path, { headers, credentials: 'same-origin' })
  if (!r.ok) {
    const body: any = await r.json().catch(() => ({}))
    throw new ApiError(r.status, body?.error?.code || 'HTTP_' + r.status, body?.error?.message || 'Download failed.')
  }
  const blob = await r.blob()
  const a = document.createElement('a')
  a.href = URL.createObjectURL(blob)
  a.download = filename
  a.click()
  setTimeout(() => URL.revokeObjectURL(a.href), 1000)
}
