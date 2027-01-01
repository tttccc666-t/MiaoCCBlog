<script setup lang="ts">
import {computed,onMounted,onBeforeUnmount,ref,watch} from 'vue'
import {CalendarDays,ChevronDown,Download,Globe2,LoaderCircle,RefreshCw,Settings2,X} from '@lucide/vue'
import {api,downloadText,state,notify,report} from './state'
import {errorMessage} from '../http'
import {bindPreference} from '../visitPreference'
import {formatCount as fmt} from './visits'
import {exportsList,reportCSV,type Report,type GeoStatus,type ExportKind} from './traffic'
import VisitPlot from './VisitPlot.vue'
import TrafficRank from './TrafficRank.vue'
import TrafficHeat from './TrafficHeat.vue'
import TrafficAreas from './TrafficAreas.vue'
import TrafficFrequency from './TrafficFrequency.vue'
import '../styles/traffic.css'

const data=ref<Report>()
const busy=ref(false)
const updating=ref(false)
const liveFailed=ref(false)
const collection=computed(()=>state.config.analytics && state.config.audience)
const from=ref('')
const to=ref('')
const custom=ref(false)
const dialog=ref<HTMLDialogElement>()
const exporter=ref<HTMLDialogElement>()
const frequency=ref<InstanceType<typeof TrafficFrequency>>()
const settings=ref<HTMLDetailsElement>()
const preference=ref<HTMLLabelElement>()
watch(preference,(el,_,cleanup)=>{if (el) cleanup(bindPreference(el))},{flush:'post'})
const error=ref('')
const calendarError=ref('')
const kind=ref<ExportKind>('days')
const total=computed(()=>Object.values(data.value?.days||{}).reduce((a,b)=>a+b,0))
const recorded=computed(()=>Object.values(data.value?.samples||{}).reduce((a,b)=>a+b,0))
const delta=computed(()=>total.value-(data.value?.previous||0))
const difference=computed(()=>delta.value===0?'与上期持平':'较上期 '+(delta.value>0?'+':'')+fmt(delta.value))
const daily=computed(()=>Object.keys(data.value?.days||{}))
const labels=computed(()=>data.value?.range===1?Array.from({length:24},(_,n)=>n+' 时'):daily.value)
const values=computed(()=>{
  const current=data.value
  if (current?.range===1) return current.hours[(new Date(current.from+'T12:00:00Z').getUTCDay()+6)%7]
  return Object.values(current?.days||{})
})
const ips=computed(()=>data.value && data.value.ips && data.value.range>1
  ?daily.value.map(day=>data.value!.dailyIps[day]??(data.value!.days[day] || (data.value!.earliest && day<data.value!.earliest)?null:0)):undefined)
