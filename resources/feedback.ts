import { reactive, ref, shallowRef } from 'vue'

import cues from './audio/cues.json'

type Cue=keyof typeof cues
export const sounds=(Object.keys(cues) as Cue[]).map(id=>({id,...cues[id]}))
type Preferences = {enabled:boolean; volume:number; quiet:boolean}
const key = 'miaocc-feedback'
const system = matchMedia('(prefers-reduced-motion: reduce)')
export const prefersReduced = ref(system.matches)
export const preferences = reactive<Preferences>({enabled:false,volume:50,quiet:false})
export const playing = ref<Cue>()
export const failed = ref(false)

// Sample a short envelope from the actual cue for the home meter. The deck
// replays it with compositor transforms, without a continuously running analyser.
export const waveform=shallowRef<{duration:number;levels:number[]}>()
const envelopes=new Map<Cue,number[]>()
function envelope(buffer:AudioBuffer, item:typeof sounds[number]) {
  const cached=envelopes.get(item.id)
  if (cached) return cached
  const channel=buffer.getChannelData(0)
  const start=Math.floor(item.start*buffer.sampleRate)
  const step=Math.floor(item.duration*buffer.sampleRate/30)
  const rms=Array.from({length:30},(_,i)=>{
    let energy=0
    for (let t=start+i*step;t<start+(i+1)*step;t++) energy+=(channel[t]||0)**2
    return Math.sqrt(energy/step)
  })
  const peak=Math.max(.0001,...rms)
  const levels=rms.map(value=>Math.sqrt(value/peak))
  envelopes.set(item.id,levels)
  return levels
}

let ctx: AudioContext | undefined
let output: GainNode | undefined
let decoded: Promise<AudioBuffer> | undefined
let requestId=0
const active = new Set<AudioBufferSourceNode>()

function read() {
  let saved:Partial<Preferences>
  try { saved = JSON.parse(localStorage.getItem(key)||'{}') || {} } catch { return }
  const level = Number.isInteger(saved.volume) ? Math.min(100,Math.max(0,Number(saved.volume))) : 50
  Object.assign(preferences,{enabled:saved.enabled===true && level>0,volume:level,quiet:saved.quiet===true})
}
function apply() {
  if (preferences.quiet || prefersReduced.value) document.documentElement.dataset.motion='reduced'
  else delete document.documentElement.dataset.motion
  if (output && ctx) output.gain.setTargetAtTime(preferences.volume / 100,ctx.currentTime,0.012)
}
function silence() {
  requestId++
  for (const sound of active) sound.stop()
  active.clear()
  playing.value=undefined
}
export function changePreferences(update:Partial<Preferences>) {
  if (update.enabled && !preferences.volume && !update.volume) update.volume=50
  if (update.volume===0) update.enabled=false
  Object.assign(preferences,update)
  if (!preferences.enabled) silence()
  apply()
  try { localStorage.setItem(key,JSON.stringify(preferences)) } catch { /* tab-local */ }
}
export function toggleSound() {
  changePreferences({enabled:!preferences.enabled})
  if (preferences.enabled) void play('confirm')
}
async function decode(context:AudioContext) {
  // One small lazy Vite chunk. No remote player, audio requests or AudioContext on a silent visit.
  const {default:file}=await import('./audio/mint.mp3?inline')
  const bytes = Uint8Array.from(atob(file.slice(file.indexOf(',')+1)), char=>char.charCodeAt(0))
  return context.decodeAudioData(bytes.buffer)
}
function prepare() {
  if (!ctx || ctx.state==='closed') {
    ctx = new AudioContext({latencyHint:'interactive'})
    output = ctx.createGain()
    output.gain.value=preferences.volume/100
    output.connect(ctx.destination)
    decoded=undefined
  }
  return ctx
}
export async function play(id:Cue, audition=false) {
  if ((!preferences.enabled && !audition) || !preferences.volume || document.hidden) return
  const item=sounds.find(s=>s.id===id)!
  const serial=++requestId
  try {
    const context=prepare()
    const ready=context.state==='running' ? undefined : context.resume()
    decoded ??= decode(context)
    const [buffer]=await Promise.all([decoded,ready])
    if (serial!==requestId || document.hidden) return
    if (active.size>=3) active.values().next().value?.stop()
    const sound=context.createBufferSource()
    sound.buffer=buffer
    sound.connect(output!)
    sound.onended=()=>{
      active.delete(sound)
      sound.disconnect()
      if (serial===requestId) playing.value=undefined
    }
    failed.value=false
    active.add(sound)
    playing.value=id
    sound.start(0,item.start,item.duration)
    if (!preferences.quiet && !prefersReduced.value && document.getElementById('sound-dock')) {
      waveform.value={duration:item.duration*1000,levels:envelope(buffer,item)}
    }
  } catch {
    decoded=undefined
    if (serial===requestId) {
      failed.value=true
      playing.value=undefined
    }
  }
}
read()
apply()
system.addEventListener('change',()=>{prefersReduced.value=system.matches; apply()})
window.addEventListener('storage',event=>{
  if (event.key===key || event.key===null) {
    read()
    if (!preferences.enabled) silence()
    apply()
  }
})
document.addEventListener('visibilitychange',()=>{if(document.hidden) silence()})
// Unlock playback on a gesture even if the cue is emitted later by a successful save.
function unlock() {
  if (!preferences.enabled || ctx?.state==='running') return
  try { void prepare().resume().catch(()=>{}) } catch { /* interaction still works */ }
}
window.addEventListener('pointerdown',unlock,{passive:true})
window.addEventListener('keydown',unlock,{passive:true})
