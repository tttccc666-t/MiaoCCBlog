import { watch } from 'vue'
import { play, preferences, prefersReduced } from './feedback'

const motionAllowed = () => !preferences.quiet && !prefersReduced.value

/** Only the abstract controls respond. The artwork stays a static illustration. */
export function pulse(origin:Element, large=false) {
  if (!motionAllowed() || !Element.prototype.animate) return
  const box=origin.getBoundingClientRect()
  const ring=document.createElement('span')
  ring.className='touch-echo'
  ring.setAttribute('aria-hidden','true')
  const x=box.left+box.width/2, y=box.top+box.height/2
  Object.assign(ring.style,{left:x+'px',top:y+'px'})
  document.body.append(ring)
  const size=large ? Math.min(innerWidth,720)/26 : 2.8
  const anim=ring.animate([
    {transform:'scale(.45)',opacity:.75},
    {transform:'scale('+size+')',opacity:0},
  ],{duration:large?640:400,easing:'cubic-bezier(.22,.6,.4,1)'})
  anim.finished.then(()=>ring.remove(),()=>ring.remove())
}

// A timestamp enables an affordance on familiar browsers. The private URL is never stored here.
export function hasEntry() {
  try {
    if (/^\/me\/?$/.test(location.pathname)) localStorage.removeItem('miaocc-entry-until')
    return Number(localStorage.getItem('miaocc-entry-until')||0)*1000>Date.now()
  } catch {return false}
}

export function siteInteraction() {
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
    if (event.repeat || event.isComposing || document.querySelector('dialog[open]') ||
      (event.target as Element)?.closest?.('input,textarea,select,[contenteditable]')) return
    if (event.altKey && !event.metaKey && !event.ctrlKey && event.code==='KeyM' && hasEntry()) {
      event.preventDefault()
      enter()
    }
  })
  document.querySelectorAll<HTMLDetailsElement>('.extra-pages,.more-links').forEach(el=>{
    el.querySelector('summary')?.addEventListener('click',()=>{void play(el.open?'snap':'tap')})
  })
  document.querySelectorAll('.profile-link[target]').forEach(link=>{
    link.addEventListener('click',()=>{void play('drop')})
  })
  // CSS cannot cancel animations already started via the Web Animations API.
  watch(motionAllowed,allowed=>{
    if (allowed) return
    document.querySelectorAll('.touch-echo,.circuit-light').forEach(el=>{
      el.getAnimations?.().forEach(animation=>animation.cancel())
    })
  })
  const sky=document.querySelector<HTMLElement>('.hero')
  if (!sky) return
  const line = sky.querySelector<SVGPathElement>('.circuit-light')
  let running:Animation|undefined
  function trace() {
    if (!line?.animate || !motionAllowed()) return
    running?.cancel()
    running=line.animate([
      {strokeDashoffset:20,opacity:0},
      {strokeDashoffset:0,opacity:1,offset:.14},
      {strokeDashoffset:-88,opacity:1,offset:.8},
      {strokeDashoffset:-110,opacity:0},
    ],{duration:900,easing:'ease-in-out'})
  }
  trace()
  document.querySelector('.sound-deck')?.addEventListener('click',trace)
  const highlights=sky.querySelectorAll<HTMLElement>('.hud i')
  let frame=0
  sky.addEventListener('pointermove',event=>{
    if (frame || event.pointerType!=='mouse' || !motionAllowed()) return
    frame=requestAnimationFrame(()=>{
      frame=0
      const r=sky.getBoundingClientRect()
      const dx=(event.clientX-r.left)/r.width-.5, dy=(event.clientY-r.top)/r.height-.5
      highlights.forEach((node,i)=>{
        const factor=[14,-16,20,-10][i]
        node.style.transform='translate('+dx*factor+'px,'+dy*factor+'px)'
      })
    })
  },{passive:true})
  function resetHighlights() {
    cancelAnimationFrame(frame)
    frame=0
    highlights.forEach(node=>node.style.transform='')
  }
  sky.addEventListener('pointerleave',resetHighlights)
  watch(motionAllowed,allowed=>{ if (!allowed) resetHighlights() })
}
