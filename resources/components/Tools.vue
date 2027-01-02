<script setup lang="ts">
import { computed, nextTick, ref, watch, onMounted, onBeforeUnmount } from 'vue'
import { SquarePen, BookMarked, Search, Moon, Sun, Menu, X, ArrowUpRight, CornerDownLeft, LoaderCircle } from '@lucide/vue'
import Feedback from './Feedback.vue'
import { play } from '../feedback'
import { hasEntry } from '../interaction'
import { changeTheme, warmTheme } from '../motion'
import { request, errorMessage } from '../http'

defineProps<{ nav: Record<string,string>; active: string }>()
type Result = { title: string; url: string; category: string; published_at: number }
const dark = ref(document.documentElement.dataset.theme === 'night')
const entryEnabled=ref(hasEntry())
function syncTools(event:StorageEvent|PageTransitionEvent) {
  entryEnabled.value=hasEntry()
  if ('key' in event ? event.key && event.key!=='miaocc-theme' : !event.persisted) return
  try {
    dark.value=localStorage.getItem('miaocc-theme')==='night'
    document.documentElement.dataset.theme=dark.value?'night':'day'
  } catch { /* the current tab's choice still works */ }
}
const panel = ref<HTMLDialogElement>()
const search = ref<HTMLInputElement>()
const menu = ref(false)
const term = ref('')
const scope=ref('')
const kinds={'':'全部',post:'文章',series:'专栏',moment:'说说',page:'页面'}
const query=computed(()=>{
  const params=new URLSearchParams()
  if (term.value.trim()) params.set('q',term.value.trim())
  if (scope.value) params.set('kind',scope.value)
  const text=params.toString()
  return text?'?'+text:''
})
const busy = ref(false)
const results = ref<Result[]>([])
const selected = ref(-1)
const error = ref('')
const date = (timestamp: number) => new Date(timestamp*1000).toLocaleDateString('zh-CN',{timeZone:'Asia/Shanghai'})
let controller: AbortController | undefined
let timer: ReturnType<typeof setTimeout>

const home=document.body.classList.contains('home')
const emptyHome=home && !!document.querySelector('#posts .empty-view .empty-link')
// Use only public content identifiers. The browser keeps the fragment across /me's redirect.
const {kind,id}=document.getElementById('site-tools')!.dataset
const editing=kind==='post'?{label:'编辑本文',route:'edit'}:
  kind==='series'?{label:'编辑专栏',route:'series'}:
  kind==='moment'?{label:'编辑说说',route:'moments'}:
  kind==='page'?{label:'编辑页面',route:'pages'}:null
const shortcut=editing && id && /^[1-9]\d*$/.test(id)
  ? {name:editing.label,href:'/me#'+editing.route+'/'+id}
  : {name:'写文章',href:'/me#new'}
const pen=editing?shortcut:{name:'管理中心',href:'/me'}
function toggleTheme(event:MouseEvent) {
  dark.value=!dark.value
  changeTheme(event.currentTarget as HTMLElement,dark.value)
}
async function open(isMenu = false) {
  void play('open')
  menu.value = isMenu
  await nextTick()
  panel.value?.showModal()
  if (!isMenu) {
    search.value?.focus()
    find()
  }
}
function find() {
  clearTimeout(timer)
  controller?.abort()
  busy.value = true
  selected.value = -1
  error.value = ''
  results.value = []
  const abort = new AbortController()
  controller = abort
  timer = setTimeout(async () => {
    try {
      const data = await request<{items: Result[]}>('/api/search' + query.value, undefined, undefined, abort.signal)
      if (!abort.signal.aborted) results.value = data.items
    } catch (e) {
      if (!abort.signal.aborted) error.value = errorMessage(e)
    } finally {
      if (!abort.signal.aborted) busy.value = false
    }
  }, 150)
}
watch([term,scope], find)
function move(direction: number) {
  const size = results.value.length
  if (!size) return
  selected.value = (selected.value < 0 && direction < 0) ? size - 1 : (selected.value + direction + size) % size
  void play('hover')
  document.getElementById('hit-' + selected.value)?.scrollIntoView({block:'nearest'})
}
function submit() {
  const item = results.value[selected.value]
  window.location.assign(item ? item.url : '/search' + query.value)
}
function keyboard(event: KeyboardEvent) {
  const target = event.target as HTMLElement
  if (document.querySelector('dialog[open]') || target.closest('input,textarea,[contenteditable]')) return
  if ((event.key.toLowerCase() === 'k' && (event.metaKey || event.ctrlKey)) || event.key === '/') {
    event.preventDefault()
    open()
  }
}
onMounted(() => {
  window.addEventListener('keydown', keyboard)
  window.addEventListener('storage',syncTools)
  window.addEventListener('pageshow',syncTools)
})
onBeforeUnmount(() => {
  clearTimeout(timer)
  controller?.abort()
  window.removeEventListener('keydown', keyboard)
  window.removeEventListener('storage',syncTools)
  window.removeEventListener('pageshow',syncTools)
})
</script>

