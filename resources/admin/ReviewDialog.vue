<script setup lang="ts">
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref } from 'vue'
import { Check, Copy, ExternalLink, Link2, QrCode, X } from '@lucide/vue'
import { api, dateText, type Post } from './state'
import { errorMessage } from '../http'

const Qr=defineAsyncComponent(()=>import('qrcode.vue'))
interface Grant {id:number;post_id:number;revision:number;title:string;expires_at:number}
const props=defineProps<{post?:Post;modified?:boolean}>()
const emit=defineEmits<{close:[]}>()
const rows=ref<Grant[]>([])
const active=computed(()=>rows.value.find(row=>row.post_id===props.post?.id))
const modal=ref<HTMLDialogElement>()
const output=ref<HTMLInputElement>()
const hours=ref(24)
const url=ref('')
const busy=ref(false)
const loaded=ref(false)
const showQr=ref(false)
const error=ref('')
const message=ref('')
const copied=ref(false)
let clockOffset=0
const canCreate=computed(()=>!!props.post?.id && !props.modified && !!props.post.body.trim())
const options=[{hours:1,name:'1 小时'},{hours:24,name:'24 小时'},{hours:168,name:'7 天'}]
let timer:number
let alive=true
function hide() {
  url.value=''
  copied.value=showQr.value=false
}
async function load() {
  busy.value=true
  message.value=error.value=''
  hide()
  try {
    const {items,now}=await api<{items:Grant[];now:number}>('reviews')
    clockOffset=now-Date.now()/1000
    rows.value=items
    loaded.value=true
  } catch (e) {error.value=errorMessage(e)}
  finally {busy.value=false}
}
async function create() {
  const post=props.post
  if (!post || !canCreate.value || busy.value) return
  if (active.value && !confirm('重新生成会立即作废原试读链接。确定继续吗？')) return
  error.value=message.value=''
  busy.value=true
  try {
    const {path,now,...row}=await api<Grant&{path:string;now:number}>('review-create',{
      post:post.id,revision:post.revision,previous:active.value?.id||0,hours:hours.value,
    })
    if (!alive) return
    clockOffset=now-Date.now()/1000
    hide()
    rows.value=[row,...rows.value.filter(item=>item.post_id!==row.post_id)]
    url.value=location.origin+path
    message.value='试读链接已生成，关闭窗口后无法再次查看原链接。'
  } catch (e) {
    hide()
    error.value=errorMessage(e)
    loaded.value=false
  } finally {busy.value=false}
}
async function revoke(item:Grant) {
  if (busy.value || !confirm('撤销「'+item.title+'」的试读链接？已打开的内容无法收回。')) return
  error.value=message.value=''
  busy.value=true
  try {
    await api('review-revoke',{id:item.id,post:item.post_id})
    rows.value=rows.value.filter(row=>row.id!==item.id)
    hide()
    message.value='已撤销试读链接。'
  } catch (e) {error.value=errorMessage(e)}
  finally {busy.value=false}
}
async function copy() {
  try {
    await navigator.clipboard.writeText(url.value)
    copied.value=true
    message.value='链接已复制，请仅发给信任的人。'
  } catch {
    output.value?.select()
    message.value='链接已选中，请手动复制。'
  }
}
function close() {
  if (!busy.value) modal.value?.close()
}
onMounted(()=>{
  modal.value?.showModal()
  void load()
  timer=window.setInterval(()=>{
    const now=Date.now()/1000+clockOffset
    if (active.value && active.value.expires_at<=now) {
      hide()
      message.value='试读链接已到期。'
    }
    if (rows.value.some(row=>row.expires_at<=now)) rows.value=rows.value.filter(row=>row.expires_at>now)
  },1000)
})
onBeforeUnmount(()=>{alive=false;hide();clearInterval(timer)})
</script>
<template>
  <Teleport to="body">
    <dialog class="studio-modal review-dialog" ref="modal" aria-labelledby="review-title" @close="emit('close')"
      @cancel="busy && loaded && $event.preventDefault()" @click.self="close">
      <div>
        <header class="between modal-heading">
          <h2 id="review-title"><Link2/>{{ post?'分享试读':'试读链接' }}</h2>
          <button type="button" class="icon-btn" aria-label="关闭试读窗口" :disabled="busy&&loaded" @click="modal?.close()"><X/></button>
        </header>
        <p v-if="!loaded&&busy" class="muted">正在读取链接…</p>
        <div v-else-if="loaded&&post" class="stack">
          <strong class="review-title">{{ post.title||'未命名文章' }}</strong>
          <div v-if="active" class="between grant">
            <span>当前链接有效至 {{ dateText(active.expires_at) }}（北京时间）</span>
            <button class="subtle error" :disabled="busy" @click="revoke(active)">撤销链接</button>
          </div>
          <p v-if="!canCreate" class="muted">请先填写正文并保存文章。试读只展示已保存的版本。</p>
          <template v-else>
            <p class="muted">持有链接的人可以阅读当前版本。重新保存、发布或删除文章后，链接自动失效。试读时隐藏站外图片。</p>
            <div class="review-choices" role="group" aria-label="试读有效期">
              <button v-for="opt in options" :key="opt.hours" :aria-pressed="opt.hours===hours"
                :disabled="busy" @click="hours=opt.hours">{{ opt.name }}</button>
            </div>
            <p v-if="post.status==='published'" class="muted">若定时发布早于所选期限，链接将在正式发布时失效。</p>
            <button class="button" :disabled="busy" @click="create"><Link2/>{{ active?'重新生成链接':'生成试读链接' }}</button>
          </template>
          <template v-if="url">
            <input ref="output" :value="url" readonly aria-label="试读网址" autocomplete="off" @focus="output?.select()">
            <div class="actions">
              <button class="button ghost" @click="copy" :disabled="busy"><Check v-if="copied"/><Copy v-else/>{{ copied?'已复制':'复制链接' }}</button>
              <button class="subtle" :aria-expanded="showQr" @click="showQr=!showQr"><QrCode/> 二维码</button>
              <a class="subtle" :href="url" target="_blank" rel="noreferrer"><ExternalLink/> 查看试读</a>
            </div>
            <div v-if="showQr" class="entry-qr"><Qr :value="url" render-as="svg" :size="224" :margin="4" level="M" aria-label="试读二维码"/></div>
          </template>
        </div>
        <template v-else-if="loaded">
          <p v-if="rows.length" class="muted">重新保存或公开文章后，对应链接失效。以下为北京时间。</p>
          <p v-else class="muted">没有生效中的链接。打开已保存的草稿或定时文章，点「分享试读」即可创建。</p>
          <div v-for="item in rows" :key="item.id" class="between grant">
            <div><strong>{{ item.title }}</strong><p class="muted">{{ dateText(item.expires_at) }} 到期</p></div>
            <button class="subtle error" :disabled="busy" :aria-label="'撤销链接 · '+item.title" @click="revoke(item)">撤销链接</button>
          </div>
        </template>
        <p v-if="error" class="error notice-line" role="alert">{{ error }} <button class="subtle" @click="load">重新读取</button></p>
        <p v-else-if="message" class="muted notice-line" role="status">{{ message }}</p>
      </div>
    </dialog>
  </Teleport>
</template>
<style scoped>
.review-dialog {width:min(520px,94vw)}
.review-title,.grant {overflow-wrap:anywhere}
.grant {padding:12px 0;border-bottom:1px solid var(--line);font-size:14px}
.grant button {white-space:nowrap}
.review-choices {display:flex;padding:4px;background:var(--soft);border-radius:10px;gap:4px}
.review-choices button {flex:1;min-height:38px;border-radius:7px}
.review-choices button[aria-pressed=true] {background:var(--paper);color:var(--accent);font-weight:650;box-shadow:0 1px 4px #10232b20}
.actions {flex-wrap:wrap;justify-content:space-between}
.notice-line {margin-top:14px}
.review-dialog input {font:14px/1.5 var(--mono)}
.review-dialog .entry-qr {background:#fff;padding:8px;max-width:210px;border-radius:8px;margin:0 auto}
@media print {.review-dialog {display:none!important}}
</style>
