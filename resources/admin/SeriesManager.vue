<script setup lang="ts">
import { computed, ref, watch, onMounted, onBeforeUnmount } from 'vue'
import { ArrowDown, ArrowUp, ChevronLeft, Download, ExternalLink, GripVertical, LibraryBig, Pin, Plus, SquarePen, X } from '@lucide/vue'
import { api, dateText, notify, report, state, useChanges } from './state'
import { seriesState, chapterStatus, chapterLimit, seriesPath, type Chapter, type SeriesOption } from './series'
import { errorMessage } from '../http'
import GeminiButton from './GeminiButton.vue'
import ImageField from './ImageField.vue'
import ChapterPicker from './ChapterPicker.vue'
import Pager from './Pager.vue'

interface Series extends SeriesOption {
  revision:number; slug:string; summary:string; cover:string; pinned:number|boolean; updated_at:number
}
interface Row extends Series {total:number;visible:number;deleted_at:number|null}
interface Record extends Series {items:Chapter[]}
const props=defineProps<{target?:string}>()
const emit=defineEmits<{created:[id:number]}>()
const filters={all:'全部专栏',...seriesState,trash:'回收站'}
const filter=ref<keyof typeof filters>('all')
const query=ref('')
const page=ref(1)
const rows=ref<Row[]>([])
const list=computed(()=>rows.value.filter(row=>{
  const match=row.deleted_at?filter.value==='trash':filter.value==='all'||filter.value===row.status
  return match && (row.title+' '+row.slug).toLowerCase().includes(query.value.trim().toLowerCase())
}))
watch([filter,query],()=>page.value=1)
const form=ref<Record>()
const summary=ref<HTMLTextAreaElement>()
const choosing=ref(false)
const loading=ref(false)
const busy=ref(false)
const pictures=ref(true)
const exporting=ref(false)
const uploading=ref(false)
const error=ref('')
const snapshot=ref('')
const publicUrl=ref('')
const visible=computed(()=>form.value?.items.filter(item=>chapterStatus(item)==='已发布').length||0)
const modified=computed(()=>!!form.value && JSON.stringify(form.value)!==snapshot.value)
const disabled=computed(()=>busy.value||uploading.value||exporting.value)
const controller=new AbortController()
useChanges(()=>modified.value||disabled.value)