<template>
  <Teleport v-if="entryEnabled && emptyHome" to="#posts .empty-view">
    <a class="empty-link author-write" href="/me#new">写第一篇文章 <SquarePen :size="18"/></a>
  </Teleport>
  <a v-if="entryEnabled" class="nav-tool entry-tool" :href="pen.href" :aria-label="pen.name" :title="editing?pen.name:'管理中心 · Alt + M'"><SquarePen/></a>
  <a class="nav-tool nav-shelf" href="/library" aria-label="我的书架" title="我的书架" :aria-current="active==='/library' ? 'page' : undefined"><BookMarked/></a>
  <button class="nav-tool" aria-label="搜索文章" aria-haspopup="dialog" title="搜索文章  /" @click="open()"><Search/></button>
  <Feedback/>
  <button class="nav-tool theme-switch" :aria-label="dark ? '切换到日间模式' : '切换到夜间模式'" :aria-pressed="dark" @pointerenter="warmTheme(!dark)" @focus="warmTheme(!dark)" @click="toggleTheme">
    <Sun v-if="dark"/><Moon v-else/>
  </button>
  <button class="nav-tool menu-control" aria-haspopup="dialog" aria-label="打开导航" @click="open(true)"><Menu/></button>
  <Teleport to="body">
    <dialog ref="panel" class="site-dialog" @close="play('snap')" :aria-label="menu ? '网站导航' : '搜索文章'" @click.self="panel?.close()" @keydown.esc.prevent="panel?.close()">
      <div v-if="menu" class="mobile-nav">
        <div><strong>导航</strong><button aria-label="关闭导航" @click="panel?.close()"><X/></button></div>
        <template v-if="entryEnabled">
          <a href="/me">管理中心 <ArrowUpRight/></a>
          <a :href="shortcut.href">{{ shortcut.name }} <SquarePen/></a>
        </template>
        <a v-for="(name, path) in nav" :key="path" :href="String(path)" :aria-current="active === path ? 'page' : undefined" @click="panel?.close()">
          {{ name }} <ArrowUpRight/>
        </a>
      </div>
      <div v-else class="finder">
        <form @submit.prevent="submit">
          <Search/>
          <input ref="search" v-model="term" type="search" placeholder="搜索文章、专栏、标签、说说和页面" maxlength="80"
            autocomplete="off" aria-label="搜索关键词" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)">
          <button type="button" aria-label="关闭搜索" @click="panel?.close()"><X/></button>
        </form>
        <div class="quick-kinds" role="group" aria-label="内容类型">
          <button v-for="(name,key) in kinds" :key="key" :aria-pressed="scope===key"
            @click="scope=key;search?.focus()">{{ name }}</button>
        </div>
        <div class="results" aria-live="polite">
          <p v-if="busy"><LoaderCircle class="spin"/> 正在查找…</p>
          <p v-else-if="error">{{ error }}</p>
          <p v-else-if="!results.length">{{ scope ? '这一类里没有匹配的内容。' : term.trim() ? '没有找到相关内容，换个关键词试试。' : '还没有发布内容。' }}</p>
          <template v-else>
            <small>{{ term.trim() ? '搜索结果' : '最近发布' }}</small>
            <a v-for="(item,index) in results" :key="item.url" :id="'hit-' + index" :class="{selected: index === selected}"
              :href="item.url" @mouseenter="selected=index" @mouseleave="selected=-1">
              <span>{{ item.title }} <small>{{ item.category }} · {{ date(item.published_at) }}</small></span>
              <CornerDownLeft :size="17"/>
            </a>
          </template>
        </div>
        <div v-if="entryEnabled && !term.trim()" class="author-actions">
          <a href="/me" class="open-all">管理中心 <ArrowUpRight :size="18"/></a>
          <a :href="shortcut.href" class="open-all">{{ shortcut.name }} <SquarePen :size="18"/></a>
        </div>
        <a class="open-all" :href="'/search'+query">
          {{ results.length?'查看全部结果与筛选':'更多筛选条件' }} <ArrowUpRight :size="18"/>
        </a>
      </div>
    </dialog>
  </Teleport>
</template>
