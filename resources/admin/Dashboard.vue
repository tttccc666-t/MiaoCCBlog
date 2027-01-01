<script setup lang="ts">
import { onMounted, ref, computed } from 'vue'
import { ArrowRight, ArrowUpRight, ChartNoAxesCombined, FileText, FilePenLine, Heart, MessagesSquare, Image, Plus, Clock3, History, Send, PanelsTopLeft, PenLine } from '@lucide/vue'
import { state, api, report, dateText, humanSize, articleUrl, type WorkCopy } from './state'
type Recent = {id:number;title:string;status:string;updated_at:number;published_at:number|null}
type Overview = {
  published:number;characters:number;drafts:number;scheduled:number;images:number;bytes:number;likes:number;messages:number;pending:number
  recent:Recent[];copies:WorkCopy[];days:Record<string,number>;popular:{title:string;slug:string;views:number}[]
}
const overview = ref<Overview>()
const busy = ref(false)
const dates = computed(()=>Object.entries(overview.value?.days || {}))
const total = computed(()=>dates.value.reduce((n,[,v])=>n+v,0))
const max = computed(()=>Math.max(1,...dates.value.map(([,v])=>v)))
const fmt = (count:number)=>count.toLocaleString('zh-CN')
const status = (post:Recent)=>post.status==='draft'?'草稿':post.published_at!>Date.now()/1000?'定时':'已发布'
async function load() {
  busy.value=true
  try {
    overview.value = await api<Overview>('overview')
    state.pending=overview.value.pending
  } catch(e) { report(e) }
  finally { busy.value=false }
}
onMounted(load)
</script>
<template>
  <header class="desk-top"><h1>站点总览</h1><a href="#new" class="button"><Plus/>写文章</a></header>
  <div v-if="overview" class="desk-body stack dashboard">
    <div class="stats">
      <a href="#posts" class="panel"><FileText/><span>已发布文章</span><strong>{{ fmt(overview.published) }}</strong><small>{{ fmt(overview.characters) }} 个字符</small></a>
      <a href="#posts" class="panel"><FilePenLine/><span>草稿</span><strong>{{ fmt(overview.drafts) }}</strong><small>{{ overview.scheduled }} 篇待定时发布</small></a>
      <a href="#messages" class="panel"><MessagesSquare/><span>待审核</span><strong>{{ fmt(overview.pending) }}</strong><small>已通过 {{ fmt(overview.messages) }} 条</small></a>
      <a href="#posts" class="panel"><Heart/><span>文章获赞</span><strong>{{ fmt(overview.likes) }}</strong><small>公开文章合计</small></a>
    </div>
    <div class="dashboard-columns">
      <div class="stack">
        <section class="panel">
          <div class="between"><h2><Clock3/>最近编辑</h2><a class="subtle" href="#posts">全部文章 <ArrowRight/></a></div>
          <div class="desk-empty" v-if="!overview.recent.length">
            <PenLine/><h3>还没有文章</h3><p class="muted">可以从一份 Markdown 草稿开始。</p>
            <a class="button ghost" href="#new">写第一篇文章</a>
          </div>
          <a v-for="post in overview.recent" :key="post.id" class="dash-row" :href="'#edit/'+post.id">
            <span class="status" :class="{published:status(post)==='已发布',scheduled:status(post)==='定时'}">{{ status(post) }}</span>
            <strong>{{ post.title }}</strong><small>{{ dateText(post.updated_at) }}</small><ArrowUpRight/>
          </a>
        </section>
        <section class="panel" v-if="overview.copies.length">
          <h2><History/>自动暂存 <small>· {{ overview.copies.length }}</small></h2>
          <div class="copy-list">
            <a v-for="item in overview.copies" :key="item.token" class="dash-row" :href="(item.post_id?'#edit/'+item.post_id:'#new')+'/recover/'+item.token">
              <strong>{{ item.title || '未命名文章' }}</strong><small>{{ dateText(item.saved_at) }}</small><ArrowRight/>
            </a>
          </div>
        </section>
        <section class="panel">
          <div class="between"><h2><ChartNoAxesCombined/>近 14 天访问</h2><strong v-if="state.config.analytics">{{ fmt(total) }} 次</strong></div>
          <div v-if="state.config.analytics" class="visits" role="list" aria-label="每日浏览次数">
            <div v-for="([day,views],i) in dates" :key="day" role="listitem" :title="day+' · '+views+' 次'" :aria-label="day+' 浏览 '+views+' 次'">
              <small v-if="views">{{ fmt(views) }}</small>
              <i :style="{height:Math.max(2,views/max*100)+'px'}"></i>
              <span>{{ i%3===0 || i===13 ? day.slice(5).replace('-','/') : '' }}</span>
            </div>
          </div>
          <template v-if="state.config.analytics && overview.popular.length">
            <h3>热门文章</h3>
            <a v-for="post in overview.popular" :key="post.slug" class="dash-row" :href="articleUrl(post.slug)" target="_blank" rel="noreferrer">
              <strong>{{ post.title }}</strong><small>{{ fmt(post.views) }} 次</small><ArrowUpRight/>
            </a>
          </template>
          <p class="muted" v-else-if="!state.config.analytics">访问统计已关闭。可在<a class="subtle" href="#settings">站点设置</a>开启浏览量统计。</p>
          <p class="muted" v-else-if="!total">页面在前台可见 2 秒后计数。暂无浏览记录。</p>
        </section>
      </div>
      <div class="stack">
        <section class="panel">
          <h2>快速操作</h2>
          <div class="quick-actions">
            <a href="#moments"><Send/>写说说<ArrowRight/></a>
            <a href="#pages"><PanelsTopLeft/>管理独立页面<ArrowRight/></a>
            <a href="#images"><Image/>上传图片<ArrowRight/></a>
            <a href="#messages"><MessagesSquare/>审核留言<ArrowRight/></a>
          </div>
        </section>
        <section class="panel">
          <h2>站点状态</h2>
          <a class="dash-row" href="#images"><strong>图片库</strong><small>{{ overview.images }} 张 · {{ humanSize(overview.bytes) }}</small></a>
          <a class="dash-row" href="#account"><strong>两步验证</strong><span class="status" :class="{published:state.security.enabledAt}">{{ state.security.enabledAt ? '已开启':'未开启' }}</span></a>
          <a class="dash-row" href="#settings"><strong>评论</strong><span class="status" :class="{published:state.config.comments}">{{ state.config.comments?'开启':'关闭' }}</span></a>
          <a class="dash-row" href="#settings"><strong>留言板</strong><span class="status" :class="{published:state.config.guestbook}">{{ state.config.guestbook?'开启':'关闭' }}</span></a>
        </section>
      </div>
    </div>
  </div>
  <div v-else class="no-items"><p v-if="busy">读取站点信息…</p><button v-else class="button ghost" @click="load">重试</button></div>
</template>
