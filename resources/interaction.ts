import { play, toggleSound } from './feedback'
import { siteMotion } from './motion'

// A timestamp enables an affordance on familiar browsers. The private URL is never stored here.
export function hasEntry() {
  try {
    if (/^\/me\/?$/.test(location.pathname)) localStorage.removeItem('miaocc-entry-until')
    return Number(localStorage.getItem('miaocc-entry-until')||0)*1000>Date.now()
  } catch {return false}
}

export function siteInteraction() {
  siteMotion()
  const identity=document.querySelector<HTMLAnchorElement>('a.identity')
  function enter() { location.assign('/me') }
  let hold:ReturnType<typeof setTimeout>|undefined
  let armed=false
  function cancelHold() {
    clearTimeout(hold)
    hold=undefined
    armed=false
    identity?.classList.remove('holding','armed')
  }
  if (identity) {
    let x=0, y=0, opened=false
    const refresh=()=>identity.classList.toggle('has-entry',hasEntry())
    refresh()
    window.addEventListener('pageshow',()=>{opened=false;refresh()})
    window.addEventListener('storage',refresh)
    identity.addEventListener('pointerdown',e=>{
      if (!e.isPrimary || e.button!==0 || !hasEntry()) return
      x=e.clientX
      y=e.clientY
      identity.classList.add('holding')
      hold=setTimeout(()=>{
        armed=true
        identity.classList.add('armed')
        void play('tap')
      },750)
    })
    identity.addEventListener('pointermove',e=>{
      if (hold && Math.hypot(e.clientX-x,e.clientY-y)>10) cancelHold()
    })
    // Navigate on release so a finger lifted over the new page cannot tap its menu.
    identity.addEventListener('pointerup',e=>{
      if (!e.isPrimary) return
      if (armed) {
        e.preventDefault()
        opened=true
        enter()
      }
      cancelHold()
    })
    for (const type of ['pointercancel','pointerleave','lostpointercapture']) identity.addEventListener(type,cancelHold)
    window.addEventListener('blur',cancelHold)
    identity.addEventListener('dragstart',e=>{if (hold) e.preventDefault()})
    identity.addEventListener('contextmenu',e=>{if (hold||opened) e.preventDefault()})
    identity.addEventListener('click',e=>{if (opened) e.preventDefault()})
  }
  window.addEventListener('keydown',event=>{
    if (event.repeat || event.isComposing || document.querySelector('dialog[open]:not(#sound-settings)') ||
      (event.target as Element)?.closest?.('input,textarea,select,[contenteditable]')) return
    if (event.shiftKey && !event.altKey && !event.metaKey && !event.ctrlKey && event.code==='KeyM') {
      event.preventDefault()
      toggleSound()
      return
    }
    if (event.altKey && !event.metaKey && !event.ctrlKey && event.code==='KeyM' && hasEntry() && !document.querySelector('dialog[open]')) {
      event.preventDefault()
      enter()
    }
  })
}
