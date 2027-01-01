<script setup lang="ts">
import { computed, nextTick, ref, watch, type Component } from 'vue'
import { Search, LibraryBig, FileText, Send, PanelsTopLeft, CornerDownLeft, X } from '@lucide/vue'
import { api } from './state'
import { actions, sections, themeAction, toggleTheme } from './navigation'
import { play } from '../feedback'
import { errorMessage } from '../http'

type Match = {id:number;kind:'post'|'page'|'moment'|'series';title:string;status:string;published_at:number|null}
type Option = {name:string;key:string;icon:Component;category:string;hint?:string}
const emit=defineEmits<{sound:[]}>()
const dialog=ref<HTMLDialogElement>()
const search=ref<HTMLInputElement>()
const visible=ref(false)
const query=ref('')
const picked=ref(0)
const matches=ref<Match[]>([])
const loading=ref(false)
const error=ref('')
const keyword=computed(()=>query.value.trim().toLocaleLowerCase())
const options=computed<Option[]>(()=>{
  const result:Option[]=matches.value.map(item=>{
    const kind={series:'专栏',post:'文章',moment:'说说',page:'页面'}[item.kind]
    const status=item.status==='complete'?'已完结':item.status==='ongoing'?'连载中':item.status==='draft'?'草稿':(item.published_at||0)>Date.now()/1000?'定时':'已发布'
    return {key:({series:'series/',post:'edit/',moment:'moments/',page:'pages/'})[item.kind]+item.id,
      name:item.title||'未命名'+kind,icon:{series:LibraryBig,post:FileText,moment:Send,page:PanelsTopLeft}[item.kind],
      category:keyword.value?'内容':'最近编辑',hint:kind+' · '+status}
  })
  const commands=[...actions,themeAction()].filter(o=>o.name.includes(keyword.value))
    .map(o=>({...o,category:'快捷操作'}))
  const pages=sections.filter(o=>o.name.toLocaleLowerCase().includes(keyword.value) ||
    (o.key==='gemini' && ['ai','协作','写作助手','密钥','润色'].some(alias=>alias.includes(keyword.value))))
    .map(o=>({...o,category:'前往'}))
  return keyword.value ? [...commands,...pages,...result] : [...result,...commands,...pages]
})
watch([keyword,visible],([term,open],_,cleanup)=>{
  picked.value=0
  matches.value=[]
  error.value=''
  if (!open) return
  loading.value=true
  const controller=new AbortController()
  const timer=setTimeout(async()=>{
    try {
      const result=await api<{items:Match[]}>('lookup?q='+encodeURIComponent(term),undefined,controller.signal)
      if (!controller.signal.aborted) matches.value=result.items
    } catch(e) {
      if (!controller.signal.aborted) error.value=errorMessage(e)
    } finally {
      if (!controller.signal.aborted) loading.value=false
    }
  },term?150:0)
  cleanup(()=>{clearTimeout(timer);controller.abort()})
})
function open() {
  query.value=''
  visible.value=true
  dialog.value?.showModal()
  search.value?.focus()
  void play('tap')
}
function close() {
  visible.value=false
  dialog.value?.close()
  query.value=''
}
function select(key?:string) {
  if (!key) return
  close()
  if (key==='theme') toggleTheme()
  else if (key==='sound') emit('sound')
  else location.hash=key
}
async function navigate(e:KeyboardEvent) {
  if (e.isComposing) return
  if (e.key==='Enter') {
    e.preventDefault()
    select(options.value[picked.value]?.key)
    return
  }
  if (!['ArrowUp','ArrowDown'].includes(e.key)) return
  e.preventDefault()
  const count=options.value.length
  if (count) picked.value=(picked.value+(e.key==='ArrowUp'?-1:1)+count)%count
  await nextTick()
  dialog.value?.querySelector('[aria-selected=true]')?.scrollIntoView({block:'nearest'})
}
defineExpose({open})
</script>
<template>
  <dialog class="command" ref="dialog" aria-label="搜索管理中心" @cancel.prevent="close" @click.self="close">
    <div>
      <div class="command-query">
        <Search/>
        <input ref="search" autofocus autocomplete="off" placeholder="搜索文章、专栏、说说、页面或操作" aria-label="搜索内容和操作"
          v-model="query" role="combobox" aria-autocomplete="list" aria-expanded="true" aria-controls="command-results" maxlength="80"
          :aria-activedescendant="options.length?'option-'+picked:undefined" @keydown="navigate">
        <button type="button" class="icon-btn" aria-label="关闭搜索" @click="close"><X/></button>
      </div>
      <div role="listbox" id="command-results" aria-label="搜索结果" :aria-busy="loading">
        <template v-for="(item,index) in options" :key="item.key">
          <div v-if="item.category!==options[index-1]?.category" class="command-group" role="presentation">{{ item.category }}</div>
          <div role="option" :id="'option-'+index" :aria-selected="picked===index" @pointermove="picked=index" @click="select(item.key)">
            <component :is="item.icon"/><span>{{ item.name }}</span>
            <small v-if="item.hint">{{ item.hint }}</small><CornerDownLeft v-if="picked===index"/>
          </div>
        </template>
      </div>
      <p class="command-hint" role="status" v-if="!options.length||error">{{ error || (loading?'正在搜索…':'未找到内容或操作') }}</p>
      <footer><span>↑ ↓ 选择</span><span>Enter 打开</span><span>Esc 关闭</span></footer>
    </div>
  </dialog>
</template>
