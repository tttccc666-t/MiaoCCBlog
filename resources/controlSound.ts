import { hoverDelay, muted, play, preferences, soundSequence } from './feedback'

const interactive='button,a[href],summary,[role="button"],[role="switch"],[role="tab"],input:is([type="submit"],[type="button"],[type="checkbox"],[type="radio"])'
const nextPage='.pages a,.adjacent a,.chapter-nav a,.preview>a,.moment-open,.spot-link[href^="/"]'
export function control(target:EventTarget|null) {
  const el=target instanceof Element ? target.closest<HTMLElement>(interactive) : null
  return el && !el.closest(':disabled,[inert],[aria-disabled="true"],[hidden]') ? el : null
}

function press(el:HTMLElement) {
  if (el.matches('summary')) void play(el.closest('details')?.open?'snap':'open')
  else if (el.matches(nextPage)) void play('leaf')
  else if (el.matches('[aria-haspopup="dialog"]')) void play('open')
  else if (el.matches('[aria-pressed],[role="switch"],[role="tab"],input,.filters a,.stream-tabs a')) void play('tick')
  else if (el.matches('.profile-link,a[target="_blank"]')) void play('drop')
  else void play('tap')
}

// Delegation covers late-mounted search results, reader tools and FileTrans.
// Only an actual pointer move can start a hover. Scrolling, opening a dialog or
// switching tabs can place a new control under a stationary mouse.
export function controlSound() {
  let candidate:HTMLElement|null=null
  let target:EventTarget|null=null
  let timer=0, tabbing=false
  function leave() {
    clearTimeout(timer)
    target=candidate=null
  }
  function enter(el:HTMLElement|null,keyboard=false) {
    if (el===candidate) return
    leave()
    if (!el || muted() || !preferences.hover) return
    candidate=el
    timer=window.setTimeout(()=>{
      const valid=()=>candidate===el && el.isConnected && control(el)===el &&
        el.matches(keyboard?':focus-visible':':hover')
      if (!valid()) return
      const rect=el.getBoundingClientRect()
      void play('hover',false,(2*rect.left+rect.width)/innerWidth-1,valid)
    },hoverDelay())
  }
  document.addEventListener('pointermove',event=>{
    if (event.pointerType!=='mouse' || event.buttons || target===event.target) return
    enter(control(event.target))
    target=event.target
  },{passive:true})
  document.addEventListener('pointerout',event=>{
    if (candidate && (!(event.relatedTarget instanceof Node) || !candidate.contains(event.relatedTarget))) leave()
  })
  document.addEventListener('keydown',event=>{
    leave()
    tabbing=event.key==='Tab'
  },true)
  document.addEventListener('keyup',()=>{tabbing=false},true)
  document.addEventListener('focusin',event=>{if (tabbing) enter(control(event.target),true)})
  let pressed:HTMLElement|null=null
  document.addEventListener('pointerdown',event=>{
    tabbing=false
    leave()
    pressed=null
    // A fast navigation may unload audio before the mouse is released.
    // Start on contact without ever delaying the link. Touch waits for
    // click so a finger starting a scroll doesn't count as a press.
    if (event.pointerType!=='mouse' || event.button!==0 || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey || muted()) return
    const el=control(event.target)
    if (el instanceof HTMLAnchorElement && !el.target && el.origin===location.origin &&
        el.matches(nextPage+',.main-nav a,.nav-shelf,.filters a,.stream-tabs a') && !el.closest('[data-cue="manual"]')) {
      pressed=el
      press(el)
    }
  },{passive:true,capture:true})
  document.addEventListener('pointercancel',leave)
  document.addEventListener('scroll',leave,{passive:true,capture:true})
  window.addEventListener('blur',leave)
  document.addEventListener('visibilitychange',leave)

  // A synchronous action's own cue wins. Async actions wait for their result
  // (copy, submit, like) rather than playing another tick at click time.
  let before=0
  document.addEventListener('click',()=>{before=soundSequence;leave()},true)
  document.addEventListener('click',event=>{
    const early=pressed
    pressed=null
    if (before!==soundSequence || event.defaultPrevented || muted()) return
    const el=control(event.target)
    if (!el || (el===early && event.detail) || el.closest('[data-cue="manual"],dialog:not([open])')) return
    press(el)
  })
}
