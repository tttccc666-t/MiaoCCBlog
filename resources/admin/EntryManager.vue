<script setup lang="ts">
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref } from 'vue'
import { CircleEllipsis, Cloud, Copy, ExternalLink, Link2, MessagesSquare, PanelsTopLeft, Plus, Search, X } from '@lucide/vue'
import { api, dateText, notify, report } from './state'
import { entryLabel, entryState, entryPath, stateLabels, type EntryKind, type EntryRow, type EntryCopy } from './entries'
import Pager from './Pager.vue'

const EntryWriter=defineAsyncComponent(()=>import('./EntryWriter.vue'))
const props=defineProps<{kind:EntryKind;target?:string;recover?:string}>()
const emit=defineEmits<{created:[id:number];recovered:[]}>()
const pages=props.kind==='page'
const base=pages?'pages':'moments'
const label=entryLabel(props.kind)
const tabs={active:'全部'+(pages?'页面':'说说'),published:'已发布',draft:'草稿',scheduled:'定时',trash:'回收站'} as const
type Tab=keyof typeof tabs|'copies'
interface Result {items:EntryRow[];page:number;pages:number;total:number}
const list=ref<Result>()
const copies=ref<EntryCopy[]>([])
const tab=ref<Tab>('active')
const trash=computed(()=>tab.value==='trash')
const query=ref('')
const busy=ref(false)
const failed=ref(false)
const clock=ref(Date.now()/1000)
let timer:number
function openItem(target:number|string) {location.hash=base+'/'+target}
async function load(page=1) {
  busy.value=true
  failed.value=false
  try {
    clock.value=Date.now()/1000
    const params=new URLSearchParams({kind:props.kind,page:String(page),state:tab.value,q:query.value.trim()})
    const [data,temp]=await Promise.all([
      tab.value==='copies'?undefined:api<Result>('entries?'+params),
      api<EntryCopy[]>('entry-copies?kind='+props.kind),
    ])
    copies.value=temp
    if (data && page>1 && !data.items.length) {await load(Math.max(data.pages,1));return}
    list.value=data
  } catch(e) {report(e);failed.value=true}
  finally {busy.value=false}
}
function switchList(target:Tab) {
  tab.value=target
  if (target==='copies') query.value=''
  list.value=undefined
  void load()
}
function clear() {if (!busy.value) {query.value='';void load()}}
async function transition(row:EntryRow,action:'trash'|'restore'|'delete') {
  if (busy.value || (action!=='restore' && !confirm(action==='trash'?'移入回收站并从前台撤下吗？':'永久删除这条内容及其历史版本和暂存，确认继续吗？'))) return
  busy.value=true
  try {
    await api('entry-transition',{id:row.id,revision:row.revision,action})
    notify({trash:'已移到回收站',restore:'已还原为草稿',delete:'已永久删除'}[action])
    await load(list.value?.page)
  }catch(e){report(e)}
  finally{busy.value=false}
}
onMounted(()=>{
  if (!props.target) {
    void load()
    timer=window.setInterval(()=>{
      const now=Date.now()/1000
      const due=list.value?.items.some(row=>row.published_at && row.published_at>clock.value && row.published_at<=now)
      clock.value=now
      if (due && !busy.value && tab.value==='scheduled') void load(list.value?.page)
    },5000)
  }
})
onBeforeUnmount(()=>clearInterval(timer))
</script>
<template>
  <EntryWriter v-if="target" :kind="kind" :target="target" :recover="recover" @created="emit('created',$event)" @recovered="emit('recovered')"/>
  <template v-else>
    <header class="desk-top"><h1>{{ pages?'独立页面':'说说管理' }}</h1>
      <button class="button" :disabled="busy" @click="openItem('new')"><Plus/>{{ pages?'新建页面':'写说说' }}</button>
    </header>
    <div class="desk-body">
      <section class="panel entry-list" :aria-busy="busy">
        <div class="list-tools">
          <div class="filters">
            <button v-for="(name,key) in tabs" :key="key" :disabled="busy" :aria-pressed="tab===key" @click="switchList(key)">{{ name }}</button>
            <button :disabled="busy" :aria-pressed="tab==='copies'" @click="switchList('copies')"><Cloud/> 暂存箱 <small>{{ copies.length }}</small></button>
          </div>
          <form v-if="tab!=='copies'" class="post-search" role="search" @submit.prevent="load()">
            <input v-model="query" maxlength="128" :aria-label="'搜索'+label" :placeholder="pages?'标题、页面地址或正文':'搜索说说正文'" @keydown.esc.prevent="clear">
            <button v-if="query" class="icon-btn erase" aria-label="清空搜索" :disabled="busy" type="button" @click="clear"><X/></button>
            <button class="icon-btn" aria-label="搜索" :disabled="busy"><Search/></button>
          </form>
        </div>
        <div class="row-actions presets" v-if="pages && tab==='active'">
          <button @click="openItem('friends')"><Link2/>新建友链页</button>
          <button @click="openItem('projects')"><PanelsTopLeft/>新建项目页</button>
        </div>
        <div class="no-items" v-if="failed"><button class="button ghost" @click="load()">重新加载</button></div>
        <template v-else-if="tab==='copies'">
          <p class="muted presets">每个编辑窗口单独暂存，最多保留 50 份。打开后可先对照正文，载入不会更改公开内容。</p>
          <div v-if="!copies.length" class="no-items"><Cloud/>{{ busy?'读取中…':'没有可恢复的暂存' }}</div>
          <article class="post-row" v-for="copy in copies" :key="copy.token">
            <div class="post-info">
              <div class="item-heading"><span class="status">{{ copy.entry_id?'编辑中':'新建' }}</span>{{ copy.title || '未命名'+label }}</div>
              <div class="row-meta">{{ dateText(copy.saved_at) }}</div>
            </div>
            <div class="row-actions"><button :disabled="busy" @click="openItem((copy.entry_id||'new')+'/recover/'+copy.token)">查看暂存</button></div>
          </article>
        </template>
        <div v-else-if="!list?.items.length" class="no-items">
          <MessagesSquare v-if="!pages"/><CircleEllipsis v-else/>
          <p>{{ busy?'读取中…':query?'没有匹配的内容':trash?'回收站为空':tab==='active'?'还没有'+label:'暂无'+tabs[tab]+'内容' }}</p>
        </div>
        <template v-else>
          <article class="post-row" v-for="row in list.items" :key="row.id">
            <div class="post-info">
              <div class="item-heading">
                <span class="status" :class="!trash&&entryState(row.published_at,clock)">{{ trash?'已移除':stateLabels[entryState(row.published_at,clock)] }}</span>
                <button class="entry-title" :disabled="busy||trash" @click="openItem(row.id)">{{ row.title||row.excerpt||(row.published_at?'图片说说':'未命名草稿') }}</button>
              </div>
              <div class="row-meta">
                <span v-if="!trash && row.published_at && row.published_at>clock" class="timing">将于 {{ dateText(row.published_at) }} 发布</span>
                <span v-else>更新于 {{ dateText(row.updated_at) }}</span><span v-if="pages">{{ entryPath(row) }} · 顺序 {{ row.position }}</span>
              </div>
            </div>
            <div class="row-actions">
              <template v-if="trash">
                <button :disabled="busy" @click="transition(row,'restore')">恢复草稿</button>
                <button class="error" :disabled="busy" @click="transition(row,'delete')">永久删除</button>
              </template>
              <template v-else>
                <a v-if="row.published_at && row.published_at<=clock" target="_blank" rel="noreferrer" :href="entryPath(row)">查看<ExternalLink/></a>
                <button :disabled="busy" @click="openItem(row.id)">编辑</button>
                <button :disabled="busy" @click="openItem('copy-'+row.id)"><Copy/> 复制为草稿</button>
                <button :disabled="busy" @click="transition(row,'trash')" class="error">移到回收站</button>
              </template>
            </div>
          </article>
          <Pager :total="list.total" :page="list.page" :size="12" :busy="busy" @go="load"/>
        </template>
      </section>
    </div>
  </template>
</template>
<style scoped>
.presets {margin-bottom:15px}
.entry-list .filters svg,.row-actions button svg {width:17px;height:17px;vertical-align:-3px}
.entry-list .post-search input {padding-right:78px}
.post-search .icon-btn.erase {right:38px}
.row-meta {overflow-wrap:anywhere}
.timing {color:var(--warning)}
</style>
