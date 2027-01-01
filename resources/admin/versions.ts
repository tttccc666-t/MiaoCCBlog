import { onBeforeUnmount, ref, watch, type ComputedRef } from 'vue'
import { api } from './state'
import { errorMessage } from '../http'

const sessionId = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), v=>v.toString(16).padStart(2,'0')).join('')

// Each editor has its own token. A manual save waits for the last write and
// discards only its own copy in the same transaction as the published revision.
export function useAutosave(read:()=>object, fingerprint:()=>string, modified:ComputedRef<boolean>, saving:()=>boolean, prefix:''|'entry-'='') {
  const hint = ref('')
  const failed = ref(false)
  let token = sessionId()
  let debounce: ReturnType<typeof setTimeout>
  let hardLimit: ReturnType<typeof setTimeout> | undefined
  let pending: Promise<unknown> = Promise.resolve()
  let last = ''
  let writing = false
  let closed = false

  function cancel() {
    clearTimeout(debounce)
    clearTimeout(hardLimit)
    hardLimit = undefined
  }
  function schedule() {
    clearTimeout(debounce)
    if (closed || saving()) return
    if (!modified.value && !last && !writing) { cancel(); hint.value=''; return }
    if (last && modified.value && last===fingerprint() && !writing) { cancel(); hint.value='已暂存'; return }
    hint.value = '等待暂存…'
    failed.value = false
    debounce = setTimeout(sync,1800)
    hardLimit ??= setTimeout(sync,15000)
  }
  async function sync() {
    cancel()
    if (saving() || closed || writing) return
    const key = modified.value ? fingerprint() : ''
    if (last===key) return
    writing = true
    const active = token
    hint.value = '正在暂存…'
    try {
      if (key) {
        pending = api(prefix+'autosave',{...read(),token:active})
        await pending
        if (token===active) hint.value = '已暂存 · ' + new Date().toLocaleTimeString('zh-CN',{hour12:false})
      } else {
        pending = api(prefix+'discard',{token:active})
        await pending
        if (token===active) hint.value = ''
      }
      if (token===active) { last = key; failed.value = false }
    } catch(e) {
      if (token===active) {
        failed.value = true
        hint.value = '暂存失败 · '+errorMessage(e)
      }
    } finally {
      writing = false
      if (!closed && (modified.value ? fingerprint() : '') !== key && !saving()) schedule()
    }
  }
  async function beforeSave() {
    cancel()
    await pending.catch(()=>{})
    return token
  }
  function reset() {
    cancel()
    token = sessionId()
    last = ''
    failed.value = false
    hint.value = ''
  }
  function hidden() {
    if (document.visibilityState==='hidden' && modified.value) void sync()
  }
  watch(fingerprint,schedule,{flush:'post'})
  document.addEventListener('visibilitychange',hidden)
  onBeforeUnmount(()=>{
    cancel()
    closed=true
    document.removeEventListener('visibilitychange',hidden)
  })
  return {hint,failed,beforeSave,reset,schedule,sync,token:()=>token}
}
