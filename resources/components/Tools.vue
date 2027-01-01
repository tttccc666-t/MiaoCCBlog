<script setup lang="ts">
import { nextTick, ref, watch, onMounted, onBeforeUnmount } from 'vue'
import { BookMarked, Search, Moon, Sun, Menu, X, ArrowUpRight, CornerDownLeft, LoaderCircle } from '@lucide/vue'
import { request, errorMessage } from '../http'

defineProps<{ nav: Record<string,string>; active: string }>()
type Result = { title: string; url: string; category: string; published_at: number }
const dark = ref(document.documentElement.dataset.theme === 'night')
const panel = ref<HTMLDialogElement>()
const search = ref<HTMLInputElement>()
const menu = ref(false)
const term = ref('')
const busy = ref(false)
const results = ref<Result[]>([])
const selected = ref(-1)
const error = ref('')
const date = (timestamp: number) => new Date(timestamp*1000).toLocaleDateString('zh-CN',{timeZone:'Asia/Shanghai'})
let controller: AbortController | undefined
let timer: ReturnType<typeof setTimeout>

function toggleTheme() {
  dark.value = !dark.value
  const theme = dark.value ? 'night' : 'day'
  document.documentElement.dataset.theme = theme
  try { localStorage.setItem('miaocc-theme', theme) } catch { /* usable without storage */ }
}
async function open(isMenu = false) {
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
      const data = await request<{items: Result[]}>('/api/search?q=' + encodeURIComponent(term.value.trim()), undefined, undefined, abort.signal)
      if (!abort.signal.aborted) results.value = data.items
    } catch (e) {
      if (!abort.signal.aborted) error.value = errorMessage(e)
    } finally {
      if (!abort.signal.aborted) busy.value = false
    }
  }, 150)
}
watch(term, find)
function move(direction: number) {
  const size = results.value.length
  if (!size) return
  selected.value = (selected.value < 0 && direction < 0) ? size - 1 : (selected.value + direction + size) % size
  document.getElementById('hit-' + selected.value)?.scrollIntoView({block:'nearest'})
}
function submit() {
  const item = results.value[selected.value]
  window.location.assign(item ? item.url : '/search?q=' + encodeURIComponent(term.value.trim()))
}
function keyboard(event: KeyboardEvent) {
  const target = event.target as HTMLElement
  if (document.querySelector('dialog[open]') || target.closest('input,textarea,[contenteditable]')) return
  if ((event.key.toLowerCase() === 'k' && (event.metaKey || event.ctrlKey)) || event.key === '/') {
    event.preventDefault()
    open()
  }
}
onMounted(() => window.addEventListener('keydown', keyboard))
onBeforeUnmount(() => {
  clearTimeout(timer)
  controller?.abort()
  window.removeEventListener('keydown', keyboard)
})
</script>

<template>
  <a class="nav-tool nav-shelf" href="/library" aria-label="我的书架" title="我的书架" :aria-current="active==='/library' ? 'page' : undefined"><BookMarked/></a>
  <button class="nav-tool" aria-label="搜索文章" title="搜索文章  /" @click="open()"><Search/></button>
  <button class="nav-tool" :aria-label="dark ? '切换到日间模式' : '切换到夜间模式'" :aria-pressed="dark" @click="toggleTheme">
    <Sun v-if="dark"/><Moon v-else/>
  </button>
  <button class="nav-tool menu-control" aria-label="打开导航" @click="open(true)"><Menu/></button>
  <Teleport to="body">
    <dialog ref="panel" class="site-dialog" :aria-label="menu ? '网站导航' : '搜索文章'" @click.self="panel?.close()" @keydown.esc.prevent="panel?.close()">
      <div v-if="menu" class="mobile-nav">
        <div><strong>导航</strong><button aria-label="关闭导航" @click="panel?.close()"><X/></button></div>
        <a v-for="(name, path) in nav" :key="path" :href="String(path)" :aria-current="active === path ? 'page' : undefined" @click="panel?.close()">
          {{ name }} <ArrowUpRight/>
        </a>
      </div>
      <div v-else class="finder">
        <form @submit.prevent="submit">
          <Search/>
          <input ref="search" v-model="term" type="search" placeholder="搜索文章、标签、说说和页面" maxlength="80"
            autocomplete="off" aria-label="搜索关键词" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)">
          <button type="button" aria-label="关闭搜索" @click="panel?.close()"><X/></button>
        </form>
        <div class="results" aria-live="polite">
          <p v-if="busy"><LoaderCircle class="spin"/> 正在查找…</p>
          <p v-else-if="error">{{ error }}</p>
          <p v-else-if="!results.length">{{ term.trim() ? '没有找到相关内容，换个关键词试试。' : '还没有发布内容。' }}</p>
          <template v-else>
            <small>{{ term.trim() ? '搜索结果' : '最近发布' }}</small>
            <a v-for="(item,index) in results" :key="item.url" :id="'hit-' + index" :class="{selected: index === selected}"
              :href="item.url" @mouseenter="selected=index" @mouseleave="selected=-1">
              <span>{{ item.title }} <small>{{ item.category }} · {{ date(item.published_at) }}</small></span>
              <CornerDownLeft :size="17"/>
            </a>
          </template>
        </div>
        <a v-if="term.trim() && results.length" class="open-all" :href="'/search?q=' + encodeURIComponent(term.trim())">
          查看全部结果 <ArrowUpRight :size="18"/>
        </a>
      </div>
    </dialog>
  </Teleport>
</template>
