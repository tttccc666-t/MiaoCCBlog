<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { Check, Copy, Download, X, ZoomIn, ZoomOut, Quote, RectangleVertical, Square, AlignLeft, QrCode } from '@lucide/vue'
import Qrcode from 'qrcode.vue'
import { palettes, renderQuote, type Palette, type Face, type Format } from '../quoteCard'
import { sample } from '../quoteScenes'
import { play } from '../feedback'

const props=defineProps<{quote:string;title:string;slug:string}>()
const emit=defineEmits<{close:[]}>()
const dialog=ref<HTMLDialogElement>()
const viewer=ref<HTMLDivElement>()
const mark=ref<HTMLDivElement>()
const palette=ref<Palette>(document.documentElement.dataset.theme==='night'?'night':
  document.documentElement.dataset.accent==='sakura'?'rose':'mint')
const face=ref<Face>('serif')
const format=ref<Format>('portrait')
const formats={portrait:{label:'竖版',icon:RectangleVertical},square:{label:'方形',icon:Square},plain:{label:'素笺',icon:AlignLeft}}
const thumbs=ref<Partial<Record<Palette,string>>>({})
const link=computed(()=>location.origin+'/post/'+encodeURIComponent(props.slug))
const qr=ref(link.value.length<=2000)
const expanded=ref(false)
const source=ref<ReturnType<typeof renderQuote>>()
const error=ref('')
const copyStatus=ref('')
const canCopy=typeof ClipboardItem!=='undefined' && !!navigator.clipboard?.write
const filename=computed(()=>props.title.replace(/[\\/:*?"<>|\u0000-\u001f]/g,'_').slice(0,64)+'-摘录.png')
let revision=0

async function paint() {
  const version=++revision
  expanded.value=false
  source.value=undefined
  error.value=''
  copyStatus.value=''
  await nextTick()
  await document.fonts.ready
  if (!dialog.value?.open || revision!==version) return
  try {
    const svg=mark.value?.querySelector('svg')||undefined
    if (qr.value && !svg) throw new Error('暂时无法生成二维码，请关闭二维码后重试。')
    source.value=renderQuote({
      quote:props.quote, title:props.title, palette:palette.value, face:face.value, format:format.value, qr:qr.value?svg:undefined,
      site:document.querySelector('.identity span')?.textContent?.trim()||location.hostname,
      author:document.querySelector<HTMLMetaElement>('meta[name=author]')?.content||location.hostname,
    })
    if (viewer.value) viewer.value.scrollTo(0,0)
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
async function copy() {
  const item=source.value
  if (!item || !canCopy) return
  try {
    const bytes=Uint8Array.from(atob(item.image.split(',')[1]),c=>c.charCodeAt(0))
    await navigator.clipboard.write([new ClipboardItem({'image/png':new Blob([bytes],{type:'image/png'})})])
    if (item===source.value) {copyStatus.value='已复制图片';void play('drop')}
  } catch {if (item===source.value) copyStatus.value='无法复制，请保存 PNG'}
}
watch([palette,qr,face,format],paint)
onMounted(()=>{
  dialog.value?.showModal()
  void paint()
  for (const key of Object.keys(palettes) as Palette[]) {
    try {thumbs.value[key]=sample(key)} catch {break}
  }
})
</script>
<template>
  <Teleport to="body">
    <dialog ref="dialog" class="site-dialog quote-card" aria-labelledby="poster-heading" @click.self="dialog?.close()" @close="play('snap');emit('close')">
      <div class="poster-layout">
        <header>
          <h2 id="poster-heading"><Quote :size="20"/>摘录图片</h2>
          <button aria-label="关闭摘录图片" @click="dialog?.close()"><X :size="21"/></button>
        </header>
        <div class="proof" :class="palette">
          <div ref="viewer" class="poster-preview">
            <button v-if="source" type="button" aria-label="放大预览" :aria-pressed="expanded" @click="zoom">
              <img :class="{expanded}" :src="source.image" :alt="'摘录与文章出处预览，'+props.quote">
            </button>
            <p v-else-if="error" class="error" role="alert">{{ error }}</p>
            <p v-else role="status" class="muted">正在排版…</p>
          </div>
          <span v-if="source" class="image-size"><component :is="expanded?ZoomOut:ZoomIn" :size="14"/>{{ source.width }} × {{ source.height }} px</span>
        </div>
        <div class="poster-settings">
          <fieldset>
            <legend>画面</legend>
            <div class="art-list">
              <button v-for="(option,key) in palettes" :key="key" :aria-pressed="palette===key" @click="palette=key">
                <i :style="{backgroundColor:option.paper,backgroundImage:thumbs[key]?'url('+thumbs[key]+')':''}"></i>
                <span>{{ option.label }}</span>
                <Check v-if="palette===key" :size="14" :stroke-width="3" aria-hidden="true"/>
              </button>
            </div>
          </fieldset>
          <fieldset>
            <legend>版式</legend>
            <div class="choices">
              <button v-for="(opt,key) in formats" :key="key" :aria-pressed="format===key" @click="format=key"><component :is="opt.icon" :size="16"/>{{ opt.label }}</button>
            </div>
          </fieldset>
          <fieldset>
            <legend>字体</legend>
            <div class="choices">
              <button class="serif" :aria-pressed="face==='serif'" @click="face='serif'">宋体</button>
              <button :aria-pressed="face==='sans'" @click="face='sans'">黑体</button>
            </div>
          </fieldset>
          <label class="qr-setting"><QrCode :size="18"/>附原文二维码<input type="checkbox" v-model="qr" :disabled="link.length>2000"></label>
          <p class="muted" v-if="link.length>2000">原文地址过长，无法加入二维码。</p>
          <div class="poster-bottom">
            <div class="save">
              <a v-if="source" class="button" :download="filename" :href="source.image" @click="play('drop')">
                <Download :size="18"/>保存 PNG
              </a>
              <button v-if="source && canCopy" class="button ghost" aria-label="复制图片" title="复制图片" data-cue="manual" @click="copy">
                <Check v-if="copyStatus==='已复制图片'" :size="18"/><Copy v-else :size="18"/>
              </button>
            </div>
            <p role="status" class="muted">{{ copyStatus||'在本机生成，不含私人笔记。' }}</p>
          </div>
        </div>
        <div hidden ref="mark" aria-hidden="true"><Qrcode v-if="qr" :value="link" render-as="svg" level="M" :margin="4"/></div>
      </div>
    </dialog>
  </Teleport>
</template>
<style scoped>
.site-dialog.quote-card {width:min(920px,94vw);inset:0;max-height:92dvh;overflow:auto;margin:auto;overscroll-behavior:contain;border:0;border-radius:22px}
.poster-layout {display:grid;grid-template-columns:minmax(0,1fr) 335px;grid-template-rows:auto 1fr;grid-template-areas:"proof heading" "proof options"}
header {grid-area:heading;display:flex;align-items:center;justify-content:space-between;gap:10px;margin:19px 24px 0;padding-bottom:14px;border-bottom:1px solid var(--line)}
header button {display:grid;place-items:center;width:36px;height:36px;border-radius:50%;background:var(--soft);color:var(--muted)}
header button:hover {color:var(--ink)}
header h2 {display:flex;align-items:center;gap:10px;font:700 20px/1.2 var(--sans)}
header h2 svg {color:var(--accent);fill:var(--wash)}
.proof {
  grid-area:proof;min-width:0;display:flex;flex-direction:column;justify-content:center;
  --tint:#169fa1;background:radial-gradient(circle at 1px 1px,color-mix(in srgb,var(--muted) 13%,transparent) 1px,transparent 1px) 0 0/18px 18px,
    linear-gradient(135deg,color-mix(in srgb,var(--tint) 11%,var(--soft)),var(--soft) 70%)
}
.proof.rose {--tint:#e97ca5}
.proof.night {--tint:#5b6ed0}
.poster-preview {display:flex;min-width:0;overflow:auto;max-height:min(76dvh,690px);min-height:300px;padding:32px;text-align:center;overscroll-behavior:contain}
.poster-preview button {display:block;flex:none;margin:auto;max-width:100%;cursor:zoom-in}
.poster-preview button[aria-pressed=true] {cursor:zoom-out;max-width:none;width:min(200%,1080px)}
.poster-preview p {margin:auto;max-width:26ch;line-height:1.8}
.poster-preview img {max-height:min(66dvh,610px);display:block;border-radius:3px;box-shadow:0 18px 36px -12px #1426413b,0 2px 6px #1426411f}
.poster-preview img.expanded {max-height:none;width:100%}
.image-size {display:flex;align-items:center;justify-content:center;gap:7px;color:var(--muted);font:12px/1.5 var(--mono);padding-bottom:16px}
.poster-settings {grid-area:options;display:flex;flex-direction:column;gap:22px;min-width:0;padding:22px 24px 24px;font-size:14px}
.poster-settings fieldset {margin:0;padding:0;min-width:0;border:0}
.poster-settings legend {padding:0;margin-bottom:9px;font-weight:650}
.art-list,.choices,.save {display:flex;gap:8px}
.art-list button,.choices button {min-height:40px;flex:1;min-width:0;border:1px solid var(--line);border-radius:10px;font-weight:550;transition:background .18s,border-color .18s}
.art-list button {position:relative;padding:5px 5px 7px}
.art-list button i {display:block;aspect-ratio:2/1;border-radius:6px;margin-bottom:5px;background-size:cover;background-position:center}
.art-list button svg {position:absolute;top:9px;right:9px;border-radius:50%;padding:2px;width:17px;height:17px;background:var(--paper);color:var(--accent)}
.choices button,.qr-setting {display:flex;align-items:center;justify-content:center;gap:6px}
.choices .serif {font-family:"Songti SC","Noto Serif CJK SC","SimSun",serif}
.poster-settings fieldset button:hover {border-color:var(--accent)}
.poster-settings button[aria-pressed=true] {border-color:var(--accent);color:var(--accent);background:color-mix(in srgb,var(--wash) 58%,var(--paper))}
.qr-setting {justify-content:flex-start;gap:9px;cursor:pointer;min-height:32px}
.qr-setting input {margin:0 0 0 auto;width:19px;height:19px;accent-color:var(--accent);cursor:pointer}
.poster-settings p {font-size:13px;text-align:center;line-height:1.5}
.poster-bottom {margin-top:auto}
.save {margin-bottom:10px}
.save a {flex:1;font-size:16px;min-height:46px}
.save button {padding-inline:13px;border-color:var(--line)}
@media(max-width:760px) {
  .site-dialog.quote-card {max-width:480px;max-height:94dvh;width:94vw;border-radius:16px}
  .poster-layout {display:flex;flex-direction:column}
  header {margin:0 16px;padding:8px 0;border:0}
  header h2 {font-size:17px}
  .proof {position:relative}
  .poster-preview {padding:12px 16px 7px;min-height:160px;max-height:41dvh}
  .poster-preview img {max-height:35dvh}
  .image-size {padding:0 0 5px;font-size:10px}
  .poster-settings {display:grid;gap:11px;padding:12px 16px 14px}
  .poster-settings fieldset {display:flex;align-items:center;gap:14px}
  .poster-settings legend {float:left;min-width:30px;margin:0}
  .poster-settings fieldset>div {flex:1;gap:6px}
  .art-list button {padding:3px;line-height:1.5;font-size:13px}
  .art-list button i {margin:0 0 2px;aspect-ratio:2.65}
  .art-list button svg {top:6px;right:6px;width:14px;height:14px}
  .choices button {min-height:36px;font-size:13px}
  .qr-setting {min-height:30px}
  .save {margin-bottom:6px}
  .save a {min-height:42px}
  .poster-settings p {font-size:12px}
}
@media(max-width:365px) {
  .poster-settings {gap:8px;padding:10px}
  .poster-settings fieldset {gap:8px}
  .choices button {gap:3px}
  .choices button svg {display:none}
}
</style>
