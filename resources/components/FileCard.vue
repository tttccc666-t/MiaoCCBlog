<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import { ArrowUpRight, UploadCloud, DownloadCloud, LockKeyhole, Files, Paperclip, Copy, Check, Pin, RefreshCw, Clock3, CircleAlert } from '@lucide/vue'
import { play } from '../feedback'
import { inspectFile, fileSize, type Preview } from '../filetrans'

const props=defineProps<{url:string; label?:string; note?:string; pinned?:boolean}>()
const info=shallowRef<Preview>({state:'loading'})
const copy=ref('')
const status={
  loading:'正在读取分享信息…', ready:'', locked:'需要访问码', offline:'暂时无法读取预览',
  full:'收集名额已满', empty:'等待上传文件', limited:'下载次数已用完', manual:'在 FileTrans 中查看',
  missing:'链接不存在或已删除', expired:'链接已过期', paused:'链接已暂停',
}
const label=computed(()=>props.label || (info.value.kind && info.value.title) || 'FileTrans 分享')
const kind=computed(()=>info.value.kind)
const details=computed(()=>props.note || (info.value.kind && info.value.description)
  || (info.value.state==='locked'?'在 FileTrans 输入访问码后即可查看分享内容。':''))
const icon=computed(()=>kind.value==='publish'?DownloadCloud:kind.value==='collect'?UploadCloud:
  info.value.state==='locked'?LockKeyhole:unavailable.value?CircleAlert:Files)
const unavailable=computed(()=>['expired','paused','missing','limited','full'].includes(info.value.state))
const action=computed(()=>info.value.state!=='ready'?'查看链接':kind.value==='publish'?'下载文件':'提交文件')
const date=computed(()=>{
  const current=info.value
  if (!current.kind || !current.expires_at) return ''
  return new Date(current.expires_at*1000).toLocaleString('zh-CN',{year:'numeric',month:'short',day:'numeric',hour:'2-digit',minute:'2-digit',hour12:false})
})
let run=0, timer=0, copied=0
function checkExpiry() {
  clearTimeout(timer)
  const value=info.value
  if (!value.kind || !value.expires_at) return
  const ms=value.expires_at*1000-Date.now()
  if (ms<=0) info.value={state:'expired'}
  else timer=window.setTimeout(checkExpiry,Math.min(ms,2147483647))
}
async function refresh() {
  const n=++run
  info.value={state:'loading'}
  copy.value=''
  const result=await inspectFile(props.url)
  if (run!==n) return
  info.value=result
  checkExpiry()
}
async function copyLink() {
  try {await navigator.clipboard.writeText(props.url);copy.value='已复制';void play('drop')}
  catch {copy.value='请长按链接复制'}
  clearTimeout(copied)
  copied=window.setTimeout(()=>copy.value='',2400)
}
function returned(e:PageTransitionEvent) {if (e.persisted) refresh()}
onMounted(()=>window.addEventListener('pageshow',returned))
watch(()=>props.url,refresh,{immediate:true})
onBeforeUnmount(()=>{
  ++run
  clearTimeout(timer)
  clearTimeout(copied)
  window.removeEventListener('pageshow',returned)
})
</script>
<template>
  <span class="ft-card" :data-kind="kind" :class="{unavailable}" :aria-busy="info.state==='loading'">
    <span class="ft-header">
      <span class="ft-symbol"><component :is="icon" aria-hidden="true"/></span>
      <span class="ft-identity">
        <span class="ft-type"><Pin v-if="pinned" aria-label="置顶"/>FileTrans
          <span v-if="kind">{{ kind==='collect'?'文件收集':'文件发布' }}</span>
        </span>
        <strong dir="auto">{{ label }}</strong>
      </span>
      <button type="button" class="ft-copy" data-cue="manual" title="复制分享链接" aria-label="复制分享链接" @click="copyLink">
        <Check v-if="copy==='已复制'"/><Copy v-else/>
      </button>
    </span>
    <span v-if="copy" class="ft-feedback" role="status">{{ copy }}</span>
    <span v-if="details" class="ft-description" dir="auto">{{ details }}</span>
    <span v-if="info.kind==='publish' && info.count" class="ft-samples">
      <span v-for="(file,i) in info.files" :key="i">
        <Paperclip aria-hidden="true"/><bdi :title="file.name">{{ file.name }}</bdi><span>{{ fileSize(file.size) }}</span>
      </span>
    </span>
    <span v-if="info.kind==='collect'" class="ft-rules">
      <span>单个文件 ≤ {{ fileSize(info.max_size) }}</span>
      <span v-if="info.require_name">需填写称呼</span>
      <span v-if="info.extensions.length">{{ info.extensions.join(' · ').toUpperCase() }}</span>
      <span v-else>不限格式</span>
    </span>
    <span class="ft-footer">
      <span class="ft-stats">
        <span v-if="info.kind==='publish' && info.count">{{ info.count }} 个文件 · 共 {{ fileSize(info.bytes) }}</span>
        <span v-if="status[info.state]" class="ft-status">{{ status[info.state] }}
          <button v-if="info.state==='offline'" type="button" @click="refresh"><RefreshCw/>重试</button>
        </span>
        <span v-if="date"><Clock3/> {{ date }} 截止</span>
        <span v-else-if="info.kind && info.state==='ready' && info.kind==='collect'">不限提交时间</span>
      </span>
      <a class="ft-action" :href="url" target="_blank" rel="noopener noreferrer nofollow">{{ action }}<ArrowUpRight/></a>
    </span>
  </span>
