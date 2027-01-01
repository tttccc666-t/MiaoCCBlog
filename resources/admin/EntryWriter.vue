<script setup lang="ts">
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { CalendarClock, ChevronLeft, CloudCheck, CloudOff, ExternalLink, History, LoaderCircle, X } from '@lucide/vue'
import { api, dateText, localDate, notify, report, useChanges, type RestoredCopy } from './state'
import { RequestError } from '../http'
import { blankEntry, entryLabel, entryPath, entryState, stateLabels, type Entry, type EntryKind } from './entries'
import { useAutosave } from './versions'
import EntryComposer from './EntryComposer.vue'
import EntryDetails from './EntryDetails.vue'
import '../styles/entries.css'

const EntryHistory=defineAsyncComponent(()=>import('./EntryHistory.vue'))
const PublicationCheck=defineAsyncComponent(()=>import('./PublicationCheck.vue'))
const props=defineProps<{kind:EntryKind;target:string;recover?:string}>()
const emit=defineEmits<{created:[id:number];recovered:[]}>()
const pages=props.kind==='page'
const label=entryLabel(props.kind)
const base=pages?'pages':'moments'
const content=ref<Entry>(blankEntry(props.kind))
const heading=ref<HTMLInputElement>()
const slug=ref<HTMLInputElement>()
const composer=ref<InstanceType<typeof EntryComposer>>()
const details=ref<InstanceType<typeof EntryDetails>>()
const checking=ref(false)
const focused=ref(false)
const loading=ref(true)
const saving=ref(false)
const reloading=ref(false)
const conflict=ref(false)
const compareCopy=ref<string>()
const loadError=ref(false)
const uploads=ref(0)
const busy=computed(()=>saving.value || uploads.value>0)
const snapshot=ref('')
const savedUrl=ref('')
const fingerprint=()=>JSON.stringify(content.value)
const modified=computed(()=>!loading.value && !loadError.value && fingerprint()!==snapshot.value)
const restored=ref<RestoredCopy>()
const historyOpen=ref(false)
const clock=ref(Date.now()/1000)
let timer:number
const status=computed(()=>entryState(content.value.published_at,clock.value))
const scheduled=computed(()=>status.value==='scheduled')
const published=computed(()=>status.value==='published')
const publishLabel=computed(()=>scheduled.value?'保存排期':(published.value?'更新':'发布')+(pages?'页面':'说说'))
const autosave=useAutosave(()=>content.value,fingerprint,modified,()=>loading.value||saving.value||loadError.value,'entry-')
const {hint,failed}=autosave
const schedule=ref<HTMLDialogElement>()
const when=ref('')
const scheduleError=ref('')
const dateInput=(stamp:number)=>dateText(stamp).replace(' ','T')

