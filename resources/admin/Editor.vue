<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { History, Images, FileUp, Download, Maximize2, Minimize2, Bold, Italic, ChevronLeft, Heading2, Heading3, Link2, CodeXml, Code, ImagePlus, Quote, List, ListOrdered, ListChecks, X, ExternalLink, LoaderCircle } from '@lucide/vue'
import { state, api, upload, notify, report, useChanges, dateText, articleUrl, downloadText, type Picture, type Post, type RestoredCopy } from './state'
import { errorMessage } from '../http'
import ImageField from './ImageField.vue'

import MediaPicker from './MediaPicker.vue'
import HistoryDialog from './HistoryDialog.vue'
import { useAutosave } from './versions'

const props = defineProps<{id?:number;recover?:string}>()
const emit = defineEmits<{created:[id:number];recovered:[]}>()
const restoredCopy = ref<RestoredCopy>()
const empty = ():Post => ({
  title:'',body:'',summary:'',category:'',slug:'',cover:'',tags:[],
  pinned:false,comments_enabled:true,status:'draft',published_at:null,
})
const post = ref<Post>(empty())
const tag = ref('')
const when = ref('')
const text = ref<HTMLTextAreaElement>()
const title = ref<HTMLInputElement>()
const picker = ref<HTMLInputElement>()
const markdown = ref<HTMLInputElement>()
const choose = ref(false)
const focused = ref(false)
const historyOpen = ref(false)
const loading = ref(true)
const saving = ref(false)
const uploading = ref(0)
const preview = ref(false)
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
  ...post.value,
  tags:[...new Set([...post.value.tags,...tag.value.split(/[,，、\n]/).map(s=>s.trim()).filter(Boolean)])],
  published_at:Number.isFinite(publishAt.value) ? publishAt.value : null,
}),historyKey,modified,()=>saving.value||loading.value||!!loadError.value)
const {hint,failed} = autosave
function restore(data:Partial<Post>, copy?:RestoredCopy) {
  restoredCopy.value = copy
  const current=post.value
  post.value = {...current,...data,id:current.id,revision:current.revision,status:current.status,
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
  savedSlug.value = item.slug
  when.value = formatTime(item.published_at)
  tag.value = ''
  snapshot.value = historyKey()
}
async function load() {
  loading.value = true
  loadError.value = ''
  mode('edit')
  try {
    update(props.id ? await api<Post>('post?id='+props.id) : empty())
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
  if (event.key==='Escape') {
    if (focused.value) focused.value=false
    else if (split.value || preview.value) mode('edit')
  }
  if ((!event.ctrlKey && !event.metaKey) || event.isComposing) return
  if (event.key.toLowerCase()==='s') {
    event.preventDefault()
    if (!loading.value && !loadError.value) save(post.value.status)
  } else if (event.target===text.value && ['b','i'].includes(event.key.toLowerCase())) {
    event.preventDefault()
    format(buttons[event.key.toLowerCase()==='b'?2:3])
  }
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
function mode(next:'edit'|'preview'|'split') {
  cancelPreview()
  preview.value = next==='preview'
  split.value = next==='split' && wide.matches
  if (preview.value || split.value) void showPreview()
}
function resize() {
  if (split.value && !wide.matches) mode('edit')
}
async function showPreview() {
  const controller = new AbortController()
  renderRequest = controller
  rendering.value = true
  try {
    const data = await api<{html:string}>('preview',{body:post.value.body},controller.signal)
    if (controller.signal.aborted) return
    html.value = data.html
    await nextTick()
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
watch(()=>post.value.body,()=>{
  if (!preview.value && !split.value) return
  cancelPreview()
  previewTimer=setTimeout(showPreview,450)
})
async function save(status:Post['status']) {
  if (busy.value) return
  if (!post.value.title.trim()) {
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
    const item = await api<Post>('save',{...post.value,status,published_at:publishAt.value,copyToken,restoredCopy:restoredCopy.value})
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
watch(() => props.id,id => { if (id!==post.value.id) load() })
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
      <button class="button ghost" :disabled="busy" @click="save('draft')">{{ post.status==='published'?'转为草稿':'保存草稿' }}</button>
      <button class="button" :disabled="busy" @click="save('published')">{{ publishLabel }}</button>
    </div>
  </header>
  <div v-if="loading" class="no-items"><LoaderCircle class="spin"/>加载中…</div>
  <div v-else-if="loadError" class="no-items"><p>{{ loadError }}</p><button class="button ghost" @click="load">重新加载</button></div>
  <fieldset v-else class="desk-body editor-grid" :class="{'writer-focus':focused,'split-write':split}" :disabled="saving">
    <div class="panel editor">
      <input class="title-input" ref="title" v-model="post.title" placeholder="文章标题" maxlength="150" aria-label="文章标题">
      <div class="tool-row">
        <div class="tools" role="group" aria-label="Markdown 工具">
          <button class="icon-btn" v-for="button in buttons" :key="button.label" :title="button.label" :disabled="preview||busy" @click="format(button)">
            <component :is="button.icon"/>
          </button>
          <input hidden ref="picker" type="file" accept="image/jpeg,image/webp,image/png" aria-label="插入正文图片" @change="inline(picker?.files?.[0])">
          <button class="icon-btn" title="上传图片" :disabled="preview||busy" @click="picker?.click()"><ImagePlus/></button>
          <button class="icon-btn" title="从图片库插入" :disabled="preview||busy" @click="choose=true"><Images/></button>
          <button class="icon-btn" :title="focused?'退出专注写作':'专注写作'" @click="focused=!focused"><Minimize2 v-if="focused"/><Maximize2 v-else/></button>
        </div>
        <div class="segmented">
          <button :aria-pressed="!preview&&!split" @click="mode('edit')">编辑</button>
          <button class="split-button" :aria-pressed="split" @click="mode('split')">分栏</button>
          <button :aria-pressed="preview" :disabled="busy" @click="mode('preview')">{{ rendering&&preview?'加载中':'预览' }}</button>
        </div>
      </div>
      <div class="writing-surface">
      <textarea ref="text" @scroll="syncPosition" v-show="!preview" class="draft-body" v-model="post.body" maxlength="150000" aria-label="文章正文" :readonly="!!uploading"
        placeholder="开始写作，支持 Markdown、粘贴或拖入图片…" @paste="paste" @drop.prevent="inline($event.dataTransfer?.files[0])"></textarea>
      <div v-if="preview||split" ref="renderedBody" class="preview-copy" :aria-busy="rendering" tabindex="0" role="region" aria-label="正文预览">
        <div v-if="html" class="prose" v-html="html"></div>
        <p v-else class="muted">{{ rendering?'正在渲染…':'还没有正文' }}</p>
      </div>
      </div>
      <div class="editor-foot between">
        <span>{{ count.toLocaleString('zh-CN') }} 字</span>
        <button v-if="split&&!focused" class="subtle" @click="toSettings">发布选项</button>
        <button class="subtle" :disabled="busy" @click="historyOpen=true"><History/> 暂存与历史</button>
        <button class="error" v-if="failed" @click="autosave.sync">{{ hint }} · 重试</button>
        <span v-else>{{ uploading?'正在上传图片…':saving?'保存中…':modified?(hint||'尚未保存'):post.updated_at?'已保存于 '+ dateText(post.updated_at):'Markdown' }}</span>
      </div>
    </div>
    <aside id="publish-options" aria-label="发布选项" class="panel stack post-settings">
      <ImageField label="文章封面" v-model="post.cover" :disabled="busy" @working="working"/>
      <label class="field">分类<input v-model="post.category" list="categories" maxlength="32" placeholder="未分类"></label>
      <datalist id="categories"><option v-for="category in state.categories" :key="category">{{ category }}</option></datalist>
      <div class="field">
        <label for="tag-input">标签</label>
        <div class="tag-box">
          <button v-for="(item,index) in post.tags" :key="item" type="button" @click="post.tags.splice(index,1)" :title="'移除 '+item">{{ item }}<X/></button>
          <input id="tag-input" v-model="tag" placeholder="回车或逗号分隔" @keydown="tagKey" @blur="addTag">
        </div>
      </div>
      <label class="field">摘要<textarea v-model="post.summary" maxlength="300" rows="3" placeholder="显示在文章列表中"></textarea></label>
      <label class="field">文章地址<input v-model.trim="post.slug" maxlength="100" placeholder="留空自动生成"></label>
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
  <HistoryDialog v-if="historyOpen && !loading" :active="autosave.token()" :post="post" :initial="recover" :modified="modified" @close="closeHistory" @restore="restore"/>
</template>