function update(item:Record) {
  form.value={...item,pinned:!!item.pinned}
  publicUrl.value=item.status!=='draft'&&visible.value?seriesPath(item.slug):''
  snapshot.value=JSON.stringify(form.value)
}
async function load() {
  error.value=''
  loading.value=true
  try {
    if (props.target==='new') {
      update({id:0,revision:0,title:'',summary:'',status:'draft',slug:'',cover:'',pinned:false,items:[],updated_at:0})
    } else if (props.target) {
      update(await api<Record>('series-edit?id='+encodeURIComponent(props.target),undefined,controller.signal))
    } else {
      rows.value=await api<Row[]>('series',undefined,controller.signal)
      page.value=Math.min(page.value,Math.max(1,Math.ceil(list.value.length/15)))
    }
  } catch(e) {error.value=errorMessage(e)}
  finally {loading.value=false}
}
async function save() {
  const item=form.value
  if (!item || disabled.value) return
  if (!item.title.trim()) {notify('请填写专栏名称。',true);return}
  if (publicUrl.value && (item.status==='draft'||!visible.value) && !confirm('保存后将隐藏公开目录和订阅，文章仍可独立访问。继续保存吗？')) return
  busy.value=true
  try {
    const {id,revision,title,summary,slug,cover,status,pinned}=item
    const result=await api<Record>('series-save',{id,revision,title,summary,slug,cover,status,pinned,posts:item.items.map(post=>post.id)})
    if (controller.signal.aborted) return
    update(result)
    if (!id) emit('created',result.id)
    notify(result.status==='draft'?'专栏草稿已保存':visible.value?'专栏已保存':'已保存，有公开文章后将显示专栏')
  } catch(e) {report(e)}
  finally {busy.value=false}
}
async function download() {
  if (!form.value || modified.value || disabled.value || !publicUrl.value) return
  const {id,revision,title}=form.value
  exporting.value=true
  try {
    const book=await api<Blob>('series-epub',{id,revision,pictures:pictures.value},controller.signal,
      response=>response.blob(),'application/epub+zip')
    const link=document.createElement('a')
    link.href=URL.createObjectURL(book)
    link.download=title.replace(/[\\/:*?"<>|]/g,'_')+'.epub'
    link.click()
    setTimeout(()=>URL.revokeObjectURL(link.href),30000)
    notify('已生成 EPUB 电子书')
  } catch(e) {if(!controller.signal.aborted) report(e)}
  finally {exporting.value=false}
}
async function transition(row:Row,action:'trash'|'restore'|'purge') {
  if (busy.value) return
  if (action==='trash'&&!confirm('将「'+row.title+'」移入回收站？目录将隐藏，文章仍保留。')) return
  if (action==='purge'&&!confirm('永久删除「'+row.title+'」和章节顺序？文章会保留，删除后无法恢复专栏。')) return
  busy.value=true
  try {
    await api('series-transition',{id:row.id,revision:row.revision,action})
    notify({trash:'已移到回收站',restore:'已恢复为专栏草稿',purge:'已删除专栏，文章已保留'}[action])
    if (action==='restore') filter.value='draft'
    await load()
  } catch(e) {report(e)}
  finally {busy.value=false}
}
function keydown(e:KeyboardEvent) {
  if (form.value && (e.ctrlKey||e.metaKey) && e.key.toLowerCase()==='s' && !e.isComposing) {
    e.preventDefault()
    if (!document.querySelector('dialog[open]')) save()
  }
}
onMounted(()=>{ load(); window.addEventListener('keydown',keydown) })
onBeforeUnmount(()=>{controller.abort();window.removeEventListener('keydown',keydown)})
const dragged=ref<number>()
const over=ref<number>()
const changes=ref('')
function move(from:number|undefined,to:number) {
  const items=form.value?.items
  if (from===undefined||!items||from===to||!items[from]||!items[to]||disabled.value) return
  const item=items.splice(from,1)[0]
  items.splice(to,0,item)
  changes.value='《'+item.title+'》已移至第 '+(to+1)+' 篇'
}
function remove(index:number) {
  const item=form.value?.items.splice(index,1)[0]
  if (item) changes.value='《'+item.title+'》已移出目录，文章仍保留'
}
function add(items:Chapter[]) {
  form.value?.items.push(...items)
  changes.value='已加入 '+items.length+' 篇文章'
  choosing.value=false
}
function drag(e:DragEvent,i:number) {
  dragged.value=i
  if (e.dataTransfer) {
    e.dataTransfer.effectAllowed='move'
    e.dataTransfer.setData('text/plain',String(i))
  }
}
function stop() { dragged.value=over.value=undefined }
</script>

<template>
  <header class="desk-top">
    <h1 v-if="target"><a class="icon-btn back-btn" aria-label="返回专栏列表" href="#series"><ChevronLeft/></a>{{ target==='new'?'新建专栏':'编辑专栏' }}</h1>
    <h1 v-else>专栏管理</h1>
    <div v-if="form" class="actions">
      <a class="icon-btn" v-if="publicUrl" :href="publicUrl" title="查看公开专栏" aria-label="查看公开专栏" target="_blank" rel="noreferrer"><ExternalLink/></a>
      <button class="button" :disabled="disabled" @click="save">{{ busy?'保存中…':'保存专栏' }}</button>
    </div>
    <a class="button" v-else-if="!target" href="#series/new"><Plus/>新建专栏</a>
  </header>
  <div class="desk-body" v-if="error"><section class="panel no-items">
    <p role="alert">{{ error }}</p><button class="button ghost" @click="load">重新加载</button>
  </section></div>
  <p class="desk-body muted" role="status" v-else-if="loading">加载中…</p>
  <fieldset v-else-if="form" class="desk-body settings-grid series-edit" :disabled="busy">
    <div class="stack">
      <section class="panel stack">
        <label class="field">专栏名称<input maxlength="80" v-model="form.title" placeholder="给这组文章起个名字" required></label>
        <div class="field">
          <div class="between">
            <label for="series-summary">专栏简介</label>
            <GeminiButton kind="series" :editor="summary" v-model="form.summary" :disabled="disabled"/>
          </div>
          <textarea ref="summary" id="series-summary" rows="3" maxlength="300" v-model="form.summary" placeholder="读者可以从这个专栏学到什么？"></textarea>
        </div>
      </section>
      <section class="panel order-editor">
        <div class="between">
          <h2>章节顺序 <small>{{ form.items.length }} 篇</small></h2>
          <button type="button" class="button ghost" @click="choosing=true" :disabled="disabled||form.items.length>=chapterLimit"><Plus/>添加文章</button>
        </div>
        <p class="muted" v-if="!form.items.length">添加已有文章，或保存专栏后写第一篇。每篇文章只能加入一个专栏。</p>
        <p class="muted" v-else>用箭头<span class="drag-tip">或拖动手柄</span>排序。移出目录会保留原文。</p>
        <div class="order-live" role="status">{{ changes }}</div>
        <ol v-if="form.items.length" aria-label="章节顺序">
          <li v-for="(item,i) in form.items" :key="item.id" :class="{moving:dragged===i,over:over===i&&dragged!==undefined}"
            @dragover.prevent="over=i" @drop.prevent="move(dragged,i);stop()" @dragend="stop">
            <span class="order-grip" draggable="true" aria-hidden="true" @dragstart="drag($event,i)"><GripVertical/></span>
            <span class="order-no">{{ String(i+1).padStart(2,'0') }}</span>
            <div class="chapter-label">
              <span v-if="item.deleted_at">{{ item.title }}</span>
              <a v-else :href="'#edit/'+item.id">{{ item.title }}</a>
              <small :class="{success:chapterStatus(item)==='已发布'}">{{ chapterStatus(item) }}<template v-if="item.published_at&&!item.deleted_at"> · {{ dateText(item.published_at) }}</template></small>
            </div>
            <div class="actions">
              <button type="button" class="icon-btn" :aria-label="'上移 · '+item.title" title="上移" :disabled="!i" @click="move(i,i-1)"><ArrowUp/></button>
              <button type="button" class="icon-btn" :aria-label="'下移 · '+item.title" title="下移" :disabled="i===form.items.length-1" @click="move(i,i+1)"><ArrowDown/></button>
              <button type="button" class="icon-btn error" :aria-label="'移出目录 · '+item.title" title="移出目录" @click="remove(i)"><X/></button>
            </div>
          </li>
        </ol>
        <a v-if="form.id && form.items.length<chapterLimit" class="subtle write-chapter" :href="'#new/series/'+form.id"><SquarePen/> 写新章节</a>
      </section>
    </div>
    <aside class="stack">
      <section class="panel stack">
      <div class="between"><h2>发布选项</h2><small class="muted">{{ modified?'有未保存的更改':form.id?'已保存':'新专栏' }}</small></div>
      <label class="field">专栏状态
        <select v-model="form.status"><option v-for="(label,value) in seriesState" :key="value" :value="value">{{ label }}</option></select>
        <small>{{ form.status==='draft'?'目录仅自己可见，已发表的文章仍可独立访问。':visible?'目录中将展示 '+visible+' 篇已发布文章。':'至少有一篇文章公开后，专栏才会显示。' }}</small>
      </label>
      <ImageField label="专栏封面" v-model="form.cover" :disabled="disabled" @working="uploading=$event"/>
      <label class="field">专栏地址<input v-model.trim="form.slug" maxlength="80" placeholder="留空自动生成">
        <small>{{ form.slug?'/series/'+form.slug:'文字、数字、短横线或下划线' }}</small>
      </label>
      <label class="toggle">置顶专栏<input role="switch" type="checkbox" v-model="form.pinned"></label>
      </section>
      <section class="panel stack book-export" v-if="publicUrl && state.epub">
        <h2>电子书</h2>
        <p class="muted">{{ modified?'有未保存的更改，请先保存专栏。':'按目录顺序导出已公开的章节。外站图片以文字说明代替。' }}</p>
        <label class="toggle">包含本站插图<input type="checkbox" role="switch" v-model="pictures" :disabled="disabled"></label>
        <button class="button ghost" :disabled="disabled||modified" @click="download" type="button"><Download/>{{ exporting?'生成中…':'导出 EPUB' }}</button>
      </section>
    </aside>
    <ChapterPicker v-if="choosing" :id="form.id" :items="form.items" @close="choosing=false" @add="add"/>
  </fieldset>
  <div v-else class="desk-body">
    <section class="panel">
      <div class="list-tools">
        <div class="filters">
          <button v-for="(name,key) in filters" :key="key" :aria-pressed="filter===key" @click="filter=key">{{ name }}</button>
        </div>
        <input type="search" class="series-query" v-model="query" placeholder="搜索专栏名称或地址" aria-label="搜索专栏" maxlength="80">
      </div>
      <div v-if="!list.length" class="no-items">
        <LibraryBig/>
        <p>{{ query?'未找到匹配的专栏':filter==='trash'?'回收站为空':filter==='all'?'还没有专栏':'这个状态下还没有专栏' }}</p>
        <a v-if="filter==='all'&&!query" class="subtle" href="#series/new">创建第一个专栏</a>
      </div>
      <article class="post-row" v-for="row in list.slice((page-1)*15,page*15)" :key="row.id">
        <img v-if="row.cover" :src="row.cover" alt="" loading="lazy">
        <div class="post-info">
          <div class="item-heading">
            <span class="status" :class="{published:row.status!=='draft'&&row.visible}">{{ row.deleted_at?'已移除':seriesState[row.status] }}</span>
            <Pin v-if="row.pinned" aria-label="置顶"/>
            <span v-if="row.deleted_at">{{ row.title }}</span><a v-else :href="'#series/'+row.id">{{ row.title }}</a>
          </div>
          <div class="row-meta"><span>收录 {{ row.total }} 篇 · 目录公开 {{ row.status==='draft'?0:row.visible }} 篇</span><span>更新于 {{ dateText(row.updated_at) }}</span></div>
        </div>
        <div class="row-actions" v-if="row.deleted_at">
          <button @click="transition(row,'restore')" :disabled="busy">恢复为草稿</button>
          <button class="error" @click="transition(row,'purge')" :disabled="busy">永久删除</button>
        </div>
        <div class="row-actions" v-else>
          <a v-if="row.visible&&row.status!=='draft'" :href="seriesPath(row.slug)" target="_blank" rel="noreferrer">查看 <ExternalLink/></a>
          <a :href="'#series/'+row.id">编辑</a>
          <button class="error" @click="transition(row,'trash')" :disabled="busy">移到回收站</button>
        </div>
      </article>
      <Pager :page="page" :total="list.length" :busy="busy" @go="page=$event"/>
    </section>
  </div>
</template>
