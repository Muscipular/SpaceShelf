import { prepare } from './simulator-engine'
import type { Simulation } from './simulator-state'

let run: ReturnType<typeof prepare>
self.onmessage = ({ data }: MessageEvent<{ module: WebAssembly.Module; input: Simulation } | number>) => {
  if (typeof data !== 'number') {
    run = prepare(new WebAssembly.Instance(data.module), data.input)
    self.postMessage(null)
  } else {
    self.postMessage(run(data))
  }
}