const ranges=[1,7,14,30,90]
const controller=new AbortController()
let timer:number
let polling=false
let lastRequest=0
async function load(days=14,start='',end='') {
  if (busy.value) return
  busy.value=true
  error.value=''
  const params=start?new URLSearchParams({from:start,to:end}):new URLSearchParams({range:String(days)})
  try {
    const result=await api<Report>('traffic?'+params,undefined,controller.signal)
    lastRequest++
    liveFailed.value=false
    data.value=result
    custom.value=!!start
    if (dialog.value?.open) dialog.value.close()
  } catch(e) {
    if (!controller.signal.aborted) {
      if (dialog.value?.open) calendarError.value=errorMessage(e)
      else if (data.value) report(e)
      else error.value=errorMessage(e)
    }
  } finally {busy.value=false}
}
function reload() {
  const current=data.value
  return current && custom.value?load(14,current.from,current.to):load(current?.range)
}
async function active() {
  if (document.hidden || !data.value || !collection.value || busy.value || polling) return
  if (new Date(Date.now()+28800000).toISOString().slice(0,10)!==data.value.today) {
    await reload()
    return
  }
  polling=true
  const request=lastRequest
  try {
    const next=await api<{active:number;now:number}>('traffic-active',undefined,controller.signal)
    if (request!==lastRequest) return
    liveFailed.value=false
    data.value.active=next.active
    data.value.now=next.now
  } catch {
    if (!controller.signal.aborted && request===lastRequest) liveFailed.value=true
  } finally {polling=false}
}
function calendar() {
  if (!data.value) return
  from.value=data.value.from
  to.value=data.value.to
  calendarError.value=''
  dialog.value?.showModal()
}
function filter() {
  if (!from.value || !to.value || from.value>to.value) {
    calendarError.value='结束日期不能早于开始日期。'
    return
  }
  void load(14,from.value,to.value)
}
async function updateGeo() {
  if (updating.value || !data.value || !confirm('从 DB-IP 下载月度属地库并校验，约 60 MB。只影响后续访问，不会发送访客 IP。确定继续吗？')) return
  updating.value=true
  try {
    const result=await api<GeoStatus & {updated:boolean}>('geo-update',{})
    data.value.geo=result
    notify(result.updated?'本地属地库已更新':'已是最新版本')
  } catch(e){report(e)}
  finally {updating.value=false}
}
function saveCSV() {
  if (!data.value) return
  downloadText('访问分析-'+kind.value+'-'+data.value.from+'-'+data.value.to+'.csv',reportCSV(data.value,kind.value),'text/csv')
  exporter.value?.close()
}
async function clear() {
  if (busy.value || !confirm('确定永久清空本地的去重标识、属地、时段、来源和设备统计吗？页面浏览总量会保留。')) return
  busy.value=true
  try {
    await api('traffic-clear',{confirm:'clear-audience'})
    notify('扩展统计已清空，页面浏览量已保留。')
  }catch(e){report(e)}
  finally {busy.value=false}
  await reload()
}
function manage() {
  if (!settings.value) return
  settings.value.open=true
  settings.value.scrollIntoView({block:'center'})
}
onMounted(()=>{
  void load()
  timer=window.setInterval(active,30000)
  document.addEventListener('visibilitychange',active)
})
onBeforeUnmount(()=>{
  clearInterval(timer)
  controller.abort()
  document.removeEventListener('visibilitychange',active)
})
</script>
<template>
  <header class="desk-top traffic-top">
    <h1>访问分析</h1>
    <div class="actions">
      <button class="icon-btn" :disabled="busy||updating" @click="reload" aria-label="刷新报表" title="刷新报表"><RefreshCw :class="{spin:busy}"/></button>
      <button class="icon-btn" aria-label="统计设置与属地库" title="统计设置与属地库" :disabled="!data" @click="manage"><Settings2/></button>
      <button class="button" :disabled="!data||busy" @click="exporter?.showModal()"><Download/>导出报表</button>
    </div>
  </header>
  <div v-if="data" class="desk-body audience" :aria-busy="busy">
    <div class="between audience-range">
      <span>{{ data.from.replaceAll('-','.') }} <template v-if="data.from!==data.to"> — {{ data.to.replaceAll('-','.') }}</template> <small>北京时间</small></span>
      <div class="segmented" role="group" aria-label="统计日期范围">
        <button v-for="n in ranges" :key="n" :disabled="busy" :aria-pressed="!custom && data.range===n" @click="load(n)">{{ n===1?'今天':n+' 天' }}</button>
        <button aria-label="自定义日期" title="自定义日期" :disabled="busy" :aria-pressed="custom" @click="calendar"><CalendarDays/><span>自定义</span></button>
      </div>
    </div>
    <div class="traffic-hint" v-if="!collection || !data.geo.version">
      <span v-if="!state.config.analytics">访问统计已关闭，以下显示保留的历史数据。</span>
      <span v-else-if="!state.config.audience">目前仅统计浏览量。开启扩展统计后可查看独立 IP、属地、时段和设备分布。</span>
      <span v-else>本地属地库{{ data.geo.present?'不可用':'暂未安装' }}，独立 IP 仍会正常统计。</span>
      <a v-if="!collection" class="subtle" href="#settings/traffic">前往站点设置</a>
      <button v-else class="subtle" @click="manage">管理属地库</button>
    </div>
    <section class="panel visit-totals" aria-label="访问概况">
      <div><h3>浏览量</h3><strong>{{ fmt(total) }}</strong><span :title="'上期 '+fmt(data.previous)+' 次浏览'">{{ difference }}</span></div>
      <div>
        <h3>独立 IP<button v-if="data.ips" class="frequency-button" aria-label="查看全站访问频次" aria-haspopup="dialog" @click="frequency?.open()">访问频次</button></h3>
        <strong>{{ data.ips?fmt(data.ips):'—' }}</strong><span>{{ data.ips?'平均 '+(recorded/data.ips).toFixed(2)+' 次浏览':'暂无去重数据' }}</span>
      </div>
      <div><h3>仅浏览一次</h3><strong>{{ data.ips?fmt(data.singles):'—' }}</strong><span>区间内只浏览 1 次的 IP</span></div>
      <div><h3>跨日回访 IP</h3><strong>{{ data.ips && data.range>1?fmt(data.returning):'—' }}</strong><span>至少有 2 天到访</span></div>
      <div><h3><i class="live-dot" v-if="collection && !liveFailed"></i>近 5 分钟活跃 IP</h3>
        <strong :title="liveFailed?'状态更新失败':''">{{ collection&&!liveFailed?fmt(data.active):'—' }}</strong><span>{{ !collection?'统计未开启':liveFailed?'暂时无法更新':'每 30 秒更新' }}</span>
      </div>
    </section>
    <div class="audience-grid">
      <section class="panel traffic-trend">
        <div class="between">
          <h2>{{ data.range===1?'每小时浏览量':'访问趋势' }}</h2>
          <div class="trend-legend"><span>浏览量</span><span v-if="ips">独立 IP</span></div>
        </div>
        <VisitPlot v-if="data.range!==1||recorded" :labels="labels" :values="values" :ips="ips" :title="data.range===1?'逐小时浏览量':'逐日浏览量与独立 IP'"/>
        <div class="traffic-placeholder" v-else>所选日期暂无小时统计。</div>
        <p class="traffic-caption" v-if="recorded<total">
          有 {{ fmt(recorded) }} 次浏览计入扩展统计。{{ recorded?'平均值按这部分访问计算。':'此前的浏览量无法补算 IP。' }}
        </p>
        <p class="traffic-caption" v-else-if="total">同一 IP 在所选区间只计一次。多人可能共用 IP，同一人也可能更换 IP。</p>
        <p class="traffic-caption" v-else>这个时段还没有浏览记录。</p>
      </section>
      <TrafficAreas :data="data" @frequency="frequency?.open($event)"/>
      <TrafficRank :data="data" title="访问排行" :categories="['page','section','channel']"/>
      <TrafficRank :data="data" title="访问环境" :categories="['device','browser','os','protocol']"/>
      <TrafficHeat :hours="data.hours"/>
    </div>
    <TrafficFrequency ref="frequency" :data="data"/>
    <details class="panel audience-settings" ref="settings">
      <summary><Globe2/>统计设置与属地库<span>{{ data.geo.version?'DB-IP · '+data.geo.version:'未就绪' }}</span><ChevronDown/></summary>
      <section class="stack">
        <div class="between">
          <div><h3>本地属地库</h3><p class="muted">DB-IP City Lite 按月发布。更新仅影响后续访问，访客 IP 在本站查询。</p></div>
          <button class="button ghost" :disabled="busy||updating||!data.geo.supported" @click="updateGeo">
            <LoaderCircle class="spin" v-if="updating"/>{{ updating?'正在校验并更新…':data.geo.version?'检查并更新':'下载属地库' }}
          </button>
        </div>
        <p v-if="!data.geo.supported" class="error">服务器未启用 cURL 或 zlib，无法在线更新。</p>
        <p>数据来自 <a href="https://db-ip.com" rel="noopener noreferrer" target="_blank">IP Geolocation by DB-IP</a>（<a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noopener noreferrer">CC BY 4.0</a>）。按国家或地区、省级属地汇总，部分名称转成中文。如属地库更新导致识别结果变化，区间统计采用该 IP 最后一次识别的属地。</p>
        <h3>统计口径</h3>
        <label class="toggle" ref="preference">本浏览器不计入统计<input type="checkbox" role="switch" aria-label="本浏览器不计入统计"><small aria-live="polite"></small></label>
        <p>连续可见 2 秒的页面计一次浏览。开启 DNT 或 GPC 的访问不计入。来源按浏览器提供的信息粗略分类，设备和浏览器识别可能存在误差。独立 IP 不能直接换算成访客人数。</p>
        <p>仅使用服务器提供的连接地址。若使用 CDN 或反向代理，请在服务器端配置可信来源，否则统计可能集中在代理节点。</p>
        <p>扩展统计保留最近 90 天，去重标识与页面数据分开存放。清空只删除在线数据库中的扩展统计，不会删除历史浏览量，不影响另存的备份。</p>
        <div class="between">
          <a class="subtle" href="#settings/traffic">前往站点设置</a>
          <button class="error" :disabled="!data.earliest||busy||updating" @click="clear">清空扩展统计</button>
        </div>
      </section>
    </details>
    <Teleport to="body">
      <dialog ref="dialog" class="studio-modal traffic-dialog" aria-label="自定义日期" @click.self="dialog?.close()">
        <div>
          <div class="between modal-heading">
            <h2>自定义日期</h2><button class="icon-btn" aria-label="关闭日期选择" @click="dialog?.close()"><X/></button>
          </div>
          <form class="stack" @submit.prevent="filter">
            <label class="field">开始日期<input type="date" v-model="from" required :min="data.min" :max="data.today"></label>
            <label class="field">结束日期<input type="date" v-model="to" required :min="data.min" :max="data.today"></label>
            <p class="muted">最近 90 天内任选区间，包含起止当天。使用北京时间。</p>
            <p v-if="calendarError" role="alert" class="error">{{ calendarError }}</p>
            <button class="button" :disabled="busy">应用日期</button>
          </form>
        </div>
      </dialog>
      <dialog ref="exporter" class="studio-modal traffic-dialog" aria-label="导出报表" @click.self="exporter?.close()">
        <div>
          <div class="between modal-heading">
            <h2>导出报表</h2><button class="icon-btn" aria-label="关闭导出" @click="exporter?.close()"><X/></button>
          </div>
          <form class="stack" @submit.prevent="saveCSV">
            <p>{{ data.from }} — {{ data.to }}</p>
            <label v-for="(name,id) in exportsList" :key="id" class="export-option">
              <input type="radio" v-model="kind" name="report" :value="id">{{ name }}
            </label>
            <p class="muted">仅包含汇总数据。每日独立 IP 相加会重复计算跨日访问。</p>
            <button class="button"><Download/>下载 CSV</button>
          </form>
        </div>
      </dialog>
    </Teleport>
  </div>
  <div class="no-items" v-else>
    <template v-if="error"><span class="error">{{ error }}</span><button class="button ghost" @click="reload">重新加载</button></template>
    <template v-else><LoaderCircle class="spin"/>正在加载访问分析…</template>
  </div>
</template>
