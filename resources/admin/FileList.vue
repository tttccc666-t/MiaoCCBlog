<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'
import { Files, SquarePen, Trash2, Copy, Plus, RotateCw } from '@lucide/vue'
import { api, notify, report } from './state'
import { errorMessage } from '../http'
import { markdown } from './filePicker'
import type { FileLink, FilePage } from '../filetrans'
import FileCard from '../components/FileCard.vue'
import Pager from './Pager.vue'

const props=defineProps<{picker?:boolean}>()
const emit=defineEmits<{choose:[link:FileLink];add:[];available:[value:boolean]}>()
const query=ref('')
const result=ref<FilePage>()
const busy=ref(false)
const version=ref(0)
const error=ref('')
let request:AbortController|undefined
let timer=0
async function load(page=1) {
  clearTimeout(timer)
  request?.abort()
  const {signal}=request=new AbortController()
  busy.value=true
  error.value=''
  try {
    const list=await api<FilePage>('files?page='+page+'&q='+encodeURIComponent(query.value),undefined,signal)
    if (signal.aborted) return
    if (list.pages<page && page>1) {void load(Math.max(1,list.pages));return}
    result.value=list
    version.value++
    emit('available',list.available)
  } catch(e) {if (!signal.aborted) error.value=errorMessage(e)}
  finally {if (!signal.aborted) busy.value=false}
}
watch(query,()=>{
  clearTimeout(timer)
  request?.abort()
  timer=window.setTimeout(()=>load(),250)
})
onBeforeUnmount(()=>{clearTimeout(timer);request?.abort()})
async function remove(link:FileLink) {
  if (!confirm('从博客的文件列表移除此链接？已插入正文的链接和 FileTrans 上的文件会保留。')) return
  busy.value=true
  try {
    await api('file-remove',{id:link.id,revision:link.revision})
    notify('已从列表移除')
    await load(result.value?.page)
  } catch(e) {report(e);busy.value=false}
}
async function copy(link:FileLink) {
  try {await navigator.clipboard.writeText(markdown(link.url,link.title));notify('已复制 Markdown 链接')}
  catch {notify('无法访问剪贴板，请打开编辑后复制。',true)}
}
void load()
defineExpose({reload:()=>{if (query.value) query.value='';else void load()}})
</script>

<template>
  <div class="ft-list">
    <div class="ft-search">
      <span>已保存 {{ result?.total??0 }}</span>
      <input type="search" aria-label="搜索已保存的分享" placeholder="搜索自填标题、说明或地址" v-model="query" maxlength="128">
      <button class="icon-btn" aria-label="刷新文件列表" :disabled="busy" @click="load(result?.page)"><RotateCw/></button>
    </div>
    <p v-if="error" role="alert">{{ error }}</p>
    <div v-else-if="!result?.items.length" class="ft-blank">
      <Files/>
      <strong>{{ busy?'正在读取…':query?'没有匹配的链接':'还没有保存文件链接' }}</strong>
      <template v-if="!busy&&!query">
        <p class="muted">从 FileTrans 选择已有分享，或新建发布和收集链接。</p>
        <button type="button" class="subtle" @click="emit('add')"><Plus/>{{ props.picker?'选择或粘贴链接':'添加第一个链接' }}</button>
      </template>
    </div>
    <div v-else class="ft-grid" :class="{single:picker}">
      <article v-for="item in result.items" :key="item.id+'-'+version">
        <FileCard :url="item.url" :label="item.title" :note="item.note" :pinned="!!item.pinned"/>
        <div class="ft-row">
          <span :class="{live:item.listed}">{{ item.listed?'已在文件页公开':'仅后台列表' }}</span>
          <button v-if="picker" class="subtle" @click="emit('choose',item)">选用此链接</button>
          <template v-else>
            <button class="icon-btn" aria-label="复制 Markdown" title="复制 Markdown" @click="copy(item)"><Copy/></button>
            <button class="icon-btn" aria-label="编辑文件分享" title="编辑" @click="emit('choose',item)"><SquarePen/></button>
            <button class="icon-btn" aria-label="移除文件分享" title="从列表移除" :disabled="busy" @click="remove(item)"><Trash2/></button>
          </template>
        </div>
      </article>
    </div>
    <Pager v-if="result" :page="result.page" :total="result.total" :size="12" :busy="busy" @go="load"/>
  </div>
</template>

<style>
.ft-list {display:grid;gap:18px;min-width:0}
.ft-grid {display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,340px),1fr));gap:19px}
.ft-grid.single {grid-template-columns:1fr}
.ft-grid article {min-width:0;display:flex;flex-direction:column;gap:5px}
.ft-grid .ft-card {flex:1}
.ft-search,.ft-row {display:flex;align-items:center;gap:6px}
.ft-search>span {white-space:nowrap;margin-right:auto;color:var(--muted);font-size:14px}
.ft-search input {max-width:290px;flex:1;font-size:14px}
.ft-row {padding:2px 5px 3px}
.ft-row>span {color:var(--muted);margin-right:auto;font-size:13px}
.ft-row .live {color:var(--accent)}
.ft-blank {display:grid;justify-items:center;text-align:center;align-content:center;gap:9px;min-height:245px}
.ft-blank>svg {width:36px;height:36px;margin-bottom:7px;color:var(--accent)}
.ft-blank .subtle {margin-top:6px}
</style>
