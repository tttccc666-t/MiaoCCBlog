import { reactive, ref, shallowRef } from 'vue'
import cues from './audio/cues.json'

export type Cue = keyof typeof cues
type Preferences = { enabled:boolean; volume:number; quiet:boolean; hover:boolean }
const key='miaocc-feedback'
const system=matchMedia('(prefers-reduced-motion: reduce)')
const defaults:Preferences={enabled:!document.documentElement.hasAttribute('data-studio'),volume:40,quiet:false,hover:true}
export const preferences=reactive({...defaults})
export const prefersReduced=ref(system.matches)
export const motionAllowed=()=>!preferences.quiet && !prefersReduced.value
export const sounds=(Object.keys(cues) as Cue[]).map(id=>({id,label:cues[id].label}))
export type Playback={id:Cue; buffer:AudioBuffer; offset:number; duration:number}
export const playing=shallowRef<Playback>()
export const auditioning=ref<Cue>()
export const failed=ref(false)
export const muted=()=>!preferences.enabled || !preferences.volume

function read() {
  let saved:Partial<Preferences>={}
  try { saved=JSON.parse(localStorage.getItem(key)||'{}') || {} } catch { /* use defaults */ }
  const volume=Number.isInteger(saved.volume) ? Math.min(100,Math.max(0,Number(saved.volume))) : defaults.volume
  const enabled=typeof saved.enabled==='boolean' ? saved.enabled : defaults.enabled
  Object.assign(preferences,{volume,enabled:enabled && volume>0,quiet:saved.quiet===true,hover:saved.hover!==false})
}

type Voice={node:AudioBufferSourceNode; gain:GainNode; pan?:StereoPannerNode; id:Cue}
const active=new Set<Voice>()
let ctx:AudioContext|undefined, output:GainNode|undefined, decoded:ReturnType<typeof decode>|undefined
let current:Voice|undefined
export let soundSequence=0
let hoverAfter=0
export const hoverDelay=()=>Math.max(58,Math.ceil(hoverAfter-performance.now())+2)
let hoverTake=0, tapTake=0

// Invalidate pending decodes as well as fading playing voices. A muted or
// background tab must never replay a gesture when the audio device wakes up.
function fade(voice:Voice) {
  const now=voice.node.context.currentTime
  voice.gain.gain.setTargetAtTime(0,now,.004)
  voice.node.stop(now+.024)
  active.delete(voice)
}
function silence() {
  ++soundSequence
  active.forEach(fade)
  current=undefined
  playing.value=undefined
  auditioning.value=undefined
}
export function stopAudition() {
  if (auditioning.value) silence()
}
function apply() {
  if (motionAllowed()) delete document.documentElement.dataset.motion
  else document.documentElement.dataset.motion='reduced'
  if (muted()) silence()
  if (!preferences.hover) for (const voice of active) if (voice.id==='hover' && !auditioning.value) fade(voice)
  if (ctx && output) output.gain.setTargetAtTime(preferences.volume/100,ctx.currentTime,.012)
}
export function changePreferences(update:Partial<Preferences>) {
  if (update.enabled && !preferences.volume && !update.volume) update.volume=defaults.volume
  if (update.volume===0) update.enabled=false
  Object.assign(preferences,update)
  apply()
  try {localStorage.setItem(key,JSON.stringify(preferences))} catch { /* tab-local */ }
}
export function toggleSound() {
  changePreferences({enabled:!preferences.enabled})
  if (preferences.enabled) void play('confirm')
}

