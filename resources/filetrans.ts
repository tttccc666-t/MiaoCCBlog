export const blogOrigin = 'https://xn--i2r.cc'
export const hosts = ['https://filetrans.dev', 'https://filetrans.fsgmc.dev'] as const
const share = /^https:\/\/filetrans\.(?:dev|fsgmc\.dev)\/s\/[A-Za-z0-9_-]{32}\/?$/

export function shareUrl(value:string) {
  return share.test(value) ? value.replace(/\/$/, '') : ''
}

export interface FileLink {
  id:number; revision:number; url:string; title:string; note:string; listed:number; pinned:number
}
export interface FilePage {items:FileLink[]; total:number; page:number; pages:number; available:boolean}

interface Summary {
  title:string
  description:string
  expires_at:number|null
}
interface Published extends Summary {
  kind:'publish'
  state:'ready'|'empty'|'limited'
  count:number
  bytes:number
  files:{name:string;size:number}[]
}
interface Collection extends Summary {
  kind:'collect'
  state:'ready'|'full'
  extensions:string[]
  max_size:number
  require_name:boolean
}
export type Preview = Published | Collection | {
  state:'missing'|'paused'|'expired'|'locked'|'offline'|'manual'|'loading'
  kind?:never
}

function integer(n:unknown):n is number {
  return typeof n==='number' && Number.isSafeInteger(n) && n>=0
}
function summary(data:unknown):Preview {
  if (!data || typeof data!=='object' || !('state' in data)) return {state:'offline'}
  const {state}=data
  if (state==='locked' || state==='paused' || state==='expired' || state==='missing') return {state}
  const info=data as Published|Collection
  if (typeof info.title==='string' && typeof info.description==='string'
      && (info.expires_at===null || integer(info.expires_at) && info.expires_at<=253402300799)) {
    if (info.expires_at && info.expires_at<=Date.now()/1000) return {state:'expired'}
    if (info.kind==='publish' && (state==='ready' || state==='empty' || state==='limited') &&
        integer(info.count) && integer(info.bytes) && Array.isArray(info.files) && info.files.length<=3 &&
        info.files.every(f=>f && typeof f.name==='string' && integer(f.size))) return info
    if (info.kind==='collect' && (state==='ready' || state==='full') &&
        integer(info.max_size) && typeof info.require_name==='boolean' && Array.isArray(info.extensions) &&
        info.extensions.length<=40 && info.extensions.every(ext=>typeof ext==='string' && /^[a-z0-9]{1,16}$/.test(ext))) return info
  }
  return {state:'offline'}
}

async function read(url:string):Promise<Preview> {
  if (location.origin!==blogOrigin) return {state:'manual'}
  if (!shareUrl(url)) return {state:'missing'}
  const controller=new AbortController()
  const timer=setTimeout(()=>controller.abort(),6000)
  try {
    // No cookies, access codes or referrer. Never open a share or follow a redirect here.
    const response=await fetch(new URL(url).origin+'/api/share/preview',{
      method:'GET', credentials:'omit', referrerPolicy:'no-referrer', redirect:'error',
      cache:'no-store', signal:controller.signal, headers:{'X-FileTrans-Link':url.slice(-32)},
    })
    if (response.ok && response.headers.get('content-type')?.startsWith('application/json'))
      return summary(await response.json())
  } catch { /* The ordinary share link remains usable. */ }
  finally {clearTimeout(timer)}
  return {state:'offline'}
}

// Coalesce identical cards while a request is in flight, never persist a file list.
const pending = new Map<string,Promise<Preview>>()
export function inspectFile(value:string) {
  const url=shareUrl(value)
  const request=pending.get(url) || read(url).finally(()=>pending.delete(url))
  pending.set(url,request)
  return request
}

export function fileSize(size:number) {
  const unit=Math.min(4,Math.max(0,Math.floor(Math.log2(size)/10)))
  return Number((size/1024**unit).toFixed(unit ? 1 : 0))+' '+['B','KB','MB','GB','TB'][unit]
}