useChanges(()=>modified.value || busy.value)
function update(item:Entry,submitted?:Entry) {
  autosave.reset()
  conflict.value=false
  restored.value=undefined
  clock.value=Date.now()/1000
  const current=content.value
  savedUrl.value=item.published_at?entryPath(item):''
  snapshot.value=JSON.stringify(item)
  // A slow request must not erase typing, undo or changes made while it was in flight.
  if (submitted) {
    for (const key of ['body','title','slug','position','cover','cards'] as const) {
      if (JSON.stringify(current[key])!==JSON.stringify(submitted[key])) Object.assign(item,{[key]:current[key]})
    }
  }
  content.value=item
}
function restore(data:Entry,copy?:RestoredCopy,bodyOnly=false) {
  const current=content.value
  if (bodyOnly) {
    current.body=data.body
  } else {
    // Publication, identity and concurrency always belong to the current entry.
    // Historical versions must not silently change a public URL.
    content.value={...current,title:data.title,body:data.body,cover:data.cover,cards:data.cards,
      position:data.position,slug:copy?data.slug:current.slug}
    restored.value=copy
  }
  notify('已载入编辑器，检查后再保存。')
  nextTick(()=>composer.value?.focus())
}
function closeHistory() {
  historyOpen.value=false
  compareCopy.value=undefined
  if (props.recover) emit('recovered')
}
async function compareLatest() {
  if (busy.value || !conflict.value) return
  reloading.value=saving.value=true
  try {
    const token=await autosave.beforeSave()
    if (modified.value) await api('entry-autosave',{...content.value,token})
    const latest=await api<Entry>('entry?id='+content.value.id)
    if (modified.value) compareCopy.value=token
    update(latest)
    historyOpen.value=!!compareCopy.value
    notify(historyOpen.value?'已读取新版，请对照此窗口的暂存。':'已加载最新版本。')
  }catch(e){report(e)}
  finally {
    reloading.value=saving.value=false
    if (modified.value) autosave.schedule()
  }
}
async function load() {
  loading.value=true
  loadError.value=false
  try {
    const match=props.target.match(/^(copy-)?([1-9]\d*)$/)
    const item=blankEntry(props.kind)
    if (match) {
      const source=await api<Entry>('entry?id='+match[2])
      if (source.kind!==props.kind) throw new Error('找不到这条内容。')
      if (match[1]) {
        update(item)
        content.value={...item,title:pages?('副本 · '+source.title).slice(0,40).replace(/[\uD800-\uDBFF]$/,''):'',cover:source.cover,
          body:source.body,cards:source.cards,position:source.position}
        notify(pages?'已复制内容，请填写新的页面地址。':'已复制到编辑器，尚未发布。')
      } else update(source)
    } else if (pages && ['friends','projects'].includes(props.target)) {
      update({...item,title:props.target==='friends'?'友链':'项目',slug:props.target})
    } else if (props.target==='new') update(item)
    else throw new Error('找不到这条内容。')
    historyOpen.value=!!props.recover
  } catch(e){report(e);loadError.value=true}
  finally {
    loading.value=false
    if (modified.value) autosave.schedule()
  }
}
function working(value:boolean) {uploads.value+=value?1:-1}
async function jump(field:string,line:number) {
  if (field==='body') return composer.value?.locate(line)
  if (field==='title' || field==='slug') {
    const input=field==='title'?heading.value:slug.value
    input?.focus()
    input?.scrollIntoView({block:'center'})
    return
  }
  focused.value=false
  await nextTick()
  details.value?.locate(field,line)
}
function back() {
  if (!busy.value) location.hash=base
}
function suggestSlug() {
  content.value.slug=content.value.title.trim().toLowerCase().replace(/[^\p{L}\p{N}]+/gu,'-').replace(/^-+|-+$/g,'')
  slug.value?.focus()
}
function incompletePage() {
  if (!pages) return
  if (!content.value.title.trim()) return {field:'title',message:'请填写页面标题。',line:0}
  if (!content.value.slug.trim()) return {field:'slug',message:'请填写页面地址。',line:0}
  if (!/^[\p{L}\p{N}][\p{L}\p{N}_-]*$/u.test(content.value.slug)) {
    return {field:'slug',message:'页面地址须以文字或数字开头，可使用短横线和下划线。',line:0}
  }
  for (const [i,card] of content.value.cards.entries()) {
    if (!card.title.trim() || !/^https?:\/\/[^\s\\]+$/i.test(card.url)) {
      return {field:'card',message:'请为第 '+(i+1)+' 张卡片填写'+(card.title.trim()?'完整的 HTTP(S) 网址。':'名称。'),line:i+1}
    }
  }
}
async function save(publish:boolean,plan?:number,now=false) {
  if (busy.value || loading.value || loadError.value) return
  if (conflict.value) {notify('请先对照另一窗口保存的版本。',true);return}
  const issue=incompletePage()
  if (issue) {
    await jump(issue.field,issue.line)
    notify(issue.message,true)
    return
  }
  if (content.value.published_at && !publish && !confirm(scheduled.value?'取消定时并保存为草稿吗？':'这会撤下公开的'+label+'，确定继续吗？')) return
  if (published.value && publish && savedUrl.value!==entryPath(content.value) && !confirm('页面地址已修改，原链接将失效。确认更新吗？')) return
  if (now && !confirm('将提前公开这条内容，确定立即发布吗？')) return
  saving.value=true
  const submitted=JSON.parse(fingerprint()) as Entry
  try {
    const copyToken=await autosave.beforeSave()
    const isNew=!submitted.id
    const item=await api<Entry>('entry-save',{...submitted,publish,copyToken,restoredCopy:restored.value,
      publishNow:now,schedule:plan??(publish && scheduled.value && !now?submitted.published_at:null)})
    update(item,submitted)
    if (isNew && item.id) emit('created',item.id)
    notify(!publish?'已保存为草稿':scheduled.value?'将于 '+dateText(item.published_at!)+' 发布':'已'+(isNew?'发布':'保存')+label)
  }catch(e){
    if (e instanceof RequestError && e.status===409 && submitted.id) {
      const latest=await api<Entry>('entry?id='+submitted.id).catch(()=>undefined)
      conflict.value=!!latest && latest.revision!==submitted.revision
    }
    if (!conflict.value) report(e)
  }
  finally {
    saving.value=false
    if (modified.value) {
      if (conflict.value) void autosave.sync()
      else autosave.schedule()
    }
  }
}
function openSchedule() {
  when.value=dateInput(content.value.published_at || Date.now()/1000+3600)
  scheduleError.value=''
  schedule.value?.showModal()
}
function setSchedule() {
  const stamp=localDate(when.value)
  if (!stamp || stamp<=Date.now()/1000) {scheduleError.value='请选择未来的时间。';return}
  schedule.value?.close()
  void save(true,stamp)
}
function keyboard(e:KeyboardEvent) {
  if (e.defaultPrevented || e.isComposing || document.querySelector('dialog[open]') || loading.value || loadError.value) return
  if ((e.metaKey||e.ctrlKey) && !e.shiftKey && !e.altKey && e.key.toLowerCase()==='s') {
    e.preventDefault()
    if (busy.value) return
    // Never publish or withdraw content through a keyboard shortcut.
    if (content.value.published_at || conflict.value || incompletePage()) {
      if (!modified.value) notify('没有尚未保存的更改')
      else void autosave.sync()
    } else void save(false)
  } else if (e.key==='Escape' && focused.value) focused.value=false
}
function changeFocus() {
  focused.value=!focused.value
  nextTick(()=>window.scrollTo(0,0))
}
onMounted(()=>{
  window.addEventListener('keydown',keyboard)
  timer=window.setInterval(()=>{clock.value=Date.now()/1000},5000)
  void load()
})
onBeforeUnmount(()=>{
  window.removeEventListener('keydown',keyboard)
  clearInterval(timer)
})
</script>

