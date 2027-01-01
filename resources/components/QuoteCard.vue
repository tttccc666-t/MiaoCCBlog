<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { Check, Download, X } from '@lucide/vue'
import Qrcode from 'qrcode.vue'
import { palettes, renderQuote, type Palette } from '../quoteCard'
import { play } from '../feedback'

const props=defineProps<{quote:string;title:string;slug:string}>()
const emit=defineEmits<{close:[]}>()
const dialog=ref<HTMLDialogElement>()
const viewer=ref<HTMLDivElement>()
const mark=ref<HTMLDivElement>()
const palette=ref<Palette>(document.documentElement.dataset.theme==='night'?'night':
  document.documentElement.dataset.accent==='sakura'?'rose':'mint')
const link=computed(()=>location.origin+'/post/'+encodeURIComponent(props.slug))
const qr=ref(link.value.length<=2000)
const expanded=ref(false)
const source=ref<ReturnType<typeof renderQuote>>()
const error=ref('')
const filename=computed(()=>props.title.replace(/[\\/:*?"<>|\u0000-\u001f]/g,'_').slice(0,64)+'-摘录.png')

async function paint() {
  expanded.value=false
  source.value=undefined
  error.value=''
  await nextTick()
  await document.fonts.ready
  if (!dialog.value?.open) return
  try {
    const svg=mark.value?.querySelector('svg')||undefined
    if (qr.value && !svg) throw new Error('暂时无法生成二维码，请关闭二维码后重试。')
    source.value=renderQuote({
      quote:props.quote, title:props.title, palette:palette.value, qr:qr.value?svg:undefined,
      site:document.querySelector('.identity span')?.textContent?.trim()||location.hostname,
      author:document.querySelector<HTMLMetaElement>('meta[name=author]')?.content||location.hostname,
    })
  } catch(e) {error.value=e instanceof Error?e.message:'生成图片失败，请重试。'}
}
async function zoom(event:MouseEvent) {
  const frame=viewer.value
  const button=event.currentTarget as HTMLButtonElement
  if (!frame) return
  const box=button.getBoundingClientRect()
  const x=event.detail?(event.clientX-box.left)/box.width:.5
  const y=event.detail?(event.clientY-box.top)/box.height:0
  expanded.value=!expanded.value
  await nextTick()
  frame.scrollLeft=expanded.value?button.offsetWidth*x-frame.clientWidth/2:0
  frame.scrollTop=expanded.value?button.offsetHeight*y-frame.clientHeight/2:0
}
watch([palette,qr],paint)
onMounted(()=>{dialog.value?.showModal();void paint()})
</script>
<template>
  <Teleport to="body">
    <dialog ref="dialog" class="site-dialog quote-card" aria-labelledby="poster-heading" @click.self="dialog?.close()" @close="emit('close')">
      <div>
        <header><h2 id="poster-heading">摘录图片</h2><button aria-label="关闭摘录图片" @click="dialog?.close()"><X/></button></header>
        <div class="poster-layout">
          <div ref="viewer" class="poster-preview">
            <button v-if="source" type="button" aria-label="放大预览" :aria-pressed="expanded" @click="zoom">
              <img :class="{expanded}" :src="source.image" alt="摘录与文章出处预览">
            </button>
            <p v-else-if="error" class="error" role="alert">{{ error }}</p>
            <p v-else role="status" class="muted">正在排版…</p>
          </div>
          <div class="poster-settings">
            <div role="group" aria-label="图片配色">
              <button v-for="(option,key) in palettes" :key="key" :aria-pressed="palette===key" @click="palette=key">
                <i :style="{background:'linear-gradient(135deg,'+option.paper+','+option.glow+')'}"></i>
                {{ option.label }}<Check v-if="palette===key" :size="17"/>
              </button>
            </div>
            <label><input type="checkbox" v-model="qr" :disabled="link.length>2000">附原文二维码</label>
            <p class="muted" v-if="link.length>2000">原文地址过长，无法加入二维码。</p>
            <p class="muted">图片在本机生成，不含私人笔记。可点图放大，或长按图片保存。</p>
            <a v-if="source" class="button" :download="filename" :href="source.image" @click="play('drop')">
              <Download :size="18"/>保存 PNG
            </a>
            <small v-if="source">{{ source.width }} × {{ source.height }} px</small>
          </div>
        </div>
        <div hidden ref="mark" aria-hidden="true"><Qrcode v-if="qr" :value="link" render-as="svg" level="M" :margin="4"/></div>
      </div>
    </dialog>
  </Teleport>
</template>
<style scoped>
.site-dialog.quote-card {width:min(760px,94vw);inset:0;max-height:92dvh;overflow:auto;margin:auto;overscroll-behavior:contain}
.quote-card>div {padding:18px 24px 24px}
header {display:flex;align-items:center;justify-content:space-between;margin-bottom:16px}
header button {width:38px;height:38px}
header h2 {font-size:21px}
.poster-layout {display:grid;grid-template-columns:minmax(0,1fr) 222px;align-items:start;gap:24px}
.poster-preview {border-radius:12px;background:var(--soft);padding:14px;text-align:center;max-height:68dvh;overflow:auto;min-height:200px}
.poster-preview button {max-width:100%;cursor:zoom-in;display:block;margin:auto}
.poster-preview button[aria-pressed=true] {cursor:zoom-out;max-width:none;width:min(200%,840px)}
.poster-preview img {max-height:60dvh;display:block;border-radius:5px;box-shadow:0 5px 14px #14264110}
.poster-preview img.expanded {max-height:none;width:100%}
.poster-settings {display:grid;gap:18px}
.poster-settings>div {display:grid;gap:8px}
.poster-settings button,.poster-settings label {display:flex;align-items:center;gap:10px;min-height:44px;cursor:pointer}
.poster-settings button {padding:6px 10px;font-weight:600;border-radius:9px;border:1px solid var(--line)}
.poster-settings button[aria-pressed=true] {border-color:var(--accent);color:var(--accent);background:var(--wash)}
.poster-settings i {border-radius:50%;height:23px;width:23px;border:1px solid #67748133}
.poster-settings button svg {margin-left:auto}
.poster-settings input {width:18px;height:18px;accent-color:var(--accent);padding:0}
.poster-settings p {font-size:14px;line-height:1.7}
.poster-settings small {text-align:center;font:13px var(--mono);color:var(--muted);margin-top:-8px}
@media(max-width:640px){
  .quote-card>div {padding:10px 14px 16px}
  .poster-layout {grid-template-columns:minmax(0,1fr);gap:12px}
  header {margin-bottom:10px}
  .poster-settings {gap:8px}
  .poster-settings>div {grid-template-columns:repeat(3,minmax(0,1fr));gap:7px}
  .poster-settings button {padding:4px;justify-content:center;gap:6px;font-size:14px}
  .poster-settings button svg {display:none}
  .poster-settings small {margin-top:0}
  .poster-preview {max-height:48dvh;padding:8px;min-height:0}
  .poster-preview img {max-height:39dvh}
}
</style>
