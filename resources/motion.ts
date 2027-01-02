import { watch } from 'vue'
import { motionAllowed, play, playing, type Playback } from './feedback'
import { control } from './controlSound'

const root=document.documentElement
const ease='cubic-bezier(.16,.83,.24,1)'
const running=new Set<Animation>()
let shift:ViewTransition|undefined
let pageTurn:ViewTransition|undefined

function skip(transition?:ViewTransition) {
  if (!transition) return
  // A superseded transition rejects ready, even though its update runs.
  void transition.ready.catch(()=>{})
  transition.skipTransition()
}

// Track only animations created here, leaving app and browser state untouched.
function animate(node:Element, frames:Keyframe[], options:KeyframeAnimationOptions) {
  if (!motionAllowed() || !node.animate) return
  const animation=node.animate(frames,options)
  running.add(animation)
  const done=()=>running.delete(animation)
  animation.finished.then(done,done)
  return animation
}

let nextImage:HTMLImageElement|undefined
export function warmTheme(night:boolean) {
  const art=document.querySelector<HTMLElement>('.hero-visual')
  const value=art?.style.getPropertyValue(night?'--night':'--day')
  const path=value?.match(/^url\(['"]?(\/[^'")]+)['"]?\)$/)?.[1]
  if (!path || nextImage?.getAttribute('src')===path) return
  nextImage=new Image()
  nextImage.src=path
}
export function changeTheme(button:HTMLElement,night:boolean) {
  void play(night?'dusk':'dawn')
  const theme=night?'night':'day'
  try { localStorage.setItem('miaocc-theme',theme) } catch { /* usable without storage */ }
  const change=()=>{root.dataset.theme=theme}
  skip(shift)
  skip(pageTurn)
  if (!motionAllowed() || !document.startViewTransition) {
    change()
    return
  }
  warmTheme(night)
  const {left,top,width,height}=button.getBoundingClientRect()
  const x=left+width/2, y=top+height/2
  const radius=Math.hypot(Math.max(x,innerWidth-x),Math.max(y,innerHeight-y))
  root.style.setProperty('--origin',x+'px '+y+'px')
  root.style.setProperty('--radius',Math.ceil(radius)+'px')
  root.dataset.shifting=theme
  const current=document.startViewTransition(async()=>{
    change()
    // Give a cold banner a moment to decode without making the transition
    // depend on a network response. Late images still render normally.
    if (nextImage?.decode && !nextImage.complete) {
      await Promise.race([nextImage.decode().catch(()=>{}),new Promise(resolve=>setTimeout(resolve,110))])
    }
  })
  shift=current
  void current.ready.catch(()=>{})
  const settle=()=>{
    if (current!==shift) return
    shift=undefined
    delete root.dataset.shifting
    root.style.removeProperty('--origin')
    root.style.removeProperty('--radius')
  }
  current.finished.then(settle,settle)
}

function navLight() {
  const nav=document.querySelector<HTMLElement>('.main-nav')
  if (!nav || !window.ResizeObserver) return
  const cursor=document.createElement('span')
  cursor.className='nav-light'
  cursor.setAttribute('aria-hidden','true')
  nav.append(cursor)
  const selected=nav.querySelector<HTMLElement>(':scope>a[aria-current]') ??
    nav.querySelector('.extra-pages .active')?.closest<HTMLElement>('.extra-pages')
  function point(at?:HTMLElement|null) {
    const item=at||selected
    cursor.hidden=!item
    if (!item) return
    cursor.style.width=item.offsetWidth+20+'px'
    cursor.style.translate=item.offsetLeft-10+'px'
  }
  function move(event:Event) {
    if (event.target instanceof Element) point(event.target.closest<HTMLElement>('.main-nav>a,.extra-pages'))
  }
  nav.addEventListener('pointerover',move)
  nav.addEventListener('focusin',move)
  nav.addEventListener('pointerleave',()=>point())
  nav.addEventListener('focusout',e=>{if (!nav.contains(e.relatedTarget as Node|null)) point()})
  new ResizeObserver(()=>point()).observe(nav)
  point()
  nav.classList.add('lit')
}

