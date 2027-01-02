// Refresh after replacing the audio sprite. The checked-in peaks let PHP draw
// no-cover previews without decoding or loading an audio file in the browser.
import {execFileSync} from 'node:child_process'
import {readFileSync,writeFileSync} from 'node:fs'
import {fileURLToPath} from 'node:url'
const asset=name=>fileURLToPath(new URL('../resources/audio/'+name,import.meta.url))
const cues=JSON.parse(readFileSync(asset('cues.json'),'utf8'))
const rate=16000
const pcm=execFileSync('ffmpeg',['-v','error','-i',asset('mint.mp3'),'-ar',String(rate),'-ac','1','-f','f32le','pipe:1'])
const levels={}
let end=0
for(const [key,{start,duration,alt=[]}] of Object.entries(cues)){
  // Check the alternates, too. A missing tail or changed encoder trim would
  // otherwise be hard to spot from the single cover waveform.
  for(const [offset,seconds] of [[start,duration],...alt]){
    const a=Math.round(offset*rate),b=Math.round((offset+seconds)*rate)
    if (!(a>=end && b>a && b*4<=pcm.length)) throw new Error('音效分段越界或重叠 '+key)
    let peak=0,onset=b
    for(let i=a;i<b;i++){
      const sample=Math.abs(pcm.readFloatLE(4*i))
      if(sample>.013 && onset===b) onset=i
      peak=Math.max(peak,sample)
    }
    if(peak<.03 || peak>=1 || onset-a>rate*.025) throw new Error('音效静音、起音过晚或削波 '+key)
    end=b
  }
  const position=i=>Math.round((start+i*duration/64)*rate)
  const bars=Array.from({length:64},(_,i)=>{
    const a=position(i),b=position(i+1)
    let energy=0
    for(let t=a;t<b;t++)energy+=pcm.readFloatLE(4*t)**2
    return Math.pow(energy/(b-a),.32)
  })
  const peak=Math.max(...bars,.0001)
  levels[key]=bars.map(v=>Math.round(v/peak*100))
}
writeFileSync(new URL('../templates/waves.json',import.meta.url),JSON.stringify(levels)+'\n')
