import { onBeforeUnmount, ref } from 'vue'
import { blogOrigin, hosts, shareUrl } from '../filetrans'

type Mode = 'pick'|'publish'|'collect'
const channel='miaocc.filetrans.v1'

export function useFilePicker(choose:(url:string)=>void) {
  const host=ref<string>(hosts[0])
  const waiting=ref(false)
  const hint=ref('')
  let end:(cancel?:boolean)=>void=()=>{}
  onBeforeUnmount(()=>end(true))

  function open(mode:Mode) {
    end(true)
    const origin=host.value
    if (!hosts.some(h=>h===origin)) return
    if (location.origin!==blogOrigin || !window.crypto?.getRandomValues) {
      window.open(origin+'/','_blank','noopener,noreferrer')
      hint.value='请在 FileTrans 复制分享地址，再粘贴到这里。'
      return
    }
    const nonce=Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('')
    const popup=window.open(origin+'/#miaocc='+mode+'.'+nonce,'_blank','popup,width=1120,height=880')
    if (!popup) {
      hint.value='选择窗口被拦截。请允许弹出窗口，或直接粘贴分享链接。'
      return
    }
    waiting.value=true
    hint.value='正在连接 FileTrans…'
    let connected=false
    const send=(action:string)=>popup.postMessage({channel,nonce,action},origin)
    const receive=(event:MessageEvent)=>{
      if (event.source!==popup || event.origin!==origin || event.data?.channel!==channel || event.data.nonce!==nonce) return
      const data=event.data
      if (data.action==='ready') {
        connected=true
        send('accept')
        hint.value='打开链接详情，点「带回喵.cc」。只会传回你确认的分享地址。'
      } else if (data.action==='cancel') {
        end()
      } else if (connected && data.action==='selected' && typeof data.url==='string') {
        const url=shareUrl(data.url)
        if (!url || new URL(url).origin!==origin) return
        send('received')
        end()
        choose(url)
      }
    }
    window.addEventListener('message',receive)
    const closing=window.setInterval(()=>{
      if (popup.closed) end()
    },700)
    const timeout=window.setTimeout(()=>{
      if (connected) return
      end(true)
      hint.value='未连接到选择窗口，可从 FileTrans 复制分享链接后粘贴。'
    },20000)
    end=(cancel=false)=>{
      window.removeEventListener('message',receive)
      clearInterval(closing)
      clearTimeout(timeout)
      waiting.value=false
      hint.value=''
      if (cancel && !popup.closed) send('cancel')
      end=()=>{}
    }
  }
  return {open,host,waiting,hint,cancel:()=>end(true)}
}

// FileTrans can also copy a second line containing the access code. Never import it.
export function sharedText(value:string) {
  const match=/^(?:链接[：:]\s*)?(\S+)(?:\s+访问码[：:][\s\S]*)?$/.exec(value.trim())
  return match ? shareUrl(match[1]) : ''
}
export function markdown(url:string, label:string) {
  const text=label.trim().replace(/\s+/g,' ').replace(/([\\[\]*_`<>~&])/g,'\\$1')
  return '['+(text||'文件分享')+']('+url+')'
}
export function pasteShare(event:ClipboardEvent) {
  const value=event.clipboardData?.getData('text/plain')||''
  if (!value.includes('访问码')) return false
  const url=sharedText(value)
  if (!url || !(event.target instanceof HTMLTextAreaElement)) return false
  event.preventDefault()
  const el=event.target
  if (el.readOnly || el.disabled || (el.maxLength>0 && el.value.length-el.selectionEnd+el.selectionStart+url.length>el.maxLength)) return true
  el.setRangeText(url,el.selectionStart,el.selectionEnd,'end')
  el.dispatchEvent(new Event('input',{bubbles:true}))
  return true
}