// Sample each decoded take once, so the small signature bars follow the
// actual attack and decay without polling an analyser on every frame.
const envelopes=new Map<number,number[]>()
function levels({buffer,offset,duration}:Playback) {
  const cached=envelopes.get(offset)
  if (cached) return cached
  const pcm=buffer.getChannelData(0), rate=buffer.sampleRate
  const count=Math.max(6,Math.round(duration*31))
  const index=(i:number)=>Math.round((offset+duration*i/count)*rate)
  const bins=Array.from({length:count},(_,i)=>{
    const a=index(i),b=index(i+1)
    let power=0
    for(let j=a;j<b;j++) power+=pcm[j]**2
    return Math.sqrt(power/(b-a))
  })
  const max=Math.max(.0001,...bins)
  const points=bins.map(x=>Math.sqrt(x/max))
  envelopes.set(offset,points)
  return points
}

function horizon(sky:HTMLElement) {
  const layers=sky.querySelectorAll<HTMLElement>('.sky-bloom,.sky-dust,.horizon,.hud>i')
  const strokes=sky.querySelectorAll('.trace-spark,.circuit-light')
  let frame=0, x=0, y=0, last=-Infinity
  const draw=()=>{
    frame=0
    const box=sky.getBoundingClientRect()
    const dx=(x-box.left)/box.width-.5, dy=(y-box.top)/box.height-.5
    layers.forEach((node,i)=>{
      const depth=[180,-28,18,23,-18,31,-13][i]
      node.style.translate=dx*depth+'px '+dy*depth*.68+'px'
    })
  }
  function rest() {
    cancelAnimationFrame(frame)
    frame=0
    layers.forEach(node=>node.style.removeProperty('translate'))
  }
  function trace() {
    const now=performance.now()
    if (!motionAllowed() || now-last<810 || sky.classList.contains('at-rest')) return
    last=now
    strokes.forEach((node,i)=>{
      animate(node,[
        {strokeDashoffset:4,opacity:0},
        {strokeDashoffset:-9,opacity:1,offset:.12},
        {strokeDashoffset:-76,opacity:1,offset:.8},
        {strokeDashoffset:-104,opacity:0},
      ],{duration:[1250,970,690][i],easing:'ease-in-out'})
    })
  }
  sky.addEventListener('pointermove',event=>{
    if (event.pointerType!=='mouse' || !motionAllowed()) return
    x=event.clientX
    y=event.clientY
    if (!frame) frame=requestAnimationFrame(draw)
  },{passive:true})
  sky.addEventListener('pointerleave',rest)
  sky.addEventListener('focusin',trace)
  sky.addEventListener('pointerover',event=>{if (control(event.target)) trace()})
  sky.addEventListener('click',trace)
  trace()
  const bars=sky.querySelectorAll('.track b')
  const pulses:Animation[]=[]
  watch(playing,sound=>{
    if (!sound || !motionAllowed() || sky.classList.contains('at-rest')) return
    const envelope=levels(sound)
    pulses.splice(0).forEach(animation=>animation.cancel())
    bars.forEach((node,i)=>{
      const intensity=([1.22,1,.76,.92,1.18][i]??1)*(sound.id==='hover' ? .74 : 1)
      const frames=envelope.map(v=>({scale:'1 '+(.54+intensity*v)}))
      const pulse=animate(node,[{scale:'1'},{scale:'1 .43'},...frames,{scale:'1'}],
        {duration:sound.duration*1000+94,delay:i*14})
      if (pulse) pulses.push(pulse)
    })
  })
  watch(motionAllowed,allowed=>{if (!allowed) rest()})
  if (window.IntersectionObserver) new IntersectionObserver(([entry])=>{
    sky.classList.toggle('at-rest',!entry.isIntersecting)
    if (!entry.isIntersecting) rest()
  }).observe(sky)
}

