<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted, onBeforeUnmount, ref } from 'vue'
import { ArrowRight, ArrowUpRight, Bookmark, ChevronRight, FileText, FilePenLine, Heart, MessagesSquare, Image,
  CalendarClock, Plus, History, Send, PanelTop, Pencil, Inbox, Volume2, VolumeX, Sun, Moon } from '@lucide/vue'
import type { EntryCopy, EntryKind } from './entries'
import { state, api, report, dateText, humanSize, articleUrl, pendingUpload, rememberEntry, updatingBookmark, type WorkCopy } from './state'
import { night, toggleTheme } from './navigation'
import { preferences, play } from '../feedback'
import VisitsChart from './Visits.vue'
import { formatCount as fmt, type Visits } from './visits'

defineEmits<{sound:[]}>()
type Recent = {id:number;kind?:EntryKind;title:string;status:string;updated_at:number;published_at:number|null}
type Overview = Visits & {
  published:number;characters:number;drafts:number;scheduled:number;images:number;bytes:number;likes:number;messages:number;pending:number
  recent:Recent[];copies:WorkCopy[];popular:{title:string;slug:string;views:number}[]
  recentEntries:Recent[];entryCopies:(EntryCopy & {kind:EntryKind})[]
  upcoming:{kind:EntryKind|'post';id:number;title:string;published_at:number}[]
}
const overview = ref<Overview>()
const names={page:'页面',moment:'说说',post:'文章'}
function editor(kind:EntryKind|'post'='post',id:number|null) {
  return kind==='post'?(id?'#edit/'+id:'#new'):(kind==='page'?'#pages/':'#moments/')+(id||'new')
}
const recent=computed(()=>[...overview.value?.recent||[],...overview.value?.recentEntries||[]]
  .sort((a,b)=>b.updated_at-a.updated_at).slice(0,5))
