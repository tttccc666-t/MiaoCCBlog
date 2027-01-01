<script setup lang="ts">
import { nextTick, ref, watch } from 'vue'
import { ArrowUpRight, ChevronsUpDown, ListTree, LoaderCircle, Monitor, Smartphone } from '@lucide/vue'
import { vFileCards } from '../fileCards'
import { shareUrl } from '../filetrans'
import FileCard from '../components/FileCard.vue'
import { api, dateText, state } from './state'
import { errorMessage } from '../http'
import type { Entry } from './entries'
import { linkUrl } from './entryMarkdown'

const props=defineProps<{entry:Entry;split:boolean}>()
const linked=defineModel<boolean>('linked',{required:true})
const pages=props.entry.kind==='page'
const viewport=ref<HTMLDivElement>()
const prose=ref<HTMLDivElement>()
const outline=ref<HTMLDetailsElement>()
const headings=ref<{id:string;title:string;level:string}[]>([])
const phone=ref(false)
const loading=ref(false)
const html=ref('')
const frame=ref<{position:string;alt:string}>()
const error=ref('')
const retry=ref(0)
let scrollRatio=0
function scrollTo(ratio:number) {
  scrollRatio=ratio
  const el=viewport.value
  if (el && props.split && linked.value) el.scrollTop=ratio*(el.scrollHeight-el.clientHeight)
}
function jump(id:string) {
  const target=document.getElementById(id)
  if (outline.value) outline.value.open=false
  if (target && viewport.value?.contains(target)) {
    viewport.value.scrollTop+=target.getBoundingClientRect().top-viewport.value.getBoundingClientRect().top-16
  }
}
function follow(e:MouseEvent) {
  const link=(e.target as Element)?.closest('a')
  if (!link) return
  const address=link.getAttribute('href')||''
  e.preventDefault()
  if (address.startsWith('#')) {
    try {jump(decodeURIComponent(address.slice(1)))} catch { /* incomplete anchor */ }
  } else if (linkUrl(address)) window.open(address,'_blank','noopener,noreferrer')
}
function restoreScroll() {scrollTo(scrollRatio)}
watch([()=>props.entry.body,()=>props.entry.cover,retry],([body,cover],before,cleanup)=>{
  error.value=''
  if (!body.trim() && !cover) {
    html.value=''
    headings.value=[]
    frame.value=undefined
    loading.value=false
    return
  }
  const controller=new AbortController()
  const timer=setTimeout(async()=>{
    loading.value=true
    try {
      const result=await api<{html:string;frame?:{position:string;alt:string}}>('preview',{body,cover},controller.signal)
      if (controller.signal.aborted) return
      html.value=result.html
      frame.value=result.frame
      await nextTick()
      if (controller.signal.aborted) return
      const titles=prose.value?.querySelectorAll('h1[id],h2[id],h3[id]')||[]
      headings.value=Array.from(titles,item=>({id:item.id,title:item.textContent??'',level:item.tagName}))
      if (prose.value?.querySelector('pre code[class*=language-]')) {
        void import('../syntax').then(({highlight})=>{if (!controller.signal.aborted) highlight()})
      }
      restoreScroll()
    } catch(e) {
      if (!controller.signal.aborted) error.value=errorMessage(e)
    } finally{
      if (!controller.signal.aborted) loading.value=false
    }
  },before?.length?320:0)
  cleanup(()=>{clearTimeout(timer);controller.abort()})
},{immediate:true})
defineExpose({scrollTo})
</script>
<template>
  <div class="entry-preview-pane" aria-label="正文预览" role="region">
    <div class="entry-pane-head">
      <span class="pane-title"><LoaderCircle v-if="loading" class="spin"/><i v-else></i>实时预览</span>
      <div class="actions">
        <details ref="outline" class="entry-outline" v-if="headings.length">
          <summary class="icon-btn" aria-label="预览目录" title="预览目录"><ListTree/></summary>
          <div><button v-for="item in headings" :key="item.id" :class="item.level" @click="jump(item.id)">{{ item.title }}</button></div>
        </details>
        <button v-if="split" class="icon-btn" aria-label="跟随正文滚动" title="跟随正文滚动" :aria-pressed="linked" @click="linked=!linked"><ChevronsUpDown/></button>
        <button class="icon-btn" aria-label="电脑预览" title="电脑预览" :aria-pressed="!phone" @click="phone=false"><Monitor/></button>
        <button class="icon-btn" aria-label="手机预览" title="手机预览" :aria-pressed="phone" @click="phone=true"><Smartphone/></button>
      </div>
    </div>
    <div class="entry-scroller" :class="{phone}" ref="viewport" @load.capture="restoreScroll" @click="follow">
      <div class="entry-sample">
        <p v-if="error" class="error" role="alert">无法刷新预览。{{ error }} <button class="subtle" @click="retry++">重试</button></p>
        <template v-if="pages">
          <h2 class="sample-page-title">{{ entry.title || '未命名页面' }}</h2>
          <img v-if="entry.cover" class="article-cover" :src="entry.cover" :alt="frame?.alt||''" :style="{objectPosition:frame?.position||'center'}">
        </template>
        <div class="sample-author" v-else>
          <img :src="state.logo" width="44" height="44" alt="">
          <div><strong>{{ state.config.author }}</strong>
            <span>{{ entry.published_at?dateText(entry.published_at).replaceAll('-','.'):'刚刚' }}</span>
          </div>
        </div>
        <div ref="prose" class="prose" v-html="html" v-file-cards="html"></div>
        <img v-if="!pages && entry.cover" class="sample-moment-image" :src="entry.cover" :alt="frame?.alt||'说说配图'">
        <p v-if="!entry.body && !entry.cards.length && !entry.cover" class="sample-placeholder">在编辑区输入后，这里会显示排版效果。</p>
        <div class="sample-links" v-if="pages && entry.cards.length">
          <template v-for="(card,i) in entry.cards" :key="i">
            <FileCard v-if="shareUrl(card.url)" :key="card.url" :url="shareUrl(card.url)" :label="card.title" :note="card.description"/>
            <a v-else :href="/^https?:\/\//i.test(card.url)?linkUrl(card.url)||undefined:undefined" target="_blank" rel="noreferrer">
              <img v-if="card.image" :src="card.image" alt=""><span v-else>{{ Array.from(card.title)[0]?.toUpperCase()||'?' }}</span>
              <div><strong>{{ card.title || '未命名卡片' }}</strong><p v-if="card.description">{{ card.description }}</p></div><ArrowUpRight/>
            </a>
          </template>
        </div>
      </div>
    </div>
  </div>
</template>