function glints() {
  const field=document.createElement('div')
  field.className='glints'
  field.setAttribute('aria-hidden','true')
  document.body.append(field)
  function dot(x:number,y:number,dx:number,dy:number,size:number,duration:number,colour:string) {
    if (field.childElementCount>=22) return
    const node=document.createElement('i')
    Object.assign(node.style,{left:x+'px',top:y+'px',width:size+'px',background:colour})
    field.append(node)
    const animation=animate(node,[
      {transform:'translate(-50%,-50%) scale(.35)',opacity:0},
      {transform:'translate(calc(-50% + '+dx*.52+'px),calc(-50% + '+dy*.55+'px)) rotate(25deg)',opacity:.96,offset:.26},
      {transform:'translate(calc(-50% + '+dx+'px),calc(-50% + '+dy+'px)) rotate(105deg) scale(.1)',opacity:0},
    ],{duration,easing:'ease-out'})
    const remove=()=>node.remove()
    if (animation) animation.finished.then(remove,remove)
    else remove()
  }
  const colours=['var(--aqua)','var(--pink)','var(--aqua)','var(--ink)']
  let last=0, x=0, y=0, index=0
  document.querySelector<HTMLElement>('.hero')?.addEventListener('pointermove',event=>{
    if (!motionAllowed() || event.pointerType!=='mouse' || event.buttons || event.clientX>innerWidth*.52) return
    const now=performance.now()
    if (now-last<54 || Math.hypot(event.clientX-x,event.clientY-y)<42) return
    last=now
    x=event.clientX
    y=event.clientY
    index=(index+1)%4
    dot(x,y,-11+index*6,-17-index*2,6+index*2,480,['white','var(--aqua)','white','var(--pink)'][index])
  },{passive:true})
  document.addEventListener('click',event=>{
    const el=control(event.target)
    if (!el || !motionAllowed() || el.closest('dialog,.theme-switch') || event.button!==0) return
    const box=el.getBoundingClientRect()
    const cx=event.detail ? event.clientX : box.left+box.width/2
    const cy=event.detail ? event.clientY : box.top+box.height/2
    colours.forEach((colour,i)=>{
      dot(cx,cy,[-24,17,32,-17][i],[-27,-37,15,20][i],[12,14,9,6][i],460+i*52,colour)
    })
  },true)
}

// Content always starts readable, including in no-JS, back/forward and print views.
function reveal() {
  if (!window.IntersectionObserver || !motionAllowed()) return
  const observer=new IntersectionObserver(entries=>{
    let order=0
    for (const {isIntersecting,target} of entries) {
      if (!isIntersecting) continue
      observer.unobserve(target)
      if (!motionAllowed() || target.matches(':focus-within')) continue
      animate(target,[{opacity:.4,translate:'0 13px'},{opacity:1,translate:'0 0'}],
        {duration:500,delay:Math.min(order++,4)*52,fill:'backwards',easing:ease})
    }
  },{rootMargin:'0px 0px 22px'})
  document.querySelectorAll('.post-grid>article,.spot-link,.moment-list article,.timeline>a,.series-list>a,.link-grid>a,.file-collection>div').forEach(el=>observer.observe(el))
}

// Limit snapshots to routes rendered with the public site template. Files,
// redirects, the studio and fragment jumps have their own navigation rules.
function publicDestination(url?:string|null) {
  if (!url) return false
  const {origin,pathname,hash}=new URL(url,location.href)
  return origin===location.origin && !hash &&
    /^\/(?:archives|about|tags|guestbook|search|files|library|subscribe|(?:series|moments)(?:\/[^/]+)?|(?:post|page)\/[^/]+)?$/.test(pathname)
}

// A restored scroll position, a modal or reduced motion changes instantly.
function pageChange(event:PageSwapEvent|PageRevealEvent) {
  const transition=event.viewTransition
  if (!transition) return
  if (scrollY>10 || !motionAllowed() || shift || document.querySelector('dialog[open]') ||
      ('activation' in event && !publicDestination(event.activation?.entry.url))) {
    skip(transition)
    return
  }
  void transition.ready.catch(()=>{})
  pageTurn=transition
  const done=()=>{if (pageTurn===transition) pageTurn=undefined}
  transition.finished.then(done,done)
}

export function siteMotion() {
  window.addEventListener('pageswap',pageChange)
  window.addEventListener('pagereveal',pageChange)
  navLight()
  reveal()
  glints()
  const sky=document.querySelector<HTMLElement>('.hero')
  if (sky) horizon(sky)
  watch(motionAllowed,allowed=>{
    if (allowed) return
    skip(shift)
    skip(pageTurn)
    running.forEach(a=>a.cancel())
  })
  window.addEventListener('pagehide',()=>running.forEach(a=>a.cancel()))
}
