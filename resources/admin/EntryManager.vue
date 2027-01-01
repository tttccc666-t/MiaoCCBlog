<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted, ref } from 'vue'
import { FolderSync } from '@lucide/vue'
import { vFileCards } from '../fileCards'
import { pasteShare } from './filePicker'
import { ArrowDown, ArrowUp, Plus, CircleEllipsis, ChevronLeft, ExternalLink, Trash2, Link2, Images, PanelsTopLeft, MessagesSquare } from '@lucide/vue'
import { api, dateText, notify, report, useChanges, type Picture } from './state'
import ImageField from './ImageField.vue'
import MediaPicker from './MediaPicker.vue'
import Pager from './Pager.vue'
import GeminiButton from './GeminiButton.vue'

type Kind = 'page'|'moment'
const FileDialog=defineAsyncComponent(()=>import('./FileDialog.vue'))
const fileDialog=ref(false)
interface Card { title:string; url:string; description:string; image:string }
interface Content {
  id?:number;revision?:number;title:string;slug:string;body:string;position:number;cover:string
  kind:Kind;cards:Card[];published_at:number|null
}
interface Row extends Content { id:number; revision:number; updated_at:number; deleted_at:number|null; excerpt:string }
interface Result {items:Row[];page:number;pages:number;total:number}
const props = defineProps<{kind:Kind;target?:string}>()
const emit=defineEmits<{created:[id:number]}>()
const pages = props.kind==='page'
const base=pages?'pages':'moments'
function openItem(target:number|string) {location.hash=base+'/'+target}
const label = pages?'独立页面':'说说'
const title = pages?'独立页面':'说说管理'
const content = ref<Content>()
const list = ref<Result>()
const trash = ref(false)
const busy = ref(false)
const failed = ref(false)
const uploads = ref(0)
const choose = ref(false)
const text = ref<HTMLTextAreaElement>()
const rendered = ref('')
const preview = ref(false)
const snapshot = ref('')
const modified = computed(()=>content.value && JSON.stringify(content.value)!==snapshot.value)
const disabled = computed(()=>busy.value || uploads.value>0)
const path = (item:Content) => pages ? '/page/'+encodeURIComponent(item.slug) : '/moments/'+item.id
const visibleUrl = ref('')
useChanges(()=>!!modified.value || disabled.value)
async function load(page=1) {
  busy.value=true
  failed.value=false
  try {
    const params = new URLSearchParams({kind:props.kind,page:String(page),state:trash.value?'trash':'active'})
    const data = await api<Result>('entries?'+params)
    if (page>1 && !data.items.length) {await load(Math.max(data.pages,1));return}
    list.value=data
  }catch(e){report(e);failed.value=true}
  finally{busy.value=false}
}
function switchList(target:boolean) {
  trash.value=target
  load()
}
function update(item:Content) {
  content.value=item
  visibleUrl.value=item.published_at?path(item):''
  snapshot.value=JSON.stringify(item)
  preview.value=false
  window.scrollTo(0,0)
}
function create(name='',slug='') {
  update({kind:props.kind,body:'',cover:'',title:name,slug,cards:[],position:0,published_at:null})
}
async function edit(id:number) {
  busy.value=true
  try {
    const item=await api<Content>('entry?id='+id)
    if (item.kind!==props.kind) throw new Error('找不到这条内容。')
    update(item)
  } catch(e){report(e);failed.value=true}
  finally{busy.value=false}
}
function back() {
  if (disabled.value || (modified.value && !confirm('尚有未保存的更改，确定离开吗？'))) return
  content.value=undefined
  if (props.target) location.hash=base
  else load(list.value?.page)
  window.scrollTo(0,0)
}
async function save(publish:boolean) {
  if (!content.value || disabled.value) return
  if (content.value.published_at && !publish && !confirm('这会撤下公开的'+label+'，确定继续吗？')) return
  busy.value=true
  try {
    const item=await api<Content>('entry-save',{...content.value,publish})
    const isNew=!content.value.id
    update(item)
    if (isNew && item.id) emit('created',item.id)
    notify(publish?'已发布'+label:'已保存为草稿')
  }catch(e){report(e)}
  finally{busy.value=false}
}
async function transition(row:Row,action:'trash'|'restore'|'delete') {
  if (disabled.value || (action!=='restore' && !confirm(action==='trash'?'移入回收站并从前台撤下吗？':'将永久删除这条内容，确认继续吗？'))) return
  busy.value=true
  try {
    await api('entry-transition',{id:row.id,revision:row.revision,action})
    notify({trash:'已移到回收站',restore:'已还原为草稿',delete:'已永久删除'}[action])
    await load(list.value?.page)
  }catch(e){report(e)}
  finally{busy.value=false}
}
async function showPreview() {
  if (!content.value || disabled.value) return
  busy.value=true
  try {
    const data = await api<{html:string}>('preview',{body:content.value.body})
    rendered.value=data.html
    preview.value=true
  } catch(e){report(e)}
  finally{busy.value=false}
}
function move(index:number,offset:number) {
  const cards=content.value!.cards
  const [item]=cards.splice(index,1)
  cards.splice(index+offset,0,item)
}
function insert(item:Picture) {
  if (!text.value || !content.value) return
  const name=(item.alt||item.name).replace(/([\\[\]])/g,'\\$1').replace(/\n/g,' ')
  text.value.setRangeText('\n!['+name+']('+item.path+')\n',text.value.selectionStart,text.value.selectionEnd,'end')
  content.value.body=text.value.value
}
function working(value:boolean) {uploads.value+=value?1:-1}
onMounted(()=>{
  if (props.target==='new') create()
  else if (pages && props.target==='friends') create('友链','friends')
  else if (pages && props.target==='projects') create('项目','projects')
  else if (props.target && /^\d+$/.test(props.target)) edit(Number(props.target))
  else load()
})
</script>
<template>
  <template v-if="content">
    <header class="desk-top">
      <h1><button class="icon-btn back-btn" aria-label="返回列表" @click="back" :disabled="disabled"><ChevronLeft/></button>{{ label }}</h1>
      <div class="actions">
        <a v-if="visibleUrl" :href="visibleUrl" class="icon-btn" aria-label="查看发布内容" target="_blank" rel="noreferrer"><ExternalLink/></a>
        <button class="button ghost" :disabled="disabled" @click="save(false)">{{ content.published_at?'撤回草稿':'保存草稿' }}</button>
        <button class="button" :disabled="disabled" @click="save(true)">{{ content.published_at?'更新':'发布' }}{{ pages?'页面':'说说' }}</button>
      </div>
    </header>
    <fieldset class="desk-body settings-grid" :disabled="busy">
      <div class="stack">
        <section class="panel stack">
          <template v-if="pages">
            <label class="field">页面标题<input v-model="content.title" maxlength="40" placeholder="如「我的项目」" required></label>
            <div class="field-pair">
              <label class="field">页面地址<input v-model.trim="content.slug" maxlength="80" placeholder="projects" required><small>/page/{{ content.slug }}</small></label>
              <label class="field">导航顺序<input v-model.number="content.position" type="number" min="0" max="999"><small>数值越小，位置越靠前</small></label>
            </div>
          </template>
          <div class="between">
            <strong>{{ pages?'正文':'说说内容' }}</strong>
            <GeminiButton v-show="!preview" :kind="kind" v-model="content.body" :editor="text" :disabled="disabled"/>
            <div class="segmented">
              <button :aria-pressed="!preview" @click="preview=false">编辑</button>
              <button :aria-pressed="preview" @click="showPreview">预览</button>
            </div>
          </div>
          <textarea ref="text" v-show="!preview" aria-label="内容正文" v-model="content.body" :maxlength="pages?100000:5000" rows="10" placeholder="支持 Markdown 格式"
            @paste="pasteShare($event) && notify('已忽略分享链接附带的访问码。')"></textarea>
          <div v-if="preview" class="entry-preview">
            <div v-if="rendered" class="prose" v-html="rendered" v-file-cards="rendered"></div>
            <p class="muted" v-else>暂无正文</p>
          </div>
          <div class="between" style="flex-wrap:wrap">
            <button class="subtle" @click="choose=true" :disabled="preview"><Images/> 插入图片</button>
            <button class="subtle" @click="fileDialog=true" :disabled="preview"><FolderSync/> 插入文件分享</button>
            <small class="muted">{{ content.body.length }} / {{ pages?100000:5000 }}</small>
          </div>
        </section>
        <section class="panel stack" v-if="pages">
          <div class="between">
            <h2><Link2/>链接卡片</h2>
            <button class="button ghost" :disabled="content.cards.length>=80||!!uploads" @click="content.cards.push({title:'',url:'',description:'',image:''})"><Plus/>添加卡片</button>
          </div>
          <p class="muted">用于展示友链、项目或常用网站，发布后排列在正文下方。</p>
          <div class="entry-card" v-for="(card,i) in content.cards" :key="i">
            <ImageField label="卡片图标" square v-model="card.image" @working="working"/>
            <div class="stack">
              <label class="field">名称<input v-model="card.title" maxlength="60" required></label>
              <label class="field">网址<input v-model.trim="card.url" maxlength="1000" type="url" placeholder="https://" required></label>
              <label class="field">简介<input v-model="card.description" maxlength="150"></label>
            </div>
            <div class="actions">
              <button class="icon-btn" title="上移" @click="move(i,-1)" :disabled="i===0||!!uploads"><ArrowUp/></button>
              <button class="icon-btn" title="下移" @click="move(i,1)" :disabled="i===content.cards.length-1||!!uploads"><ArrowDown/></button>
              <button class="icon-btn error" title="移除卡片" @click="content.cards.splice(i,1)" :disabled="!!uploads"><Trash2/></button>
            </div>
          </div>
        </section>
      </div>
      <section class="panel stack">
        <h2>{{ content.published_at?'已发布':'草稿' }}</h2>
        <ImageField :label="pages?'页面横幅':'说说配图'" v-model="content.cover" @working="working"/>
        <p class="muted">{{ pages?'发布后，读者可在网站导航的「更多」中找到这个页面。':'有已发布的说说时，网站导航中会自动出现说说入口。' }}</p>
        <a v-if="visibleUrl" class="subtle" target="_blank" rel="noreferrer" :href="visibleUrl">查看公开内容 <ExternalLink/></a>
      </section>
    </fieldset>
    <MediaPicker v-if="choose" @choose="insert" @close="choose=false"/>
    <FileDialog v-if="fileDialog && text" :editor="text" @close="fileDialog=false"/>
  </template>
  <template v-else>
    <header class="desk-top"><h1>{{ title }}</h1>
      <button class="button" :disabled="busy" @click="openItem('new')"><Plus/>{{ pages?'新建页面':'写说说' }}</button>
    </header>
    <div class="desk-body">
      <section class="panel">
        <div class="list-tools">
          <div class="filters">
            <button :aria-pressed="!trash" :disabled="busy" @click="switchList(false)">全部{{ pages?'页面':'说说' }}</button>
            <button :aria-pressed="trash" :disabled="busy" @click="switchList(true)">回收站</button>
          </div>
          <div class="row-actions" v-if="pages && !trash">
            <button @click="openItem('friends')"><Link2/>新建友链页</button>
            <button @click="openItem('projects')"><PanelsTopLeft/>新建项目页</button>
          </div>
        </div>
        <div class="no-items" v-if="failed"><button class="button ghost" @click="load()">重新加载</button></div>
        <div v-else-if="!list?.items.length" class="no-items">
          <MessagesSquare v-if="!pages"/><CircleEllipsis v-else/>
          <p>{{ busy?'读取中…':trash?'回收站为空':'还没有'+label }}</p>
        </div>
        <template v-else>
          <article class="post-row" v-for="row in list.items" :key="row.id">
            <div class="post-info">
              <div class="item-heading">
                <span class="status" :class="{published:!trash&&row.published_at}">{{ trash?'已移除':row.published_at?'已发布':'草稿' }}</span>
                <button class="entry-title" :disabled="busy||trash" @click="openItem(row.id)">{{ row.title||row.excerpt||(row.published_at?'图片说说':'未命名草稿') }}</button>
              </div>
              <div class="row-meta"><span>更新于 {{ dateText(row.updated_at) }}</span><span v-if="pages">{{ path(row) }} · 顺序 {{ row.position }}</span></div>
            </div>
            <div class="row-actions">
              <template v-if="trash">
                <button :disabled="busy" @click="transition(row,'restore')">恢复草稿</button>
                <button class="error" :disabled="busy" @click="transition(row,'delete')">永久删除</button>
              </template>
              <template v-else>
                <a v-if="row.published_at" target="_blank" rel="noreferrer" :href="path(row)">查看<ExternalLink/></a>
                <button :disabled="busy" @click="openItem(row.id)">编辑</button>
                <button :disabled="busy" @click="transition(row,'trash')" class="error">移到回收站</button>
              </template>
            </div>
          </article>
          <Pager :total="list.total" :page="list.page" :size="12" :busy="busy" @go="load"/>
        </template>
      </section>
    </div>
  </template>
</template>
