import { RequestError } from '../http'

export async function readStream<T>(response:Response, onDelta:(chunk:string)=>void):Promise<T> {
  const reader=response.body?.getReader()
  const decoder=new TextDecoder()
  const interrupted=new RequestError('回复中断，未改动原文。请稍后重试。',502)
  if (!reader) throw interrupted
  let buffer=''
  try {
    while (true) {
      const {value,done}=await reader.read()
      if (done) throw interrupted
      buffer+=decoder.decode(value,{stream:true})
      const lines=buffer.split('\n')
      buffer=lines.pop() || ''
      for (const line of lines) {
        if (!line.trim()) continue
        const event=JSON.parse(line)
        if (event.error) throw new RequestError(event.error,502)
        if (event.result) return event.result as T
        if (typeof event.delta==='string') onDelta(event.delta)
      }
    }
  } catch(e) {
    if (e instanceof RequestError) throw e
    throw interrupted
  } finally { await reader.cancel().catch(()=>{}) }
}
