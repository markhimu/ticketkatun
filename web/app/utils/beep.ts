/** Feedback sounds via WebAudio (no audio files to download). */
let ctx: AudioContext | null = null
export function beep(kind: 'ok' | 'warn' | 'error') {
  try {
    ctx ??= new (window.AudioContext || (window as any).webkitAudioContext)()
    const tones = kind === 'ok' ? [[880, 0.12]] : kind === 'warn' ? [[520, 0.18], [520, 0.18]] : [[220, 0.25], [180, 0.35]]
    let t = ctx.currentTime
    for (const [freq, dur] of tones) {
      const o = ctx.createOscillator()
      const g = ctx.createGain()
      o.type = kind === 'ok' ? 'sine' : 'square'
      o.frequency.value = freq!
      g.gain.setValueAtTime(0.25, t)
      g.gain.exponentialRampToValueAtTime(0.001, t + dur!)
      o.connect(g).connect(ctx.destination)
      o.start(t)
      o.stop(t + dur!)
      t += dur! + 0.05
    }
  } catch { /* audio not available */ }
}
