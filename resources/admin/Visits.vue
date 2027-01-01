<script setup lang="ts">
import { computed } from 'vue'
import { Download, ChartLine, ArrowRight } from '@lucide/vue'
import { state, downloadText } from './state'
import { formatCount as fmt, visitsCSV, type Visits } from './visits'

import VisitPlot from './VisitPlot.vue'

const props=defineProps<{data:Visits;busy:boolean}>()
defineEmits<{range:[days:number]}>()
const dates=computed(()=>Object.keys(props.data.days))
const values=computed(()=>Object.values(props.data.days))
const total=computed(()=>values.value.reduce((n,value)=>n+value,0))
const diff=computed(()=>total.value-props.data.previous)
const last=computed(()=>dates.value.length-1)
function download() {
  downloadText('浏览量-'+dates.value[0]+'-'+dates.value[last.value]+'.csv',visitsCSV(props.data),'text/csv')
}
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
      <VisitPlot :labels="dates" :values="values"/>
      <div class="traffic-link between">
        <span v-if="data.ips || state.config.audience">区间独立 IP　<strong>{{ data.ips ? fmt(data.ips) : '—' }}</strong></span>
        <a class="subtle" href="#traffic">查看访问分析 <ArrowRight/></a>
      </div>
    </template>
    <div class="dash-empty" v-else>
      <ChartLine/><h3>访问统计已关闭</h3><a class="subtle" href="#settings/traffic">前往站点设置</a>
    </div>
  </section>
</template>
<style scoped>
.traffic-link {flex-wrap:wrap;border-top:1px solid var(--line);padding-top:14px;margin-top:20px;color:var(--muted);font-size:14px}
.traffic-link strong {font-size:16px;color:var(--ink)}
.traffic-link a {margin-left:auto}
</style>
