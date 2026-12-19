export const MAX_UPLOAD_BYTES = 5 * 1024 * 1024
const TYPES = ['image/jpeg', 'image/png', 'image/webp']

export class ImageError extends Error {
  constructor(public code: 'too_big' | 'bad_type' | 'unreadable') { super(code) }
}

/**
 * Compress an image in the browser: scale to fit maxSize×maxSize and encode as WebP.
 * Rejects files over 5 MB or that are not JPEG/PNG/WebP. The server re-validates and re-encodes.
 */
export async function compressToWebp(file: File, maxSize = 1600, quality = 0.82): Promise<{ blob: Blob; width: number; height: number }> {
  if (!TYPES.includes(file.type)) throw new ImageError('bad_type')
  if (file.size > MAX_UPLOAD_BYTES) throw new ImageError('too_big')
  let bitmap: ImageBitmap
  try { bitmap = await createImageBitmap(file) } catch { throw new ImageError('unreadable') }
  const scale = Math.min(1, maxSize / Math.max(bitmap.width, bitmap.height))
  const width = Math.max(1, Math.round(bitmap.width * scale))
  const height = Math.max(1, Math.round(bitmap.height * scale))
  const canvas = document.createElement('canvas')
  canvas.width = width
  canvas.height = height
  const ctx = canvas.getContext('2d')!
  ctx.imageSmoothingQuality = 'high'
  ctx.drawImage(bitmap, 0, 0, width, height)
  bitmap.close()
  const blob = await new Promise<Blob | null>((res) => canvas.toBlob(res, 'image/webp', quality))
  if (!blob) throw new ImageError('unreadable')
  return { blob, width, height }
}
