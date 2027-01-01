<script setup lang="ts">
import {computed,ref,watch} from 'vue'
import {ArrowUpRight,ChevronLeft,ChevronRight} from '@lucide/vue'
import {barWidth,labels,ranking,percent,type Category,type Report} from './traffic'
import {formatCount as fmt} from './visits'
const props=defineProps<{data:Report;categories:Category[];title:string}>()
const active=ref<Category>(props.categories[0])
const page=ref(0)
const size=6
const all=computed(()=>ranking(props.data,active.value))
const items=computed(()=>all.value.slice(page.value*size,page.value*size+size))
const pages=computed(()=>Math.ceil(all.value.length/size))
const total=computed(()=>Object.values(['page','section'].includes(active.value)?props.data.days:props.data.samples).reduce((a,b)=>a+b,0))
const ring=computed(()=>['device','protocol'].includes(active.value) && all.value.length>0)
const focus=ref(0)
const slice=computed(()=>items.value[focus.value]||items.value[0])
const palette=['var(--aqua)','var(--plot-ip)','#df9144','#6997be']
const circle=computed(()=>{
  // A single category is a solid ring. Empty conic-gradient stops at 100%
  // can stall painting in WebKit, especially on a new site with one visit.
  if (all.value.length<=1) return palette[0]
  let at=0
  const stops=all.value.map(({views},i)=>{
    const start=at
    at=i===all.value.length-1?100:at+views/total.value*100
    const gap=Math.min(.4,(at-start)*.1)
    return palette[i]+' '+start+'% '+(at-gap)+'%,var(--paper) '+(at-gap)+'% '+at+'%'
  })
  return 'conic-gradient('+stops.join(',')+')'
})
watch([active,()=>props.data],()=>{page.value=focus.value=0})
</script>
<template>
  <section class="panel rank-panel">
    <div class="between">
      <h2>{{ title }}</h2>
      <div class="segmented" role="group" :aria-label="title">
        <button v-for="key in categories" :key="key" :aria-pressed="active===key" @click="active=key">{{ labels[key] }}</button>
      </div>
    </div>
    <div v-if="ring && slice" class="device-ring" :style="{background:circle}" aria-hidden="true">
      <div><strong>{{ percent(slice.views,total) }}</strong>{{ slice.name }}</div>
    </div>
    <div class="rank-head"><span>{{ labels[active] }}</span><span>浏览量</span><span>占比</span></div>
    <ol class="rank-list" v-if="items.length" :aria-label="labels[active]+'排名'">
      <li v-for="(item,i) in items" :key="item.path||item.name" @pointerenter="ring && (focus=i)">
        <button v-if="ring" :aria-pressed="i===focus" @focus="focus=i" @click="focus=i">
          <i :style="{background:palette[i]}"></i>{{ item.name }}
        </button>
        <span v-else><i :style="{width:barWidth(item.views,all[0].views)}"></i>
          <a v-if="item.path" :href="item.path" target="_blank" rel="noreferrer" :title="item.name">
            <small v-if="item.section">{{ item.section }}</small><strong>{{ item.name }}</strong><ArrowUpRight/>
          </a>
          <strong v-else>{{ item.name }}</strong>
        </span>
        <span>{{ fmt(item.views) }}</span>
        <span>{{ percent(item.views,total) }}</span>
      </li>
    </ol>
    <div v-else class="traffic-placeholder">所选时段暂无{{ labels[active] }}数据</div>
    <div v-if="pages>1" class="actions mini-page">
      <button class="icon-btn" :aria-label="'上一页'+title" :disabled="!page" @click="page--"><ChevronLeft/></button>
      {{ page+1 }} / {{ pages }}
      <button class="icon-btn" :aria-label="'下一页'+title" :disabled="page+1>=pages" @click="page++"><ChevronRight/></button>
    </div>
    <p v-else-if="active==='channel'" class="traffic-caption">按浏览器提供的来源归类，未提供来源时计入直接访问。</p>
  </section>
</template>
