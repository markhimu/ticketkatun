/** Tiny IndexedDB key/value store for the gate PWA (device secret + token). No library. */
const DB = 'ticketkatun-gate'
const STORE = 'kv'

function open(): Promise<IDBDatabase> {
  return new Promise((resolve, reject) => {
    const req = indexedDB.open(DB, 1)
    req.onupgradeneeded = () => req.result.createObjectStore(STORE)
    req.onsuccess = () => resolve(req.result)
    req.onerror = () => reject(req.error)
  })
}

export async function kvGet<T = unknown>(key: string): Promise<T | undefined> {
  const db = await open()
  return new Promise((resolve, reject) => {
    const r = db.transaction(STORE, 'readonly').objectStore(STORE).get(key)
    r.onsuccess = () => resolve(r.result as T | undefined)
    r.onerror = () => reject(r.error)
  })
}

export async function kvSet(key: string, value: unknown): Promise<void> {
  // Vue reactive proxies cannot be structured-cloned; store a plain copy.
  value = value === undefined ? value : JSON.parse(JSON.stringify(value))
  const db = await open()
  return new Promise((resolve, reject) => {
    const tx = db.transaction(STORE, 'readwrite')
    tx.objectStore(STORE).put(value, key)
    tx.oncomplete = () => resolve()
    tx.onerror = () => reject(tx.error)
  })
}

export async function kvDel(key: string): Promise<void> {
  const db = await open()
  return new Promise((resolve) => {
    const tx = db.transaction(STORE, 'readwrite')
    tx.objectStore(STORE).delete(key)
    tx.oncomplete = () => resolve()
  })
}

/** Random 256-bit device secret, created once per device and persisted. */
export async function deviceSecret(): Promise<string> {
  let s = await kvGet<string>('device_secret')
  if (!s) {
    const bytes = crypto.getRandomValues(new Uint8Array(32))
    s = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('')
    await kvSet('device_secret', s)
    try { await navigator.storage?.persist?.() } catch { /* best effort */ }
  }
  return s
}