const allCopies=ref(false)
const copies=computed(()=>[...overview.value?.copies||[],...overview.value?.entryCopies||[]].map(item=>{
  const kind='kind' in item?item.kind:'post'
  const href=editor(kind,'entry_id' in item?item.entry_id:item.post_id)+'/recover/'+item.token
  return {...item,href,type:names[kind]}
}).sort((a,b)=>b.saved_at-a.saved_at))
const Diagnostics = defineAsyncComponent(()=>import('./Diagnostics.vue'))
const inspecting = ref(false)
const busy = ref(false)
const files=ref<HTMLInputElement>()
const status = (post:Recent)=>post.status==='draft'?'草稿':post.published_at!>Date.now()/1000?'定时':'已发布'
const controller=new AbortController()
async function load(range=14) {
  if (busy.value || range===overview.value?.range) return
  busy.value=true
  if (overview.value) void play('tap')
  try {
    overview.value = await api<Overview>('overview?range='+range,undefined,controller.signal)
    state.pending=overview.value.pending
  } catch(e) { if (!controller.signal.aborted) report(e) }
  finally { busy.value=false }
}
function uploadImages() {
  if (!files.value?.files?.length) return
  pendingUpload.value=files.value.files
  location.hash='images'
}
onMounted(()=>load())
onBeforeUnmount(()=>controller.abort())
</script>
<template>
  <header class="desk-top">
    <h1>站点总览</h1>
    <div class="actions dash-tools">
      <button class="icon-btn" aria-label="音效与动效" title="音效与动效" aria-haspopup="dialog" @click="$emit('sound')">
        <Volume2 v-if="preferences.enabled"/><VolumeX v-else/>
      </button>
      <button class="icon-btn" :aria-label="night?'切换浅色模式':'切换深色模式'" :title="night?'切换浅色模式':'切换深色模式'" @click="toggleTheme">
        <Sun v-if="night"/><Moon v-else/>
      </button>
      <a href="#new" class="button"><Plus/>写文章</a>
    </div>
  </header>
  <div v-if="overview" class="desk-body dashboard">
    <aside class="shortcut-prompt" v-if="state.bookmark===null">
      <Bookmark/><span>在个人设备上记住入口，下次长按站点头像即可打开后台。</span>
      <button class="subtle" :disabled="updatingBookmark" @click="rememberEntry(true)">记住入口</button>
      <button class="subtle" :disabled="updatingBookmark" @click="rememberEntry(false)">不再提示</button>
    </aside>
    <div class="panel stats">
      <a href="#posts/published"><div><FileText/>已发布文章</div><p><strong>{{ fmt(overview.published) }}</strong>{{ fmt(overview.characters) }} 字</p></a>
      <div>
        <a href="#posts/draft"><Pencil/>草稿</a>
        <p><a href="#posts/draft" :aria-label="'查看草稿 '+fmt(overview.drafts)+' 篇'"><strong>{{ fmt(overview.drafts) }}</strong></a>
          <a href="#posts/scheduled" :aria-label="fmt(overview.scheduled)+' 篇定时文章'">{{ fmt(overview.scheduled) }} 篇定时</a></p>
      </div>
      <a href="#messages"><div><Inbox/>待审核</div><p><strong>{{ fmt(overview.pending) }}</strong>已通过 {{ fmt(overview.messages) }} 条</p></a>
      <a href="#posts/published"><div><Heart/>文章获赞</div><p><strong>{{ fmt(overview.likes) }}</strong></p></a>
    </div>
    <VisitsChart :data="overview" :busy="busy" @range="load"/>
    <section class="panel quick-actions">
      <h2>快捷操作</h2>
      <a href="#moments/new"><Send/>写说说<ChevronRight/></a>
      <a href="#pages/new"><PanelTop/>新建页面<ChevronRight/></a>
      <input ref="files" type="file" multiple hidden aria-label="选择上传图片" accept="image/jpeg,image/png,image/webp" @change="uploadImages">
      <button @click="files?.click()"><Image/>上传图片<ChevronRight/></button>
      <a href="#messages"><MessagesSquare/>审核留言<ChevronRight/></a>
    </section>
    <section class="panel recently">
      <div class="between"><h2>最近编辑</h2><a class="subtle" href="#posts">全部文章 <ArrowRight/></a></div>
      <div class="dash-empty" v-if="!recent.length">
        <FilePenLine/><h3>还没有文章</h3><a class="subtle" href="#new">写第一篇文章</a>
      </div>
      <a v-for="post in recent" :key="editor(post.kind,post.id)" class="dash-row" :href="editor(post.kind,post.id)">
        <span class="status" :class="{published:status(post)==='已发布',scheduled:status(post)==='定时'}">{{ status(post) }}</span>
        <strong>{{ names[post.kind||'post'] }} · {{ post.title || '未命名' }}</strong><small>{{ dateText(post.updated_at) }}</small><ArrowUpRight/>
      </a>
    </section>
    <section class="panel health">
      <div class="between"><h2>站点状态</h2><button class="subtle" aria-haspopup="dialog" @click="inspecting=true">版本与自检 <ArrowRight/></button></div>
      <a class="dash-row" href="#images" :title="'已占用 '+humanSize(overview.bytes)"><strong>图片库</strong><small>{{ fmt(overview.images) }} 张</small></a>
      <a class="dash-row" href="#account"><strong>两步验证</strong><small :class="{'status-dot':true,on:state.security.enabledAt}">{{ state.security.enabledAt?'已开启':'未开启' }}</small></a>
      <a class="dash-row" href="#settings"><strong>评论</strong><small class="status-dot" :class="{on:state.config.comments}">{{ state.config.comments?'已开启':'已关闭' }}</small></a>
      <a class="dash-row" href="#settings"><strong>留言板</strong><small class="status-dot" :class="{on:state.config.guestbook}">{{ state.config.guestbook?'已开启':'已关闭' }}</small></a>
    </section>
    <section class="panel dash-copies" v-if="copies.length">
      <div class="between"><h2><History/>自动暂存 <small>· {{ copies.length }}</small></h2>
        <button v-if="copies.length>5" class="subtle" @click="allCopies=!allCopies">{{ allCopies?'收起':'展开全部' }}</button>
      </div>
      <a v-for="item in allCopies?copies:copies.slice(0,5)" :key="item.href" class="dash-row" :href="item.href">
        <strong>{{ item.type }} · {{ item.title || '未命名' }}</strong><small>{{ dateText(item.saved_at) }}</small><ArrowRight/>
      </a>
    </section>
    <section class="panel upcoming" v-if="overview.upcoming.length">
      <h2><CalendarClock/>即将发布 <small>· 北京时间</small></h2>
      <a v-for="item in overview.upcoming" :key="editor(item.kind,item.id)" class="dash-row" :href="editor(item.kind,item.id)">
        <strong>{{ names[item.kind] }} · {{ item.title||'未命名' }}</strong><small>{{ dateText(item.published_at) }}</small><ArrowRight/>
      </a>
    </section>
    <section class="panel" v-if="state.config.analytics && overview.popular.length">
      <h2>热门文章 <small>· 近 {{ overview.range }} 天</small></h2>
      <a v-for="post in overview.popular" :key="post.slug" class="dash-row" :href="articleUrl(post.slug)" target="_blank" rel="noreferrer">
        <strong>{{ post.title }}</strong><small>{{ fmt(post.views) }} 次</small><ArrowUpRight/>
      </a>
    </section>
  </div>
  <div v-else class="no-items"><p v-if="busy">读取站点信息…</p><button v-else class="button ghost" @click="load()">重试</button></div>
  <Diagnostics v-if="inspecting" @close="inspecting=false"/>
</template>
