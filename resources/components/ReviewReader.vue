<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { BookOpen, Clock3, LockKeyhole } from '@lucide/vue'
import { request, RequestError } from '../http'

interface Reading {
  title:string; html:string; cover:string; alt:string; position:string; minutes:number; now:number; expires_at:number
}
const props=defineProps<{takeKey:()=>string}>()
const article=ref<Reading>()
const error=ref('')
const loading=ref(true)
const until=computed(()=>article.value?new Date(article.value.expires_at*1000).toLocaleString('zh-CN',
  {month:'numeric',day:'numeric',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}):'')
const controller=new AbortController()
let timer:number|undefined
let deadline=0
function close() {
  controller.abort()
  clearTimeout(timer)
  article.value=undefined
  loading.value=false
  error.value='本次试读已结束。需要继续时，请使用作者提供的有效链接。'
}
function recheck() {
  if (deadline && Date.now()>=deadline) close()
}
async function start() {
  const key=props.takeKey()
  if (!/^[a-f0-9]{64}$/.test(key)) {
    loading.value=false
    error.value='请打开作者发来的完整试读链接。刷新或退出后需重新打开原链接。'
    return
  }
  try {
    const data=await request<Reading>('/api/review',{key},undefined,controller.signal)
    if (controller.signal.aborted) return
    const remaining=(data.expires_at-data.now)*1000
    if (remaining<=0) return close()
    deadline=Date.now()+remaining
    timer=window.setTimeout(close,remaining)
    article.value=data
    await nextTick()
    if (document.querySelector('.trial-copy .prose pre code[class*=language-]')) {
      void import('../syntax').then(({highlight})=>highlight()).catch(()=>{})
    }
  } catch (e) {
    if (controller.signal.aborted) return
    error.value=e instanceof RequestError && e.status===404
      ? '链接已失效。文章可能已更新、正式发布，或作者撤销了试读。'
      : '暂时无法读取试读内容，请稍后从原链接重试。'
  } finally {loading.value=false}
}
onMounted(()=>{
  window.addEventListener('pagehide',close)
  document.addEventListener('visibilitychange',recheck)
  void start()
})
onBeforeUnmount(()=>{
  clearTimeout(timer)
  controller.abort()
  window.removeEventListener('pagehide',close)
  document.removeEventListener('visibilitychange',recheck)
})
</script>
<template>
  <article v-if="article" class="post trial-copy">
    <div class="trial-status"><strong><BookOpen/>限时试读</strong><span><Clock3/>{{ until }} 到期</span></div>
    <h1>{{ article.title }}</h1>
    <p class="muted hint">约 {{ article.minutes }} 分钟阅读 · 内容尚未公开，请勿转发</p>
    <img v-if="article.cover" class="article-cover" :src="article.cover" :alt="article.alt" :style="{objectPosition:article.position}">
    <div class="prose" v-html="article.html"></div>
    <p class="muted ending">试读结束 · 刷新页面后需重新打开原链接</p>
  </article>
  <section v-else class="trial-closed" role="status">
    <LockKeyhole aria-hidden="true"/>
    <h1>{{ loading?'正在验证试读链接':'无法继续试读' }}</h1>
    <p class="muted" v-if="error">{{ error }}</p>
    <a class="button" v-if="error" href="/">返回首页</a>
  </section>
</template>
<style scoped>
.trial-status,.trial-status strong,.trial-status span {display:flex;align-items:center;gap:8px}
.trial-status {background:var(--soft);border-left:4px solid var(--aqua);padding:12px 16px;justify-content:space-between;
  flex-wrap:wrap;border-radius:0 12px 12px 0;color:var(--accent)}
.trial-status svg {width:1.2em;height:1.2em}
.trial-status span {font:14px/1.65 var(--text);color:var(--copy)}
.trial-copy h1 {overflow-wrap:anywhere}
.hint,.ending {font-size:14px}
.hint {margin-bottom:28px}
.ending {border-top:1px solid var(--line);margin-top:32px;padding:20px 0;text-align:center}
.trial-closed {text-align:center;padding:clamp(48px,12vh,120px) 0}
.trial-closed>svg {width:38px;height:38px;stroke-width:1.5;color:var(--accent)}
.trial-closed h1 {font-size:clamp(22px,3vw,30px);margin-top:14px}
.trial-closed p {margin:8px auto 24px;max-width:26em}
@media(max-width:420px){.trial-status {padding:9px 12px;gap:6px;font-size:15px}.trial-status span {font-size:13px}}
</style>
