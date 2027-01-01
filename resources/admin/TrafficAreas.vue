<script setup lang="ts">
import {computed,ref,watch} from 'vue'
import {ArrowDown,ChevronLeft,ChevronRight} from '@lucide/vue'
import {barWidth,country,groups,percent,type Frequency,type Report} from './traffic'
import {formatCount as fmt} from './visits'
const props=defineProps<{data:Report}>()
const emit=defineEmits<{frequency:[item:Frequency]}>()
const regions=ref(true)
const sort=ref<'ips'|'views'>('ips')
const page=ref(0)
const size=5
const query=ref('')
const areas=computed(()=>groups(props.data.areas,regions.value))
const selected=computed(()=>areas.value.map(row=>{
  const place=country(row.country)
  const name=row.region?row.region+(row.country==='CN'?'':' · '+place):place
  return {...row,place,name}
}).filter(item=>(item.name+item.place+item.country).toLowerCase().includes(query.value.trim().toLowerCase()))
.sort((a,b)=>b[sort.value]-a[sort.value]||b.ips-a.ips||b.views-a.views))
const items=computed(()=>selected.value.slice(page.value*size,(page.value+1)*size))
const pages=computed(()=>Math.ceil(selected.value.length/size))
const total=computed(()=>sort.value==='ips'?props.data.ips:Object.values(props.data.samples).reduce((a,b)=>a+b,0))
watch([regions,sort,query,()=>props.data],()=>page.value=0)
</script>
<template>
  <section class="panel area-panel">
    <div class="between">
      <h2>访客属地</h2>
      <div class="segmented" role="group" aria-label="属地范围">
        <button :aria-pressed="regions" @click="regions=true;query=''">省级</button>
        <button :aria-pressed="!regions" @click="regions=false;query=''">国家或地区</button>
      </div>
    </div>
    <template v-if="data.areas.length">
      <div class="area-head">
        <span>{{ regions?'省级属地':'国家或地区' }}</span>
        <button :aria-pressed="sort==='ips'" @click="sort='ips'">独立 IP <ArrowDown v-if="sort==='ips'"/></button>
        <button :aria-pressed="sort==='views'" @click="sort='views'">浏览量 <ArrowDown v-if="sort==='views'"/></button>
        <span>占比</span>
      </div>
      <ul class="area-list" aria-label="属地排名">
        <li v-for="item in items" :key="item.country+'/'+item.region">
          <button :title="item.name+' · 查看访问频次'" :aria-label="'查看'+item.name+'的访问频次'" aria-haspopup="dialog" @click="emit('frequency',item)">
            <i :style="{width:barWidth(item[sort],selected[0][sort])}"></i><strong>{{ item.name }}</strong><ChevronRight/>
          </button>
          <span>{{ fmt(item.ips) }}</span><span>{{ fmt(item.views) }}</span><span>{{ percent(item[sort],total) }}</span>
        </li>
        <li v-if="!items.length" class="traffic-caption">没有匹配的属地</li>
      </ul>
      <div class="between mini-page" v-if="areas.length>size || query">
        <input v-model="query" type="search" aria-label="搜索属地" placeholder="搜索属地" maxlength="72">
        <div class="actions" v-if="pages>1">
          <button class="icon-btn" aria-label="上一页属地" :disabled="!page" @click="page--"><ChevronLeft/></button>
          {{ page+1 }} / {{ pages }}
          <button class="icon-btn" aria-label="下一页属地" :disabled="page+1>=pages" @click="page++"><ChevronRight/></button>
        </div>
      </div>
    </template>
    <div class="traffic-placeholder" v-else>暂无属地记录。只统计启用扩展统计后的访问。</div>
    <p class="traffic-caption">IP 属地仅供参考 · <a href="https://db-ip.com" target="_blank" rel="noopener noreferrer">IP Geolocation by DB-IP</a></p>
  </section>
</template>