</template>
<style>
.ft-card {
  --ft:var(--accent);--ft-tint:color-mix(in srgb,var(--ft) 8%,var(--paper));
  display:flex;position:relative;flex-direction:column;gap:14px;padding:clamp(16px,3vw,23px);
  min-width:0;border:1px solid color-mix(in srgb,var(--ft) 19%,var(--line));border-radius:17px;
  background:linear-gradient(117deg,transparent 58%,color-mix(in srgb,var(--ft) 4%,transparent)),var(--paper);
  font:400 14px/1.58 var(--text);letter-spacing:normal;color:var(--copy);text-align:left;overflow-wrap:anywhere;
  user-select:text;box-shadow:0 5px 16px rgb(4 43 66 / 3%);font-variant-numeric:tabular-nums
}
.ft-card[data-kind=collect] {--ft:#6650af}
[data-theme=night] .ft-card[data-kind=collect] {--ft:#c1afff}
.ft-card.unavailable {--ft:var(--muted)}
.ft-header,.ft-footer,.ft-type,.ft-samples>span,.ft-rules,.ft-stats>span {display:flex;align-items:center;gap:10px}
.ft-header {gap:14px}
.ft-identity {flex:1;min-width:0}
.ft-symbol {width:47px;height:47px;display:grid;place-items:center;color:var(--ft);background:var(--ft-tint);border-radius:14px}
.ft-card .ft-symbol svg {width:26px;height:26px;stroke-width:1.8}
.ft-card .ft-identity strong {display:block;color:var(--ink);font:650 17px/1.42 var(--sans);margin-top:4px}
.ft-type {color:var(--ft);font:650 12px/1.4 var(--sans);gap:8px}
.ft-type span {border-left:1px solid var(--line);padding-left:8px}
.ft-card .ft-type svg,.ft-card .ft-stats svg {width:14px;height:14px}
.ft-card .ft-copy {width:35px;height:35px;border-radius:10px;align-self:start;color:var(--muted);margin:-4px -5px 0 0}
.ft-card .ft-copy:hover {color:var(--ft);background:var(--ft-tint)}
.ft-card .ft-copy svg {width:17px;height:17px}
.ft-feedback {position:absolute;right:42px;top:13px;color:var(--ft);background:var(--paper);padding:4px 8px;border-radius:7px;font-size:12px}
.ft-description {white-space:pre-line;line-height:1.75}
.ft-samples {display:grid;gap:6px;background:var(--soft);border-radius:11px;padding:12px 14px;min-width:0}
.ft-samples>span {min-width:0;font-size:13px}
.ft-samples bdi {white-space:nowrap;overflow:hidden;text-overflow:ellipsis;flex:1}
.ft-samples>span>span {font-size:12px;color:var(--muted)}
.ft-card .ft-samples svg {color:var(--ft);width:15px;height:15px}
.ft-rules {flex-wrap:wrap;color:var(--ft);gap:7px;font-size:13px}
.ft-rules>span {border-radius:7px;background:var(--ft-tint);padding:4px 10px;min-width:0}
.ft-footer {border-top:1px dashed var(--line);justify-content:space-between;flex-wrap:wrap;padding-top:14px;margin-top:auto}
.ft-stats {display:grid;gap:3px;color:var(--muted);font-size:13px}
.ft-stats>span {gap:5px;flex-wrap:wrap}
.ft-stats .ft-status {color:var(--ft)}
.ft-stats button {display:flex;align-items:center;gap:3px;color:var(--accent);padding:2px}
.ft-card.unavailable .ft-status {color:var(--error)}
.ft-card a.ft-action {
  display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:38px;padding:7px 15px;
  color:var(--ft);text-decoration:none;font-weight:600;background:var(--ft-tint);border-radius:10px
}
.ft-card .ft-action svg {width:16px;height:16px;transition:transform .2s}
.ft-action:hover svg {transform:translate(2px,-2px)}
@media(prefers-reduced-motion:reduce){.ft-card .ft-action svg{transition:none;transform:none}}
</style>