<template>
  <header class="desk-top entry-top">
    <h1><button class="icon-btn back-btn" aria-label="返回列表" :disabled="busy" @click="back"><ChevronLeft/></button>
      {{ content.id?'编辑':pages?'新建':'写' }}{{ pages?'页面':'说说' }}
      <span v-if="!loading && !loadError" class="status" :class="status">{{ stateLabels[status] }}</span>
    </h1>
    <div class="actions" v-if="!loading && !loadError">
      <a v-if="published" :href="savedUrl" class="icon-btn view-live" title="查看发布内容" aria-label="查看发布内容" target="_blank" rel="noreferrer"><ExternalLink/></a>
      <button class="icon-btn open-history" :disabled="busy" aria-label="暂存与历史版本" title="暂存与历史版本" @click="historyOpen=true"><History/><span>历史</span></button>
      <button class="button ghost" :disabled="busy" @click="save(false)">{{ scheduled?'取消定时':published?'转为草稿':'保存草稿' }}</button>
      <div class="entry-publish">
        <button class="button" :disabled="busy" @click="save(true)">{{ publishLabel }}</button>
        <button v-if="!published" class="button plan" :disabled="busy" @click="openSchedule" :aria-label="scheduled?'调整发布时间':'定时发布'" :title="scheduled?'调整发布时间':'定时发布'"><CalendarClock/></button>
      </div>
    </div>
  </header>
  <div v-if="loading||loadError" class="no-items">
    <button v-if="loadError" class="button ghost" @click="load">重新加载</button>
    <template v-else><LoaderCircle class="spin"/>读取中…</template>
  </div>
  <fieldset v-else class="desk-body entry-work" :disabled="reloading" :aria-busy="saving" :class="{'entry-focus':focused}">
    <div v-if="conflict" class="entry-timing" role="alert">
      另一窗口已保存新版。你的修改仍在这里，可先暂存并与新版对照。
      <button class="subtle" :disabled="busy" @click="compareLatest">暂存并对照新版</button>
    </div>
    <div class="entry-timing" v-if="scheduled && content.published_at">
      <CalendarClock/> 将于 {{ dateText(content.published_at) }}（北京）发布
      <button class="subtle" :disabled="busy" @click="openSchedule">修改时间</button>
      <button class="subtle" :disabled="busy" @click="save(true,undefined,true)">立即发布</button>
    </div>
    <section class="panel entry-paper" aria-label="正文编辑器">
      <div v-if="pages" class="entry-page-head">
        <input v-model="content.title" ref="heading" aria-label="页面标题" maxlength="40" placeholder="输入页面标题" required>
        <div class="entry-address">
          <label><span>/page/</span><input v-model.trim="content.slug" ref="slug" maxlength="80" placeholder="页面地址" aria-label="页面地址" required></label>
          <button v-if="!content.slug && content.title.trim()" class="subtle" @click="suggestSlug">使用标题</button>
        </div>
      </div>
      <EntryComposer ref="composer" :entry="content" v-model="content.body" :focused="focused" :busy="reloading || uploads>0" @working="working" @focus-mode="changeFocus" @check="checking=true">
        <template #save>
          <span v-if="saving" class="save-note"><LoaderCircle class="spin"/>保存中…</span>
          <button v-else-if="failed" class="error retry-save" @click="autosave.sync" title="重试暂存"><CloudOff/>{{ hint }} · 重试</button>
          <span v-else class="save-note" title="暂存仅自己可见，可以在暂存箱恢复。"><CloudCheck/>{{ hint || (modified?'尚未保存':content.id?'已保存':'自动暂存') }}</span>
        </template>
      </EntryComposer>
    </section>
    <EntryDetails ref="details" v-show="!focused" v-model="content" :busy="busy" @working="working"/>
    <PublicationCheck v-if="checking" :post="content" @close="checking=false" @jump="jump"/>
    <EntryHistory v-if="historyOpen" :entry="content" :active="autosave.token()" :initial="compareCopy||recover" :modified="modified" @restore="restore" @close="closeHistory"/>
    <Teleport to="body">
      <dialog class="studio-modal entry-schedule" ref="schedule" @click.self="schedule?.close()" aria-labelledby="schedule-title">
        <div>
          <div class="between modal-heading"><h2 id="schedule-title"><CalendarClock/>定时发布</h2>
            <button class="icon-btn" aria-label="关闭定时发布" @click="schedule?.close()"><X/></button>
          </div>
          <form class="stack" @submit.prevent="setSchedule">
            <label class="field">发布时间（北京时间）<input type="datetime-local" v-model="when" required autofocus></label>
            <p class="muted">到达指定时间后，{{ label }}会自动出现在前台。此前可继续编辑，或取消定时转为草稿。</p>
            <p class="error" v-if="scheduleError" role="alert">{{ scheduleError }}</p>
            <button class="button" :disabled="busy">{{ scheduled?'确认调整':'确认定时发布' }}</button>
          </form>
        </div>
      </dialog>
    </Teleport>
  </fieldset>
</template>
