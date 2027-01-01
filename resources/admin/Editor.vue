<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Bold, Italic, ChevronLeft, Heading2, Heading3, Link2, CodeXml, ImagePlus, Quote, List, ListOrdered, X, ExternalLink, LoaderCircle } from '@lucide/vue'
import { state, api, upload, notify, report, useChanges, dateText, articleUrl, type Post } from './state'
import { errorMessage } from '../http'
import ImageField from './ImageField.vue'

const props = defineProps<{id?:number}>()
const emit = defineEmits<{created:[id:number]}>()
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
  { icon:CodeXml, label:'代码块', prefix:fence+'\n', suffix:'\n'+fence, line:true },
  { icon:Quote, label:'引用', prefix:'> ', line:true },
  { icon:List, label:'无序列表', prefix:'- ', line:true },
  { icon:ListOrdered, label:'有序列表', prefix:'1. ', line:true },
]
function update(item:Post) {
  post.value = item
  savedSlug.value = item.slug
  when.value = formatTime(item.published_at)
  tag.value = ''
  snapshot.value = historyKey()
}
async function load() {
  loading.value = true
  loadError.value = ''
  preview.value = false
  try {
    update(props.id ? await api<Post>('post?id='+props.id) : empty())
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
function format(button:typeof buttons[number]) {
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
async function showPreview() {
  if (rendering.value || preview.value) return
  rendering.value = true
  try {
    const data = await api<{html:string}>('preview',{body:post.value.body})
    html.value = data.html
    preview.value = true
    await nextTick()
    if (document.querySelector('.editor .prose pre code[class*=language-]')) {
      const { highlight } = await import('../syntax')
      highlight()
    }
  } catch (e) { report(e) }
  finally { rendering.value = false }
}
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
    const item = await api<Post>('save',{...post.value,status,published_at:publishAt.value})
    update(item)
    if (!props.id) emit('created',item.id!)
    if (!state.categories.includes(item.category)) state.categories.push(item.category)
    notify(status==='draft' ? '草稿已保存' : scheduled.value ? '已安排在 '+dateText(item.published_at!)+' 发布' : '文章已发布')
  } catch (e) { report(e) }
  finally { saving.value = false }
}
watch(() => props.id,id => { if (id!==post.value.id) load() })
onMounted(() => {
  window.addEventListener('keydown',shortcut)
  load()
})
onBeforeUnmount(() => window.removeEventListener('keydown',shortcut))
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
  <fieldset v-else class="desk-body editor-grid" :disabled="saving">
    <div class="panel editor">
      <input class="title-input" ref="title" v-model="post.title" placeholder="文章标题" maxlength="150" aria-label="文章标题">
      <div class="tool-row">
        <div class="tools" role="group" aria-label="Markdown 工具">
          <button class="icon-btn" v-for="button in buttons" :key="button.label" :title="button.label" :disabled="preview||busy" @click="format(button)">
            <component :is="button.icon"/>
          </button>
          <input hidden ref="picker" type="file" accept="image/jpeg,image/webp,image/png" aria-label="插入正文图片" @change="inline(picker?.files?.[0])">
          <button class="icon-btn" title="上传图片" :disabled="preview||busy" @click="picker?.click()"><ImagePlus/></button>
        </div>
        <div class="segmented">
          <button :aria-pressed="!preview" @click="preview=false">编辑</button>
          <button :aria-pressed="preview" :disabled="rendering||busy" @click="showPreview">{{ rendering?'加载中':'预览' }}</button>
        </div>
      </div>
      <textarea ref="text" v-show="!preview" class="draft-body" v-model="post.body" maxlength="150000" aria-label="文章正文" :readonly="!!uploading||rendering"
        placeholder="开始写作，支持 Markdown、粘贴或拖入图片…" @paste="paste" @drop.prevent="inline($event.dataTransfer?.files[0])"></textarea>
      <div v-if="preview" class="preview-copy">
        <div v-if="html" class="prose" v-html="html"></div>
        <p v-else class="muted">还没有正文</p>
      </div>
      <div class="editor-foot between">
        <span>{{ count.toLocaleString('zh-CN') }} 字</span>
        <span>{{ uploading?'正在上传图片…':saving?'保存中…':modified?'尚未保存':post.updated_at?'已保存于 '+ dateText(post.updated_at):'Markdown' }}</span>
      </div>
    </div>
    <aside aria-label="发布选项" class="panel stack post-settings">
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
      <small v-if="!state.config.comments" class="muted">站点评论总开关已关闭。</small>
    </aside>
  </fieldset>
</template>
