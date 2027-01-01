<script setup lang="ts">
import {computed,nextTick,ref,watch} from 'vue'
import {weekdays} from './traffic'
import {formatCount as fmt} from './visits'

const props=defineProps<{hours:number[][]}>()
const pick=ref<number>()
const cursor=ref(0)
const chart=ref<HTMLElement>()
const values=computed(()=>props.hours.flat())
const peak=computed(()=>Math.max(...values.value))
const best=computed(()=>values.value.indexOf(peak.value))
const display=computed(()=>pick.value??best.value)
const describe=(i:number)=>weekdays[Math.floor(i/24)]+' '+String(i%24).padStart(2,'0')+':00 至 '+String(i%24).padStart(2,'0')+':59 · '+fmt(values.value[i])+' 次浏览'
const level=(n:number)=>n&&peak.value?Math.min(5,Math.max(1,Math.ceil(Math.sqrt(n/peak.value)*5))):0
watch(best,n=>{cursor.value=n;pick.value=undefined},{immediate:true})
function move(e:KeyboardEvent) {
  const next:Record<string,number>={ArrowRight:cursor.value+1,ArrowLeft:cursor.value-1,ArrowUp:cursor.value-24,
    ArrowDown:cursor.value+24,Home:0,End:167}
  if (e.key==='Escape') pick.value=undefined
  if (!Object.hasOwn(next,e.key)) return
  e.preventDefault()
  cursor.value=Math.max(0,Math.min(next[e.key],167))
  nextTick(()=>chart.value?.querySelectorAll('button')[cursor.value].focus())
}
</script>
<template>
  <section class="panel hours-panel">
    <div class="between">
      <h2>访问时段</h2>
      <span class="heat-scale">少 <i v-for="n in 6" :key="n" :class="'heat-'+(n-1)"></i> 多</span>
    </div>
    <div class="heatmap" ref="chart" role="group" aria-label="按星期与小时查看浏览量，可用方向键移动" @keydown="move"
      @pointerleave="pick=undefined" @focusout="pick=undefined">
      <template v-for="(day,d) in weekdays" :key="day">
        <span>{{ day }}</span>
        <button v-for="(n,h) in hours[d]" :key="h" :class="['heat-'+level(n),{selected:pick===24*d+h}]" :tabindex="cursor===24*d+h?0:-1"
          :aria-label="describe(24*d+h)" @focus="pick=cursor=24*d+h" @pointerenter="pick=24*d+h" @click="pick=cursor=24*d+h"></button>
      </template>
      <span></span><span v-for="n in 6" :key="n" class="heat-tick">{{ (n-1)*4 }} 时</span>
    </div>
    <p class="traffic-caption" v-if="peak || pick!==undefined">{{ pick===undefined?'高峰时段 · ':'' }}{{ describe(display) }}</p>
    <p class="traffic-caption" v-else>暂无时段数据，开启扩展统计后按北京时间汇总。</p>
  </section>
</template>
