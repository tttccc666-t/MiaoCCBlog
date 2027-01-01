<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { formatCount as fmt, visitsPath } from './visits'

const props=defineProps<{labels:string[];values:number[];ips?:(number|null)[];title?:string}>()
const plot=ref<HTMLDivElement>()
const width=ref(640)
const selected=ref<number>()
const axisFormatter=new Intl.NumberFormat('zh-CN',{notation:'compact',maximumFractionDigits:1})
const dates=computed(()=>props.labels)
const values=computed(()=>props.values)
const max=computed(()=>{
  const peak=Math.max(...values.value,1)
  const step=Math.max(1,Math.pow(10,Math.floor(Math.log10(peak/4)))/2)
  return Math.ceil(peak/4/step)*step*4
})
const curve=computed(()=>visitsPath(values.value,max.value))
const last=computed(()=>dates.value.length-1)
const focus=computed(()=>selected.value??last.value)
const x=(index:number)=>100*index/last.value+'%'
const y=(index:number)=>(1-values.value[index]/max.value)*100+'%'
const breakdown=(index:number)=>{
  const ips=props.ips?.[index]
  return fmt(values.value[index])+' 次浏览'+(ips!=null?' · '+fmt(ips)+' 独立 IP':'')
}
// Keep gaps on days without IP measurements instead of inventing historical zeroes.
const segments=computed(()=>{
  const groups:{start:number;points:number[]}[]=[]
  props.ips?.forEach((value,i)=>{
    if (value===null) return
    const last=groups.at(-1)
    if (last && last.start+last.points.length===i) last.points.push(value)
    else groups.push({start:i,points:[value]})
  })
  return groups
})
const label=(i:number)=>dates.value[i]?.replace(/^\d{4}-/,'').replace('-','/')
const tickDates=computed(()=>{
  const stride=Math.max(1,Math.ceil(60*last.value/Math.max(1,width.value)))
  const count=Math.max(2,Math.floor(last.value/stride)+1)
  return Array.from({length:count},(_,i)=>Math.round(i*last.value/(count-1)))
})
function inspect(e:PointerEvent) {
  if (!plot.value) return
  const rect=plot.value.getBoundingClientRect()
  selected.value=Math.max(0,Math.min(last.value,Math.round((e.clientX-rect.left)*last.value/rect.width)))
}
function move(e:KeyboardEvent) {
  const next:Record<string,number>={Home:0,End:last.value,ArrowLeft:focus.value-1,ArrowDown:focus.value-1,
    ArrowRight:focus.value+1,ArrowUp:focus.value+1,PageUp:focus.value+7,PageDown:focus.value-7}
  if (e.key==='Escape') selected.value=undefined
  else if (Object.hasOwn(next,e.key)) {
    e.preventDefault()
    selected.value=Math.min(last.value,Math.max(0,next[e.key]))
  }
}
let observer:ResizeObserver|undefined
onMounted(()=>{
  if (!plot.value) return
  observer=new ResizeObserver(([entry])=>{width.value=entry.contentRect.width})
  observer.observe(plot.value)
})
onBeforeUnmount(()=>observer?.disconnect())
watch(()=>props.labels,()=>{selected.value=undefined})
</script>
<template>
  <div class="plot-box" :class="{'wide-labels':max>=1000}">
    <div class="plot" ref="plot" tabindex="0" role="slider" :aria-label="title||'逐日浏览量'" :aria-valuemin="0" :aria-valuemax="last"
      :aria-valuenow="focus" :aria-valuetext="dates[focus]+'，'+breakdown(focus)"
      @pointermove="inspect" @pointerdown="inspect" @pointerleave="$event.pointerType==='mouse' && (selected=undefined)"
      @keydown="move" @focus="selected??=last" @blur="selected=undefined">
      <div aria-hidden="true">
        <div v-for="n in 5" :key="n" class="grid-line" :style="{top:(n-1)*25+'%'}"><span>{{ axisFormatter.format((5-n)*max/4) }}</span></div>
        <svg class="graph" :key="labels.join()" viewBox="0 0 1000 160" preserveAspectRatio="none">
          <defs><linearGradient id="under-curve" x1="0" x2="0" y1="0" y2="1">
            <stop offset="0%" stop-color="currentColor" stop-opacity=".16"/><stop offset="100%" stop-color="currentColor" stop-opacity="0"/>
          </linearGradient></defs>
          <path :d="curve+' L1000 160 H0 Z'" fill="url(#under-curve)"/>
          <path :d="curve" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
          <g v-for="group in segments" :key="group.start" class="ip-series" :transform="'translate('+1000*group.start/last+' 0)'">
            <path v-if="group.points.length>1" :d="visitsPath(group.points,max)" :transform="'scale('+(group.points.length-1)/last+' 1)'"
              fill="none" stroke="currentColor" stroke-width="2.1" stroke-dasharray="6 4" vector-effect="non-scaling-stroke"/>
            <circle v-else cx="0" :cy="160*(1-group.points[0]/max)" r="4" fill="currentColor"/>
          </g>
        </svg>
        <span v-for="i in tickDates" :key="i" class="plot-date" :style="{left:x(i)}">{{ label(i) }}</span>
        <template v-if="selected!==undefined">
          <i class="projection" :style="{left:x(focus)}"></i>
          <i class="plot-point" :style="{left:x(focus),top:y(focus)}"></i>
          <span class="plot-label" :style="{left:'clamp(min(96px,50%),'+x(focus)+',100% - min(96px,50%))',top:y(focus)}">
            {{ label(focus) }}　{{ breakdown(focus) }}
          </span>
        </template>
      </div>
    </div>
  </div>
</template>
<style scoped>
.ip-series {color:var(--plot-ip,#8564d7)}
.plot-label {white-space:normal;width:max-content;max-width:108%;text-align:center;z-index:1}
</style>
