<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted, onBeforeUnmount, ref, shallowRef } from 'vue'
import { Quote, X, ArrowRight, Image } from '@lucide/vue'
import { clips, excerpt, locate, newKey, writeClip, type Clip } from '../clips'
import { play } from '../feedback'
import ClipList from './ClipList.vue'

const props=defineProps<{post:number;slug:string;title:string}>()
const root=document.getElementById('article-body')!
const rows=ref<Clip[]>([])
const list=ref<InstanceType<typeof ClipList>>()
const anchor=ref<HTMLButtonElement>()
const selected=shallowRef<Range>()
const spot=ref({left:'0px',top:'0px'})
const modal=ref<HTMLDialogElement>()
const QuoteCard=defineAsyncComponent(()=>import('./QuoteCard.vue'))
const poster=ref(false)
const draft=ref<Clip>()
const error=ref('')
const notice=ref('')
const active=computed(()=>rows.value.filter(row=>row.id===props.post))
let timer:ReturnType<typeof setTimeout>
let frame=0
let lastJump:Range|undefined
function refresh() {rows.value=clips()}
function announce(message:string) {
  notice.value=message
  clearTimeout(timer)
  timer=setTimeout(()=>{notice.value=''},4200)
}
function place() {
  frame=0
  const range=selected.value
  if (!range) return
  const rect=range.getBoundingClientRect()
  const x=Math.max(54,Math.min(innerWidth-54,(rect.left+rect.right)/2))
  let y=rect.bottom+14
  if (y+48>innerHeight) y=rect.top-54
  if (rect.bottom<0 || rect.top>innerHeight) y=-100
  spot.value={left:x+'px',top:Math.min(y,innerHeight-52)+'px'}
}
function move() {if (selected.value && !frame) frame=requestAnimationFrame(place)}
function selection() {
  if (modal.value?.open) return
  const current=document.getSelection()
  const range=current?.rangeCount && !current.isCollapsed?current.getRangeAt(0):undefined
  if (!range || range===lastJump || !root.contains(range.commonAncestorContainer) ||
      !range.toString().trim() || document.querySelector('dialog[open]')) {
    selected.value=undefined
    return
  }
  selected.value=range.cloneRange()
  move()
}
function close() {
  if ((draft.value?.memo.trim() && !confirm('放弃这条尚未保存的笔记吗？')) || list.value?.canLeave()===false) return
  draft.value=undefined
  modal.value?.close()
  void play('snap')
}
function open() {
  error.value=''
  refresh()
  if (selected.value) {
    const text=excerpt(root,selected.value)
    if (!text) {announce('请选择正文中的 1 至 600 个字符。');return}
    draft.value={...text,key:newKey(),time:Date.now(),id:props.post,title:props.title,slug:props.slug,memo:''}
    selected.value=undefined
    document.getSelection()?.removeAllRanges()
    anchor.value?.focus({preventScroll:true})
  }
  modal.value?.showModal()
  void play('open')
}
function save() {
  if (!draft.value) return
  const item=draft.value
  try {
    rows.value=writeClip({...item,memo:item.memo.trim()})
    draft.value=undefined
    modal.value?.close()
    announce('已保存到我的书架')
    void play('confirm')
  } catch {error.value='保存失败，请检查浏览器的本地存储权限和空间。'}
}
function jump(item:Clip) {
  modal.value?.close()
  const range=locate(root,item)
  if (!range) {
    announce('原文有变化，摘录仍保存在书架中。')
    return
  }
  const rect=range.getBoundingClientRect()
  const reduced=document.documentElement.dataset.motion==='reduced'||matchMedia('(prefers-reduced-motion:reduce)').matches
  window.scrollTo({top:scrollY+rect.top-innerHeight*.34,behavior:reduced?'auto':'smooth'})
  if (typeof Highlight!=='undefined' && CSS.highlights) {
    CSS.highlights.set('current-clip',new Highlight(range))
  } else {
    const current=document.getSelection()
    current?.removeAllRanges()
    lastJump=range
    current?.addRange(range)
  }
}
function visit() {
  const key=location.hash.match(/^#clip-([a-f0-9]{24})$/)?.[1]
  if (!key) return
  const item=active.value.find(row=>row.key===key)
  if (item) jump(item)
  history.replaceState(null,'',location.pathname+location.search)
}
function hide() {
  if (CSS.highlights) CSS.highlights.delete('current-clip')
}
onMounted(()=>{
  refresh()
  if (document.readyState==='complete') visit()
  else window.addEventListener('load',visit,{once:true})
  window.addEventListener('storage',refresh)
  window.addEventListener('pageshow',refresh)
  window.addEventListener('hashchange',visit)
  window.addEventListener('scroll',move,{passive:true})
  window.addEventListener('resize',move)
  document.addEventListener('selectionchange',selection)
  document.addEventListener('pointerdown',hide)
})
onBeforeUnmount(()=>{
  cancelAnimationFrame(frame)
  clearTimeout(timer)
  window.removeEventListener('load',visit)
  window.removeEventListener('storage',refresh)
  window.removeEventListener('pageshow',refresh)
  window.removeEventListener('hashchange',visit)
  window.removeEventListener('scroll',move)
  window.removeEventListener('resize',move)
  document.removeEventListener('selectionchange',selection)
  document.removeEventListener('pointerdown',hide)
  hide()
})
</script>
<template>
  <button ref="anchor" type="button" aria-haspopup="dialog" @pointerdown.prevent @click="open">
    <Quote/>{{ selected?'摘录所选':'摘录' }}<span v-if="active.length">{{ active.length }}</span>
  </button>
  <Teleport to="body">
    <button v-if="selected" :style="spot" class="save-clip" type="button" @pointerdown.prevent @click="open" aria-haspopup="dialog">
      <Quote/>摘录
    </button>
    <span role="status" v-if="notice" class="clip-status">{{ notice }}</span>
    <dialog ref="modal" class="site-dialog clipping" aria-labelledby="clip-title" @click.self="close" @cancel.prevent="close">
      <div>
        <header><h2 id="clip-title">{{ draft?'保存摘录':'本篇摘录' }}</h2>
          <button type="button" aria-label="关闭摘录" @click="close"><X/></button>
        </header>
        <form v-if="draft" @submit.prevent="save">
          <blockquote>{{ draft.quote }}</blockquote>
          <textarea v-model="draft.memo" rows="4" maxlength="1000" aria-label="添加笔记" placeholder="写下你的想法（选填）"></textarea>
          <p class="error" role="alert" v-if="error">{{ error }}</p>
          <small>仅保存在当前浏览器</small>
          <footer><button type="button" aria-haspopup="dialog" class="clip-source" @click="poster=true"><Image/>生成摘录图片</button><button class="button" data-cue="manual">保存到书架</button></footer>
        </form>
        <template v-else>
          <ClipList ref="list" :rows="active" local @updated="refresh" @jump="jump"/>
          <a href="/library#clips" class="clip-source">查看全部摘录 <ArrowRight/></a>
        </template>
      </div>
    </dialog>
  </Teleport>
  <QuoteCard v-if="draft && poster" :title="draft.title" :slug="draft.slug" :quote="draft.quote" @close="poster=false"/>
</template>
