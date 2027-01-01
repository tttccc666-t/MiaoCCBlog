<script setup lang="ts">
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { BookOpen, ClipboardCheck, FileSymlink, FolderSync } from '@lucide/vue'
import { vFileCards } from '../fileCards'
import { pasteShare } from './filePicker'
import { Monitor, Smartphone, CalendarDays, Folder, Clock3, Search, History, Images, FileUp, Download, Maximize2, Minimize2, Bold, Italic, ChevronLeft, Heading2, Heading3, Link2, CodeXml, Code, ImagePlus, Quote, List, ListOrdered, ListChecks, X, ExternalLink, LoaderCircle } from '@lucide/vue'
import { state, api, upload, notify, report, useChanges, dateText, articleUrl, downloadText, type Picture, type Post, type RestoredCopy } from './state'
import { errorMessage } from '../http'
import PostSeries from './PostSeries.vue'
import ImageField from './ImageField.vue'

import MediaPicker from './MediaPicker.vue'
import HistoryDialog from './HistoryDialog.vue'
import TextFinder from './TextFinder.vue'
import GeminiButton from './GeminiButton.vue'
import type { PublishFields } from './gemini'
import { useAutosave } from './versions'

const ReviewDialog=defineAsyncComponent(()=>import('./ReviewDialog.vue'))
const PublicationCheck=defineAsyncComponent(()=>import('./PublicationCheck.vue'))
const InternalLinks=defineAsyncComponent(()=>import('./InternalLinks.vue'))
const FileDialog=defineAsyncComponent(()=>import('./FileDialog.vue'))
const fileDialog=ref(false)
const sharing=ref(false)
const checking=ref(false)
const linking=ref<{start:number;end:number;selected:string}>()
const slugField=ref<HTMLInputElement>()
const props = defineProps<{id?:number;recover?:string;initialSeries?:number}>()
const emit = defineEmits<{created:[id:number];recovered:[]}>()
const restoredCopy = ref<RestoredCopy>()
const empty = ():Post => ({
  series_id:0,title:'',body:'',summary:'',category:'',slug:'',cover:'',tags:[],
  pinned:false,comments_enabled:true,status:'draft',published_at:null,
})
const post = ref<Post>(empty())
const baseSeries = ref(0)
const seriesChange = computed(()=>post.value.series_id===baseSeries.value ? undefined : {from:baseSeries.value,to:post.value.series_id})
const tag = ref('')
const when = ref('')
const text = ref<HTMLTextAreaElement>()
const title = ref<HTMLInputElement>()
const matchLayer=ref<HTMLDivElement>()
const searching=ref(false)
const finder=ref<InstanceType<typeof TextFinder>>()
const assistant=ref<InstanceType<typeof GeminiButton>>()
function updateMetadata(fields:Partial<PublishFields>) {
  Object.assign(post.value,fields)
  if (!focused.value && (split.value || preview.value)) nextTick(toSettings)
}
function findText() {
  if (preview.value || busy.value) return
  if (searching.value) finder.value?.focus()
  else searching.value=true
}
const picker = ref<HTMLInputElement>()
const markdown = ref<HTMLInputElement>()
const choose = ref(false)
const focused = ref(false)
const historyOpen = ref(false)
const loading = ref(true)
const saving = ref(false)
const uploading = ref(0)
const preview = ref(false)
const phone = ref(false)
const frame = ref<{position:string;alt:string}>()
const html = ref('')
const rendering = ref(false)
const loadError = ref('')
const snapshot = ref('')
const savedSlug = ref('')
const historyKey = () => JSON.stringify([post.value,when.value,tag.value])
const modified = computed(() => !loading.value && !loadError.value && snapshot.value!==historyKey())
const busy = computed(() => saving.value || uploading.value>0)
useChanges(() => modified.value || busy.value)
const published = computed(() => post.value.status==='published' && (post.value.published_at || 0)<=Date.now()/1000)
const count = computed(() => Array.from(post.value.body.replace(/\s/g,'')).length)
const formatTime = (stamp:number|null) => stamp ? dateText(stamp).replace(' ','T') : ''
const publishAt = computed(() => {
  if (!when.value) return null
  if (when.value === formatTime(post.value.published_at)) return post.value.published_at
  return Date.parse(when.value+'+08:00') / 1000
})
const scheduled = computed(() => !!publishAt.value && publishAt.value > Date.now()/1000)
const publishLabel = computed(() => scheduled.value ? '定时发布' : published.value ? '更新文章' : '发布文章')
const fence = String.fromCharCode(96).repeat(3)
const buttons = [
  { icon:Heading2, label:'二级标题', prefix:'## ', line:true },
  { icon:Heading3, label:'三级标题', prefix:'### ', line:true },
  { icon:Bold, label:'粗体', prefix:'**', suffix:'**' },
  { icon:Italic, label:'斜体', prefix:'*', suffix:'*' },
  { icon:Link2, label:'链接', prefix:'[', suffix:'](https://)' },
  { icon:Code, label:'行内代码', prefix:fence[0], inlineCode:true },
  { icon:CodeXml, label:'代码块', prefix:fence+'\n', suffix:'\n'+fence, line:true },
  { icon:Quote, label:'引用', prefix:'> ', line:true },
  { icon:List, label:'无序列表', prefix:'- ', line:true },
  { icon:ListOrdered, label:'有序列表', prefix:'1. ', line:true },
  { icon:ListChecks, label:'任务清单', prefix:'- [ ] ', tasks:true },
]
const autosave = useAutosave(()=>({
  ...post.value,seriesChange:seriesChange.value,
  tags:[...new Set([...post.value.tags,...tag.value.split(/[,，、\n]/).map(s=>s.trim()).filter(Boolean)])],
  published_at:Number.isFinite(publishAt.value) ? publishAt.value : null,
}),historyKey,modified,()=>saving.value||loading.value||!!loadError.value)
const {hint,failed} = autosave
function restore(data:Partial<Post>, copy?:RestoredCopy) {
  restoredCopy.value = copy
  const current=post.value
  const {seriesChange,series_id:ignored,...fields}=data
  // Historical text revisions must never roll back the current reading order.
  const series_id=copy && seriesChange?.from===baseSeries.value ? seriesChange.to : current.series_id
  post.value = {...current,...fields,series_id,id:current.id,revision:current.revision,status:current.status,
    updated_at:current.updated_at,published_at:current.published_at,slug:copy ? data.slug??current.slug : current.slug}
  when.value = formatTime(copy ? data.published_at||null : current.published_at)
  tag.value=''
  preview.value=false
  notify('已载入编辑器，检查后手动保存。')
}
function selectImage(image: Picture) {
  const label = (image.alt || image.name).replace(/([\\[\]])/g,'\\$1').replace(/\n/g,' ')
  insert('![',']('+image.path+')',label,true)
}
async function importFile() {
  const file = markdown.value?.files?.[0]
  if (!file) return
  markdown.value!.value=''
  if (file.size>650000) {notify('Markdown 文件太大。',true);return}
  if (post.value.body && !confirm('导入将覆盖编辑器中的当前正文。确定继续吗？')) return
  working(true)
  try {
    const source = new TextDecoder('utf-8',{fatal:true}).decode(await file.arrayBuffer()).replace(/\r\n?/g,'\n')
    if (Array.from(source).length>150000 || source.includes('\0')) {
      notify('仅支持不超过 15 万字符的纯文本文件。',true)
      return
    }
    post.value.body=source
    if (!post.value.title.trim()) post.value.title=(source.match(/^# (.+)$/m)?.[1]||file.name.replace(/\.[^.]+$/,'')).slice(0,150)
    preview.value=false
    notify('已导入正文，请检查后再保存。')
  } catch { notify('无法读取文件，请使用 UTF-8 编码的 Markdown。',true) }
  finally { working(false) }
}
function exportFile() {
  const name=(post.value.title || '未命名文章').replace(/[\\/:*?"<>|]/g,'_').slice(0,90)
  downloadText(name+'.md',post.value.body,'text/markdown')
}
function closeHistory() {
  historyOpen.value=false
  if (props.recover) emit('recovered')
}
function update(item:Post) {
  autosave.reset()
  restoredCopy.value=undefined
  post.value = item
  baseSeries.value=item.series_id
  if (!item.id && props.initialSeries) post.value.series_id=props.initialSeries
  savedSlug.value = item.slug
  when.value = formatTime(item.published_at)
  tag.value = ''
  snapshot.value = historyKey()
}
async function load() {
  sharing.value=checking.value=false
  linking.value=undefined
  loading.value = true
  loadError.value = ''
  searching.value=false
  mode('edit')
  try {
    update(props.id ? await api<Post>('post?id='+props.id) : empty())
    if (wide.matches && preferSplit()) mode('split')
    if (props.recover) historyOpen.value=true
  } catch (e) { loadError.value = errorMessage(e) }
  finally { loading.value = false }
}
function addTag() {
  const items = tag.value.split(/[,，、\n]/).map(s=>s.trim()).filter(Boolean)
  if (items.length) post.value.tags = [...new Set([...post.value.tags,...items])]
  tag.value = ''
}
function tagKey(event:KeyboardEvent) {
  if (event.isComposing) return
  if (['Enter',',','，','、'].includes(event.key)) {
    event.preventDefault()
    addTag()
  } else if (event.key==='Backspace' && !tag.value) {
    post.value.tags.pop()
  }
}
function shortcut(event:KeyboardEvent) {
  if (document.querySelector('dialog[open]')) return
  if (event.code==='KeyL' && event.altKey && !event.ctrlKey && !event.metaKey && !event.isComposing && !preview.value) {
    event.preventDefault()
    openLinks()
    return
  }
  if (event.code==='KeyG' && event.altKey && !event.ctrlKey && !event.metaKey && !event.isComposing && !preview.value) {
    event.preventDefault()
    assistant.value?.open()
    return
  }
  if (event.key==='Escape') {
    if (searching.value) finder.value?.close()
    else if (focused.value) focused.value=false
    else if (split.value || preview.value) mode('edit')
  }
  if ((!event.ctrlKey && !event.metaKey) || event.isComposing) return
  if (event.key.toLowerCase()==='s') {
    event.preventDefault()
    if (!loading.value && !loadError.value) save(post.value.status)
  } else if (event.key.toLowerCase()==='f' && (event.target===text.value || searching.value)) {
    event.preventDefault()
    findText()
  } else if (event.target===text.value && ['b','i'].includes(event.key.toLowerCase())) {
    event.preventDefault()
    format(buttons[event.key.toLowerCase()==='b'?2:3])
  }
}
function openLinks() {
  const box=text.value
  if (!box || busy.value) return
  const {selectionStart:start,selectionEnd:end}=box
  linking.value={start,end,selected:box.value.slice(start,end)}
}
function addLink(label:string,url:string) {
  const box=text.value
  if (!box || !linking.value) return
  const {start,end}=linking.value
  const escaped=label.replace(/\r?\n/g,' ').replace(/[\\[\]*_~\x60]/g,'\\$&')
  const link='['+escaped+']('+url+')'
  if (box.value.length-end+start+link.length>150000) {
    notify('正文过长，无法继续插入。',true)
    return
  }
  box.setRangeText(link,start,end,'end')
  post.value.body=box.value
  box.focus()
}
async function locate(field:string,line:number) {
  const writing=field==='body' || field==='title'
  if (!writing) focused.value=false
  if (preview.value || (!writing && split.value)) mode('edit')
  searching.value=false
  await nextTick()
  if (!writing) {
    const input=field==='slug'?slugField.value:field==='tags'?document.getElementById('tag-input')
      :document.querySelector<HTMLButtonElement>('#publish-options .image-field button')
    input?.focus()
    input?.scrollIntoView({block:'center'})
    return
  }
  if (field==='title') {title.value?.focus();return}
  const el=text.value
  if (!el) return
  const lines=el.value.split('\n')
  const index=Math.max(0,Math.min(lines.length-1,line-1))
  const start=lines.slice(0,index).join('\n').length+(index>0?1:0)
  el.focus()
  el.setSelectionRange(start,start+lines[index].length)
  // Match the editor's wrapping even on a phone or in split view.
  const mirror=document.createElement('div')
  mirror.className='match-layer'
  mirror.setAttribute('aria-hidden','true')
  mirror.style.width=el.clientWidth+'px'
  const mark=document.createElement('span')
  mark.textContent='.'
  mirror.append(el.value.slice(0,start),mark)
  el.parentNode?.appendChild(mirror)
  el.scrollTop=Math.max(0,mark.offsetTop-el.clientHeight/3)
  mirror.remove()
  el.scrollIntoView({block:'nearest'})
}
function insert(prefix:string,suffix='',placeholder='',line=false) {
  const el = text.value
  if (!el) return
  const start = el.selectionStart
  const end = el.selectionEnd
  const content = el.value.slice(start,end) || placeholder
  if (line && start && el.value[start-1] !== '\n') prefix = '\n'+prefix
  if (line && end<el.value.length && el.value[end] !== '\n') suffix+='\n'
  el.setRangeText(prefix+content+suffix,start,end,'end')
  post.value.body = el.value
  el.focus()
  el.setSelectionRange(start+prefix.length,start+prefix.length+content.length)
}
function checklist(el:HTMLTextAreaElement, prefix:string) {
  // Expand the selection to whole lines without including the start of the next line.
  const {value,selectionStart:a,selectionEnd:b}=el
  const start=value.slice(0,a).lastIndexOf('\n')+1
  const newline=value.indexOf('\n',b>a && value[b-1]==='\n' ? b-1 : b)
  const end=newline<0 ? value.length : newline
  const lines=value.slice(start,end).split('\n')
  const task=/^(\s*(?:[-*+]|\d+[.)])\s+)\[([ xX])\](?=\s|$)/
  const filled=lines.filter(line=>line.trim())
  const toggle=filled.length>0 && filled.every(line=>task.test(line))
  const done=toggle && filled.every(line=>line.match(task)?.[2]!==' ')
  const result=lines.map(line=>{
    if (toggle) return line.replace(task,done?'$1[ ]':'$1[x]')
    if (task.test(line) || (lines.length>1 && !line.trim())) return line
    return line.replace(/^(\s*)(?:(?:[-*+]|\d+[.)])\s+)?/,'$1'+prefix)
  }).join('\n')
  el.setRangeText(result,start,end,a===b?'end':'select')
  post.value.body=el.value
  el.focus()
}
function format(button:typeof buttons[number]) {
  const el=text.value
  if (!el || busy.value || preview.value) return
  if (button.tasks) return checklist(el,button.prefix)
  if (button.inlineCode) {
    const selected=el.value.slice(el.selectionStart,el.selectionEnd)
    const ticks=selected.match(/`+/g) || []
    const delimiter=button.prefix.repeat(ticks.reduce((max,run)=>Math.max(max,run.length),0)+1)
    const pad=/^`|`$|^ .* $/.test(selected) ? ' ' : ''
    return insert(delimiter+pad,pad+delimiter,button.label)
  }
  insert(button.prefix,button.suffix,button.label,button.line)
}
function working(active:boolean) {
  uploading.value += active?1:-1
}
async function inline(file?:File) {
  if (!file || busy.value) return
  working(true)
  try {
    const url = await upload(file)
    insert('![',']('+url+')','图片描述',true)
  } catch (e) { report(e) }
  finally {
    working(false)
    if (picker.value) picker.value.value = ''
  }
}
function paste(event:ClipboardEvent) {
  if (pasteShare(event)) {notify('已忽略分享链接附带的访问码。');return}
  const file = event.clipboardData?.files[0]
  if (file?.type.startsWith('image/')) {
    event.preventDefault()
    inline(file)
  }
}
const wide = matchMedia('(min-width: 960px)')
const split = ref(false)
const renderedBody = ref<HTMLDivElement>()
let previewTimer: ReturnType<typeof setTimeout>
let renderRequest: AbortController | undefined

function toSettings() { document.getElementById('publish-options')?.scrollIntoView({block:'start'}) }
function syncPosition() {
  if (!split.value || !text.value || !renderedBody.value) return
  const source=text.value, target=renderedBody.value
  const fraction=source.scrollTop / Math.max(1,source.scrollHeight-source.clientHeight)
  target.scrollTop=fraction * (target.scrollHeight-target.clientHeight)
}
function cancelPreview() {
  clearTimeout(previewTimer)
  renderRequest?.abort()
  rendering.value = false
}
function preferSplit() {
  const fallback=innerWidth>=1320
  try {
    const last=localStorage.getItem('miaocc-editor')
    return last ? last==='split' : fallback
  } catch {return fallback}
}
function chooseMode(next:'edit'|'preview'|'split') {
  if (wide.matches && next!=='preview') {
    try {localStorage.setItem('miaocc-editor',next)} catch { /* current session */ }
  }
  mode(next)
}
function mode(next:'edit'|'preview'|'split') {
  cancelPreview()
  preview.value = next==='preview'
  split.value = next==='split' && wide.matches
  if (preview.value) searching.value=false
  if (preview.value || (split.value && post.value.body)) void showPreview()
  else html.value=''
}
function resize() {
  if (split.value && !wide.matches) mode('edit')
  else if (wide.matches && preferSplit() && !preview.value) mode('split')
}
async function showPreview() {
  const controller = new AbortController()
  renderRequest = controller
  rendering.value = true
  try {
    const data=await api<{html:string;frame?:{position:string;alt:string}}>('preview',{
      body:post.value.body,cover:preview.value?post.value.cover:undefined,
    },controller.signal)
    if (controller.signal.aborted) return
    frame.value=data.frame
    html.value = data.html
    await nextTick()
    renderedBody.value?.querySelectorAll<HTMLAnchorElement>('a[href]:not([href^="#"])').forEach(link=>{
      link.target='_blank'
      link.rel='noopener noreferrer'
    })
    if (renderedBody.value?.querySelector('.prose pre code[class*=language-]')) {
      const { highlight } = await import('../syntax')
      if (!controller.signal.aborted) highlight()
    }
    syncPosition()
  } catch (e) {
    if (!controller.signal.aborted) {
      if (!split.value) preview.value=false
      report(e)
    }
  } finally {
    if (renderRequest===controller) rendering.value=false
  }
}
watch(()=>post.value.cover,()=>{ if (preview.value) {cancelPreview();void showPreview()} })
watch(()=>post.value.body,()=>{
  if (!preview.value && !split.value) return
  cancelPreview()
  if (!post.value.body) {html.value=''; return}
  previewTimer=setTimeout(showPreview,450)
})
async function save(status:Post['status']) {
  if (busy.value) return
  if (!post.value.title.trim()) {
    if (preview.value) { mode('edit');await nextTick() }
    title.value?.focus()
    notify('请填写文章标题。',true)
    return
  }
  if (status==='published' && !post.value.body.trim()) {
    preview.value = false
    await nextTick()
    text.value?.focus()
    notify('请填写正文。',true)
    return
  }
  if (status==='published' && when.value && !Number.isFinite(publishAt.value)) {
    notify('请检查发布时间。',true)
    return
  }
  if (post.value.status==='published' && status==='draft' && !confirm('保存为草稿将撤下这篇文章，确定继续吗？')) return
  if (published.value && status==='published' && scheduled.value && !confirm('这篇文章会暂时下线，到指定时间再次公开，确定继续吗？')) return
  addTag()
  saving.value = true
  try {
    const copyToken = await autosave.beforeSave()
    const item = await api<Post>('save',{...post.value,seriesChange:seriesChange.value,status,published_at:publishAt.value,copyToken,restoredCopy:restoredCopy.value})
    update(item)
    if (!props.id) emit('created',item.id!)
    if (!state.categories.includes(item.category)) state.categories.push(item.category)
    notify(status==='draft' ? '草稿已保存' : scheduled.value ? '已安排在 '+dateText(item.published_at!)+' 发布' : '文章已发布')
  } catch (e) { report(e) }
  finally {
    saving.value = false
    if (modified.value) autosave.schedule()
  }
}
watch([()=>props.id,()=>props.initialSeries],([id])=>{ if (!id || id!==post.value.id) load() })
onMounted(() => {
  window.addEventListener('keydown',shortcut)
  wide.addEventListener('change',resize)
  load()
})
onBeforeUnmount(() => {
  cancelPreview()
  wide.removeEventListener('change',resize)
  window.removeEventListener('keydown',shortcut)
})
</script>

<template>
  <header class="desk-top">
    <h1><a class="icon-btn back-btn" href="#posts" aria-label="返回文章管理"><ChevronLeft/></a>{{ post.id?'编辑文章':'写文章' }}</h1>
    <div v-if="!loading&&!loadError" class="actions">
      <a v-if="published" :href="articleUrl(savedSlug)" class="icon-btn" title="查看文章" target="_blank" rel="noreferrer"><ExternalLink/></a>
      <button v-else-if="post.id" class="subtle share-review" aria-label="分享试读" title="分享试读" :disabled="busy" @click="sharing=true"><BookOpen/><span> 分享试读</span></button>
      <button class="button ghost" :disabled="busy" @click="save('draft')">{{ post.status==='published'?'转为草稿':'保存草稿' }}</button>
      <button class="button" :disabled="busy" @click="save('published')">{{ publishLabel }}</button>
    </div>
  </header>
  <div v-if="loading" class="no-items"><LoaderCircle class="spin"/>加载中…</div>
  <div v-else-if="loadError" class="no-items"><p>{{ loadError }}</p><button class="button ghost" @click="load">重新加载</button></div>
  <fieldset v-else class="desk-body editor-grid" :class="{'writer-focus':focused,'split-write':split,'preview-write':preview}" :disabled="saving">
    <div class="panel editor">
      <input v-show="!preview" class="title-input" ref="title" v-model="post.title" placeholder="文章标题" maxlength="150" aria-label="文章标题">
      <div class="tool-row">
        <div v-if="preview" class="preview-tools" role="group" aria-label="预览宽度">
          <button :aria-pressed="!phone" @click="phone=false" title="当前可用宽度，最宽 800 像素"><Monitor/>自适应</button>
          <button :aria-pressed="phone" @click="phone=true" title="最宽 390 像素"><Smartphone/>手机</button>
        </div>
        <div v-else class="tools" role="group" aria-label="Markdown 工具">
          <button class="icon-btn" v-for="button in buttons" :key="button.label" :title="button.label" :disabled="busy" @click="format(button)">
            <component :is="button.icon"/>
          </button>
          <button type="button" class="icon-btn" aria-label="插入站内链接" title="插入站内链接 (Alt + L)" :disabled="busy" @click="openLinks"><FileSymlink/></button>
          <button type="button" class="icon-btn" aria-label="插入文件分享" title="插入文件分享" :disabled="busy" @click="fileDialog=true"><FolderSync/></button>
          <input hidden ref="picker" type="file" accept="image/jpeg,image/webp,image/png" aria-label="插入正文图片" @change="inline(picker?.files?.[0])">
          <button class="icon-btn" title="上传图片" :disabled="busy" @click="picker?.click()"><ImagePlus/></button>
          <button class="icon-btn" title="从图片库插入" :disabled="busy" @click="choose=true"><Images/></button>
          <button class="icon-btn" :title="focused?'退出专注写作':'专注写作'" @click="focused=!focused"><Minimize2 v-if="focused"/><Maximize2 v-else/></button>
          <button class="icon-btn find-btn" title="查找与替换" aria-label="查找与替换" :disabled="busy" :aria-expanded="searching" @click="searching?finder?.close():findText()"><Search/></button>
        </div>
        <GeminiButton v-show="!preview" :key="post.id || 'new'" ref="assistant" kind="post" v-model="post.body"
          :editor="text" :post="post" :disabled="busy" @metadata="updateMetadata"/>
        <div class="segmented">
          <button :aria-pressed="!preview&&!split" @click="chooseMode('edit')">编辑</button>
          <button class="split-button" :aria-pressed="split" @click="chooseMode('split')">分栏</button>
          <button :aria-pressed="preview" :disabled="busy" @click="chooseMode('preview')">{{ rendering&&preview?'加载中':'预览' }}</button>
        </div>
      </div>
      <TextFinder v-if="searching && text && matchLayer" ref="finder" v-model="post.body" :editor="text" :layer="matchLayer" @close="searching=false"/>
      <div class="writing-surface">
      <div v-show="!preview" class="edit-buffer">
      <div ref="matchLayer" class="match-layer" aria-hidden="true" v-show="searching"></div>
      <textarea ref="text" @scroll="syncPosition" class="draft-body" v-model="post.body" maxlength="150000" aria-label="文章正文" :readonly="!!uploading"
        placeholder="开始写作，支持 Markdown、粘贴或拖入图片…" @paste="paste" @drop.prevent="inline($event.dataTransfer?.files[0])"></textarea>
      </div>
      <div v-if="preview||split" ref="renderedBody" class="preview-copy" :aria-busy="rendering" tabindex="0" role="region" aria-label="正文预览">
        <div :class="{'reader-sample':preview,'mobile-sample':preview&&phone}">
          <template v-if="preview">
            <h2>{{ post.title||'未命名文章' }}</h2>
            <div class="sample-byline">
              <span><CalendarDays/>{{ publishAt&&Number.isFinite(publishAt)?dateText(publishAt).slice(0,10).replaceAll('-','.'):'未指定日期' }}</span>
              <span><Folder/>{{ post.category||'未分类' }}</span>
              <span><Clock3/>约 {{ Math.max(1,Math.ceil(Array.from(post.body).length/450)) }} 分钟阅读</span>
            </div>
            <img v-if="post.cover" class="article-cover" :alt="frame?.alt||''" :src="post.cover" :style="{objectPosition:frame?.position}">
          </template>
          <div v-if="html" class="prose" v-html="html" v-file-cards="html"></div>
          <p v-else class="muted">{{ rendering?'正在渲染…':'还没有正文' }}</p>
        </div>
      </div>
      </div>
      <div class="editor-foot between">
        <span>{{ count.toLocaleString('zh-CN') }} 字</span>
        <button class="subtle" :disabled="busy" @click="addTag();checking=true"><ClipboardCheck/> 发布前检查</button>
        <button v-if="(split||preview)&&!focused" class="subtle" @click="toSettings">发布选项</button>
        <button class="subtle" :disabled="busy" @click="historyOpen=true"><History/> 暂存与历史</button>
        <button class="error" v-if="failed" @click="autosave.sync">{{ hint }} · 重试</button>
        <span v-else>{{ uploading?'正在处理…':saving?'保存中…':modified?(hint||'尚未保存'):post.updated_at?'已保存于 '+ dateText(post.updated_at):'Markdown' }}</span>
      </div>
    </div>
    <aside id="publish-options" aria-label="发布选项" class="panel stack post-settings">
      <ImageField label="文章封面" v-model="post.cover" :disabled="busy" @working="working"/>
      <label class="field">分类<input v-model="post.category" list="categories" maxlength="32" placeholder="未分类"></label>
      <PostSeries :key="post.id || 0" v-model="post.series_id" :disabled="busy" @working="working"/>
      <datalist id="categories"><option v-for="category in state.categories" :key="category">{{ category }}</option></datalist>
      <div class="field">
        <label for="tag-input">标签</label>
        <div class="tag-box">
          <button v-for="(item,index) in post.tags" :key="item" type="button" @click="post.tags.splice(index,1)" :title="'移除 '+item">{{ item }}<X/></button>
          <input id="tag-input" v-model="tag" placeholder="回车或逗号分隔" @keydown="tagKey" @blur="addTag">
        </div>
      </div>
      <label class="field">摘要<textarea v-model="post.summary" maxlength="300" rows="3" placeholder="显示在文章列表中"></textarea></label>
      <label class="field">文章地址<input ref="slugField" v-model.trim="post.slug" maxlength="100" placeholder="留空自动生成"></label>
      <label class="field">发布时间（北京时间）<input v-model="when" type="datetime-local" min="1970-01-02T00:00" max="9999-12-30T23:59">
        <small>留空立即发布，选择未来时间可定时发布。草稿不会自动公开。</small>
      </label>
      <label class="toggle">置顶文章<input type="checkbox" role="switch" v-model="post.pinned"></label>
      <label class="toggle">允许评论<input type="checkbox" role="switch" v-model="post.comments_enabled"></label>
      <input type="file" hidden ref="markdown" accept=".md,.markdown,.txt,text/markdown,text/plain" aria-label="导入 Markdown" @change="importFile">
      <div class="file-actions">
        <button class="subtle" :disabled="busy" @click="markdown?.click()"><FileUp/> 导入 .md</button>
        <button class="subtle" :disabled="busy" @click="exportFile"><Download/> 导出 .md</button>
      </div>
      <small v-if="!state.config.comments" class="muted">站点评论总开关已关闭。</small>
    </aside>
  </fieldset>
  <MediaPicker v-if="choose" @choose="selectImage" @close="choose=false"/>
  <FileDialog v-if="fileDialog && text" :editor="text" @close="fileDialog=false"/>
  <ReviewDialog v-if="sharing" :post="post" :modified="modified" @close="sharing=false"/>
  <PublicationCheck v-if="checking" :post="post" @jump="locate" @close="checking=false"/>
  <InternalLinks v-if="linking" :post="post.id" :selected="linking.selected" @select="addLink" @close="linking=undefined"/>
  <HistoryDialog v-if="historyOpen && !loading" :active="autosave.token()" :post="post" :initial="recover" :modified="modified" @close="closeHistory" @restore="restore"/>
</template>
