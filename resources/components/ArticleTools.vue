<script setup lang="ts">
import { defineAsyncComponent, onMounted, onBeforeUnmount, ref, computed } from 'vue'
import { Check, Heart, Link2, Bookmark, QrCode, X, Printer, ArrowUp, TextCursor, Minus, Plus, Maximize, Minimize } from '@lucide/vue'
import { errorMessage, request } from '../http'
import { play } from '../feedback'
import Clippings from './Clippings.vue'
import ReadingIndex from './ReadingIndex.vue'
import { books, updateBook, removeBook, tracking } from '../shelf'
const Qrcode = defineAsyncComponent(() => import('qrcode.vue'))
const props = defineProps<{post: number; slug: string; category: string}>()
type Likes = {count: number; liked: boolean}
const likes = ref<Likes>({count:0, liked:false})
const busy = ref(false)
const copied = ref(false)
const error = ref('')
const saveError = ref('')
const progress = ref(0)
const article = document.getElementById('article-body')!
const title = document.querySelector('.post>h1')?.textContent || document.title
const link = document.querySelector<HTMLLinkElement>('link[rel=canonical]')?.href || location.href
const saved = ref(books('saved').some(book => book.id === props.post))
const resume = ref(books('recent').find(book => book.id === props.post)?.progress || 0)
const offerResume = computed(() => resume.value >= 5 && resume.value < 98 && progress.value < 0.04 && !location.hash)
const qr = ref<HTMLDialogElement>()
const opened = ref(false)
const settings = ref<HTMLDetailsElement>()
const size = ref(0)
const spacing = ref(0)
const focus = ref(false)
const lines = ['默认','紧凑','舒展']
const lineHeights = ['', '1.65', '2.25']
const scrollToY = (top: number) => window.scrollTo({top, behavior: document.documentElement.dataset.motion==='reduced' || matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'})
const book = () => ({id:props.post,slug:props.slug,category:props.category,title,progress:Math.round(progress.value*100),time:Date.now()})
let timer: ReturnType<typeof setTimeout>
let moved = false
let initial = true
async function like(toggle = true) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    likes.value = toggle ? await request<Likes>('/api/likes', {post:props.post}) : await request<Likes>('/api/likes?post=' + props.post)
    if (toggle) void play(likes.value.liked?'shimmer':'snap')
  } catch (e) { error.value = errorMessage(e) }
  finally { busy.value = false }
}
async function share() {
  try {
    await navigator.clipboard.writeText(link)
    copied.value = true
    void play('drop')
    setTimeout(() => copied.value = false, 2400)
  } catch { window.prompt('复制此文章链接', link) }
}
function bookmark() {
  saveError.value = ''
  try {
    if (saved.value) removeBook('saved',props.post)
    else updateBook('saved',book())
    saved.value = !saved.value
    void play(saved.value?'shimmer':'snap')
  } catch { saveError.value = '无法访问本地存储，收藏未更新。' }
}
function updatePrefs(delta?: number, space = spacing.value) {
  if (delta === 0) size.value = 0
  else if (delta) size.value = Math.min(26, Math.max(14, (size.value || Math.round(parseFloat(getComputedStyle(article).fontSize))) + delta))
  spacing.value = space
  article.style.fontSize = size.value ? size.value+'px' : ''
  article.style.lineHeight = lineHeights[space]
  try { localStorage.setItem('miaocc-type',JSON.stringify([size.value,spacing.value])) } catch { /* keep options for this visit */ }
  read()
}
function toggleFocus() {
  void play('sweep')
  focus.value = !focus.value
  document.body.classList.toggle('reading-focus',focus.value)
  if (settings.value) settings.value.open = false
  read()
}
function leave(event: KeyboardEvent) {
  if (event.key !== 'Escape' || document.querySelector('dialog[open]')) return
  if (settings.value?.open) settings.value.open = false
  else if (focus.value) toggleFocus()
}
function dismiss(event: MouseEvent) {
  if (settings.value && !settings.value.contains(event.target as Node)) settings.value.open = false
}
function printPage() {
  if (settings.value) settings.value.open = false
  window.print()
}
function range() {
  return Math.max(0, scrollY + article.getBoundingClientRect().bottom - innerHeight)
}
function read() {
  const distance = range()
  progress.value = distance ? Math.min(1, Math.max(0, scrollY / distance)) : 1
}
function store() {
  clearTimeout(timer)
  if (!tracking()) return
  try {
    const item = book()
    if (!moved && resume.value && !item.progress) item.progress = resume.value
    updateBook('recent',item)
  } catch { /* Reading is always available without local storage. */ }
}
function scroll() {
  read()
  if (initial) return
  moved = true
  resume.value = 0
  clearTimeout(timer)
  timer = setTimeout(store,600)
}
function continueReading() {
  scrollToY(range() * resume.value/100)
  resume.value = 0
}
function load() {
  read()
  if (location.hash === '#resume' && resume.value) {
    continueReading()
    history.replaceState(null,'',location.pathname + location.search)
  }
  initial = false
  store()
}
function sync() {
  saved.value = books('saved').some(book => book.id === props.post)
}
onMounted(() => {
  like(false)
  try {
    const [font,gap] = JSON.parse(localStorage.getItem('miaocc-type') || '[0,0]')
    if (Number.isInteger(font) && font >= 14 && font <= 26) size.value = font
    if ([0,1,2].includes(gap)) spacing.value = gap
  } catch { /* use defaults */ }
  updatePrefs()
  if (document.readyState === 'complete') load()
  else window.addEventListener('load',load,{once:true})
  document.addEventListener('click',dismiss)
  document.addEventListener('keydown',leave)
  window.addEventListener('storage',sync)
  window.addEventListener('pageshow',sync)
  window.addEventListener('scroll',scroll,{passive:true})
  window.addEventListener('resize',read)
  window.addEventListener('pagehide',store)
})
onBeforeUnmount(() => {
  clearTimeout(timer)
  window.removeEventListener('scroll',scroll)
  window.removeEventListener('load',load)
  window.removeEventListener('storage',sync)
  window.removeEventListener('pageshow',sync)
  window.removeEventListener('pagehide',store)
  window.removeEventListener('resize',read)
  document.removeEventListener('keydown',leave)
  document.removeEventListener('click',dismiss)
})
</script>
<template>
  <ReadingIndex :progress="progress"/>
  <Teleport to="#reading-controls">
    <button :aria-pressed="saved" @click="bookmark"><Bookmark :fill="saved ? 'currentColor':'none'"/>{{ saved ? '已收藏':'收藏' }}</button>
    <Clippings :post="post" :slug="slug" :title="title"/>
    <details ref="settings" class="read-settings">
      <summary><TextCursor/>排版</summary>
      <div>
        <div class="font-options">
          字号 <button aria-label="减小字号" @click="updatePrefs(-2)"><Minus/></button><strong>{{ size || '默认' }}</strong>
          <button aria-label="增大字号" @click="updatePrefs(2)"><Plus/></button>
        </div>
        <div class="font-options">
          行距 <button v-for="(label,index) in lines" :key="label" :aria-pressed="spacing===index" @click="updatePrefs(undefined,index)">{{ label }}</button>
        </div>
        <div class="font-options">
          <button @click="toggleFocus"><Minimize v-if="focus"/><Maximize v-else/>{{ focus?'退出专注':'专注' }}</button>
          <button @click="printPage"><Printer/>打印</button><button @click="updatePrefs(0,0)">重置</button>
        </div>
      </div>
    </details>
    <button v-if="offerResume" class="resume" @click="continueReading">继续 {{ resume }}%</button>
    <span class="error" role="alert" v-if="saveError">{{ saveError }}</span>
  </Teleport>
  <button :aria-pressed="likes.liked" data-cue="manual" :disabled="busy" :title="likes.liked ? '取消喜欢' : '喜欢'" @click="like()">
    <Heart :fill="likes.liked ? 'currentColor' : 'none'"/>喜欢 {{ likes.count }}
  </button>
  <button data-cue="manual" @click="share"><Check v-if="copied"/><Link2 v-else/>{{ copied ? '已复制' : '复制链接' }}</button>
  <button aria-haspopup="dialog" @click="opened=true; qr?.showModal()"><QrCode/>二维码</button>
  <span v-if="error" role="alert" class="error">{{ error }}</span>
  <Teleport to="body">
    <div class="progress-line" aria-hidden="true" :style="{transform:'scaleX('+progress+')'}"/>
    <button v-if="focus" class="end-focus" @click="toggleFocus"><Minimize/>退出专注</button>
    <button v-if="progress > .15 && range()>600" class="return-top" :style="{'--read':(progress*100)+'%'}" aria-label="回到顶部" @click="scrollToY(0)"><ArrowUp/></button>
    <dialog class="site-dialog qr" aria-label="分享文章" ref="qr" @click.self="qr?.close()" @close="play('snap')">
      <div>
        <button aria-label="关闭二维码" @click="qr?.close()"><X/></button>
        <h2>扫码阅读</h2>
        <Qrcode v-if="opened" :value="link" render-as="svg" :size="212" :margin="4" level="M"/>
        <p>{{ title }}</p>
      </div>
    </dialog>
  </Teleport>
</template>
