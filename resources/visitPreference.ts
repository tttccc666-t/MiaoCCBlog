// Reader and management center share a single local opt-out flag. It carries no identity.
const key='miaocc-skip-views'
function systemOptOut() {
  return navigator.doNotTrack==='1' || (navigator as Navigator & {globalPrivacyControl?:boolean}).globalPrivacyControl===true
}
export function skipView() {
  if (systemOptOut()) return true
  try {return localStorage.getItem(key)==='1'} catch {return true}
}
export function bindPreference(label:HTMLElement) {
  const input=label.querySelector('input')!
  const status=label.querySelector('small')!
  const refresh=()=>{
    let local=false
    let message=''
    try {local=localStorage.getItem(key)==='1'}
    catch {message='本地存储不可用，已跳过本浏览器的访问。'}
    if (systemOptOut()) message='浏览器已开启 DNT 或 GPC，访问不会计入统计。'
    input.disabled=!!message
    input.checked=local||!!message
    status.textContent=message || (local?'已暂停统计，设置保存在本浏览器。':'只对当前浏览器生效。')
  }
  const change=()=>{
    try {
      if (input.checked) localStorage.setItem(key,'1')
      else localStorage.removeItem(key)
      refresh()
    } catch {
      input.checked=skipView()
      status.textContent='无法保存，请检查浏览器存储权限。'
    }
  }
  label.hidden=false
  refresh()
  input.addEventListener('change',change)
  window.addEventListener('storage',refresh)
  window.addEventListener('pageshow',refresh)
  return ()=>{
    input.removeEventListener('change',change)
    window.removeEventListener('storage',refresh)
    window.removeEventListener('pageshow',refresh)
  }
}
