<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { Download, ChartLine } from '@lucide/vue'
import { state, downloadText } from './state'
import { formatCount as fmt, visitsCSV, visitsPath, type Visits } from './visits'

const props=defineProps<{data:Visits;busy:boolean}>()
defineEmits<{range:[days:number]}>()
const plot=ref<HTMLDivElement>()
const width=ref(640)
const selected=ref<number>()
const axisFormatter=new Intl.NumberFormat('zh-CN',{notation:'compact',maximumFractionDigits:1})
const dates=computed(()=>Object.keys(props.data.days))
const values=computed(()=>Object.values(props.data.days))
const total=computed(()=>values.value.reduce((n,value)=>n+value,0))
const diff=computed(()=>total.value-props.data.previous)
const max=computed(()=>{
  const peak=Math.max(...values.value,1)
  const step=Math.pow(10,Math.max(0,Math.floor(Math.log10(peak/4))))
  return Math.ceil(peak/4/step)*step*4
})
const curve=computed(()=>visitsPath(values.value,max.value))
const last=computed(()=>dates.value.length-1)
const focus=computed(()=>selected.value??last.value)
const x=(index:number)=>100*index/last.value+'%'
const y=(index:number)=>(1-values.value[index]/max.value)*100+'%'
const label=(i:number)=>dates.value[i]?.slice(5).replace('-','/')
const tickDates=computed(()=>{
  const count=Math.max(2,Math.min(dates.value.length,Math.floor(width.value/48)+1))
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
function download() {
  downloadText('浏览量-'+dates.value[0]+'-'+dates.value[last.value]+'.csv',visitsCSV(props.data),'text/csv')
}
let observer:ResizeObserver|undefined
onMounted(()=>{
  if (!plot.value) return
  observer=new ResizeObserver(([entry])=>{width.value=entry.contentRect.width})
  observer.observe(plot.value)
})
onBeforeUnmount(()=>observer?.disconnect())
watch(()=>props.data.range,()=>{selected.value=undefined})
</script>
<template>
  <section class="panel traffic" :aria-busy="busy">
    <div class="between">
      <h2>访问趋势</h2>
      <div class="actions" v-if="state.config.analytics">
        <div class="segmented" role="group" aria-label="统计周期">
          <button v-for="days in [7,14,30,90]" :key="days" :aria-pressed="days===data.range"
            :disabled="busy" @click="$emit('range',days)">{{ days }} 天</button>
        </div>
        <button class="icon-btn" aria-label="下载访问统计 CSV" title="下载访问统计 CSV" @click="download"><Download/></button>
      </div>
    </div>
    <template v-if="state.config.analytics">
      <div class="total-visits" aria-live="polite">
        <strong>{{ fmt(total) }}</strong>次浏览
        <span :title="'前 '+data.range+' 天共 '+fmt(data.previous)+' 次浏览'">较上期 {{ diff>0?'+':'' }}{{ fmt(diff) }}</span>
      </div>
      <div class="plot-box" :class="{'wide-labels':max>=1000}">
        <div class="plot" ref="plot" tabindex="0" role="slider" aria-label="逐日浏览量" :aria-valuemin="0" :aria-valuemax="last"
          :aria-valuenow="focus" :aria-valuetext="dates[focus]+'，'+values[focus]+' 次浏览'"
          @pointermove="inspect" @pointerdown="inspect" @pointerleave="$event.pointerType==='mouse' && (selected=undefined)"
          @keydown="move" @focus="selected??=last" @blur="selected=undefined">
          <div aria-hidden="true">
            <div v-for="n in 5" :key="n" class="grid-line" :style="{top:(n-1)*25+'%'}"><span>{{ axisFormatter.format((5-n)*max/4) }}</span></div>
            <svg class="graph" :key="data.range" viewBox="0 0 1000 160" preserveAspectRatio="none">
              <defs><linearGradient id="under-curve" x1="0" x2="0" y1="0" y2="1">
                <stop offset="0%" stop-color="currentColor" stop-opacity=".16"/><stop offset="100%" stop-color="currentColor" stop-opacity="0"/>
              </linearGradient></defs>
              <path :d="curve+' L1000 160 H0 Z'" fill="url(#under-curve)"/>
              <path :d="curve" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
            </svg>
            <span v-for="i in tickDates" :key="i" class="plot-date" :style="{left:x(i)}">{{ label(i) }}</span>
            <template v-if="selected!==undefined">
              <i class="projection" :style="{left:x(focus)}"></i>
              <i class="plot-point" :style="{left:x(focus),top:y(focus)}"></i>
              <span class="plot-label" :style="{left:'clamp(64px,'+x(focus)+',100% - 64px)',top:y(focus)}">
                {{ label(focus) }}　{{ fmt(values[focus]) }} 次浏览
              </span>
            </template>
          </div>
        </div>
      </div>
    </template>
    <div class="dash-empty" v-else>
      <ChartLine/><h3>访问统计已关闭</h3><a class="subtle" href="#settings">前往站点设置</a>
    </div>
  </section>
</template>