// A single hashed lazy chunk works with existing deployments that only serve JS/CSS/fonts.
async function decode(context:AudioContext) {
  const {default:file}=await import('./audio/mint.mp3?inline')
  const bytes=Uint8Array.from(atob(file.slice(file.indexOf(',')+1)),char=>char.charCodeAt(0))
  const buffer=await context.decodeAudioData(bytes.buffer)
  // Gapless decoders strip the encoder delay. Others retain about 23 ms.
  // Measure the first attack once, preserving its original 3 ms lead-in.
  const rate=buffer.sampleRate, start=Math.round(cues.hover.start*rate)
  const first=buffer.getChannelData(0).subarray(start,start+Math.ceil(.06*rate))
  const onset=first.findIndex(v=>Math.abs(v)>.013)/rate
  return {buffer,padding:onset>.01 ? onset-.003 : 0}
}
function prepare() {
  if (!ctx || ctx.state==='closed') {
    ctx=new AudioContext({latencyHint:'interactive'})
    output=ctx.createGain()
    output.gain.value=preferences.volume/100
    output.connect(ctx.destination)
    decoded=undefined
  }
  return ctx
}
function load(context:AudioContext) {
  return decoded??=decode(context).catch(error=>{
    if (ctx===context) decoded=undefined
    throw error
  })
}
// A browser can hold resume() indefinitely. Keep the first interaction
// responsive and never play an old click after a permissions change.
async function resume(context:AudioContext) {
  if (context.state==='running') return
  let timer=0
  try {
    await Promise.race([
      context.resume(),
      new Promise((_,reject)=>{timer=window.setTimeout(reject,800)}),
    ])
  } finally {clearTimeout(timer)}
}
function take(id:Cue) {
  const sample=cues[id]
  if ('alt' in sample) {
    const i=(id==='hover'?hoverTake++:tapTake++)%(1+sample.alt.length)
    if (i) return sample.alt[i-1]
  }
  return [sample.start,sample.duration]
}

// Non-essential rollovers may be discarded. Never queue one behind an autoplay
// prompt, a deliberate press, or a preview the listener is judging.
export async function play(id:Cue, audition=false, position=0, stillHere?:()=>boolean) {
  const hover=id==='hover' && !audition
  const now=performance.now()
  if ((!preferences.enabled && !audition) || !preferences.volume || document.hidden) return
  if (hover && (!preferences.hover || auditioning.value || now<hoverAfter)) return
  hoverAfter=now+(hover ? 116 : 130)
  const token=++soundSequence
  try {
    const context=prepare()
    if (hover && context.state!=='running') return
    auditioning.value=audition ? id : undefined
    const [{buffer,padding}]=await Promise.all([load(context),resume(context)])
    if (token!==soundSequence) return
    if (document.hidden || context.state!=='running') {
      auditioning.value=undefined
      return
    }
    if (hover && (!preferences.hover || (stillHere && !stillHere()))) return
    if (!audition && performance.now()-now>(hover ? 200 : 550)) return
    // Hand each deliberate action the foreground. A quiet hover may land
    // over a resonant tail but repeated taps never pile up.
    for (const prior of active) if (!hover || prior.id==='hover') fade(prior)
    const [offset,duration]=take(id)
    const node=context.createBufferSource()
    node.buffer=buffer
    const voice:Voice={node,id,gain:context.createGain()}
    node.connect(voice.gain)
    if (position && context.createStereoPanner) {
      voice.pan=context.createStereoPanner()
      voice.pan.pan.value=Math.max(-1,Math.min(1,position))*.23
      voice.gain.connect(voice.pan).connect(output!)
    } else voice.gain.connect(output!)
    node.onended=()=>{
      active.delete(voice)
      node.disconnect()
      voice.pan?.disconnect()
      voice.gain.disconnect()
      if (current===voice) {
        current=undefined
        playing.value=undefined
        if (token===soundSequence) auditioning.value=undefined
      }
    }
    node.start(0,offset+padding,duration)
    active.add(voice)
    current=voice
    playing.value={id,buffer,offset:offset+padding,duration}
    failed.value=false
  } catch {
    if (token===soundSequence) {
      failed.value=!hover
      auditioning.value=undefined
      playing.value=undefined
    }
  }
}

read()
apply()
system.addEventListener('change',()=>{prefersReduced.value=system.matches; apply()})
window.addEventListener('storage',event=>{
  if (event.key===key || event.key===null) { read(); apply() }
})
window.addEventListener('pagehide',silence)
window.addEventListener('pageshow',event=>{if (event.persisted) {read();apply()}})
document.addEventListener('visibilitychange',()=>{if(document.hidden) silence()})

// Unlock within a real gesture, even when a successful save finishes later.
// A locked browser simply waits for that gesture. No sound is played at page load.
function unlock() {
  if (muted() || document.hidden || (ctx?.state==='running' && decoded)) return
  try {
    const context=prepare()
    if (context.state!=='running') void context.resume().catch(()=>{})
    void load(context).catch(()=>{})
  } catch { /* all controls remain usable without Web Audio */ }
}
window.addEventListener('pointerdown',unlock,{passive:true,capture:true})
window.addEventListener('pointerup',unlock,{passive:true,capture:true})
window.addEventListener('keydown',unlock,{passive:true,capture:true})
