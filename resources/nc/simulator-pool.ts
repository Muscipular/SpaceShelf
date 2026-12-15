import url from './battle.wasm?url'
import { mergeResults, type Result, type Simulation } from './simulator-state'

let compiled: WebAssembly.Module | undefined

export async function simulateLocally(input: Simulation, runs: number, count: number, signal: AbortSignal, progress: (done: number) => void) {
  if (!compiled) {
    const response = await fetch(url, { signal })
    if (!response.ok) throw new Error('WASM')
    compiled = await WebAssembly.compile(await response.arrayBuffer())
  }
  signal.throwIfAborted()
  const mobile = matchMedia('(pointer: coarse), (max-width: 700px)').matches
  const maxWorkers = Math.min(mobile ? 2 : 4, Math.floor(300000 / count))
  const concurrency = Math.max(1, Math.min(maxWorkers, (navigator.hardwareConcurrency || 2) - 1))
  const batchSize = Math.max(1, Math.min(10, Math.floor(30000 / count), Math.floor(runs / (concurrency * 2))))
  const workers: Worker[] = []
  let remaining = runs
  let totals: Result | undefined
  let cancel: () => void = () => {}
  try {
    return await new Promise<Result>((resolve, reject) => {
      cancel = () => reject(signal.reason)
      signal.addEventListener('abort', cancel, { once: true })
      for (let i = 0; i < concurrency; i++) {
        const worker = new Worker(new URL('./simulator.worker.ts', import.meta.url), { type: 'module' })
        workers.push(worker)
        worker.onerror = worker.onmessageerror = () => reject(new Error('Worker'))
        worker.onmessage = ({ data }: MessageEvent<Result | null>) => {
          if (signal.aborted) return
          if (data) {
            if (totals) mergeResults(totals, data)
            else totals = data
            progress(totals.runs)
            if (totals.runs === runs) resolve(totals)
          }
          if (remaining > 0) {
            const size = Math.min(batchSize, remaining)
            remaining -= size
            worker.postMessage(size)
          }
        }
        worker.postMessage({ module: compiled, input })
      }
    })
  } finally {
    signal.removeEventListener('abort', cancel)
    workers.forEach(worker => worker.terminate())
  }
}
