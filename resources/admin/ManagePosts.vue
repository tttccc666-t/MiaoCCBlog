<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { Plus, Search, FilePenLine, Pin, ExternalLink, Heart, MessageSquare } from '@lucide/vue'
import Pager from './Pager.vue'
import { api, articleUrl, dateText, notify, report } from './state'

interface Row {
  id:number; revision:number; title:string; slug:string; category:string; cover:string; pinned:number;
  status:'draft'|'published'; published_at:number|null; deleted_at:number|null; updated_at:number; comments:number; likes:number
}
const filters = { all:'全部', published:'已发布', draft:'草稿', scheduled:'定时', trash:'回收站' }
const filter = ref<keyof typeof filters>('all')
const query = ref('')
const applied = ref('')
const result = ref<{items:Row[],page:number,total:number,counts:Record<string,number>}>()
const busy = ref(false)
const failed = ref(false)
function status(post: Row) {
  if (post.deleted_at) return 'trash'
  if (post.status==='draft' || !post.published_at) return 'draft'
  return post.published_at > Date.now()/1000 ? 'scheduled' : 'published'
}
async function load(page = 1) {
  busy.value = true
  failed.value = false
  try {
    const params = new URLSearchParams({state:filter.value, q:applied.value, page:String(page)})
    const data = await api<NonNullable<typeof result.value>>('posts?' + params)
    if (page > 1 && !data.items.length) {
      await load(Math.max(1,Math.ceil(data.total/15)))
      return
    }
    result.value = data
  } catch (e) { report(e); failed.value = true }
  finally { busy.value = false }
}
function search() {
  if (busy.value) return
  applied.value = query.value.trim()
  load()
}
async function transition(post:Row, action:'trash'|'restore'|'draft'|'pin'|'delete') {
  const prompts = {
    trash:'将这篇文章移到回收站吗？', restore:'', pin:'',
    draft:'将文章撤回到草稿吗？', delete:'将永久删除这篇文章和它的评论、点赞。此操作无法撤销，确定删除吗？',
  }
  if (busy.value || (prompts[action] && !confirm(prompts[action]))) return
  busy.value = true
  try {
    await api('transition', {id:post.id, revision:post.revision, action})
    notify({trash:'已移到回收站',restore:'已恢复为草稿',draft:'已撤回到草稿',pin:post.pinned ? '已取消置顶':'文章已置顶',delete:'文章已永久删除'}[action])
    await load(result.value?.page)
  } catch (e) { report(e) }
  finally { busy.value = false }
}
onMounted(() => load())
</script>

<template>
  <header class="desk-top">
    <h1>文章管理</h1><a class="button" href="#new"><Plus/>写文章</a>
  </header>
  <div class="desk-body">
    <section class="panel">
      <div class="list-tools">
        <div class="filters">
          <button v-for="(title, key) in filters" :key="key" :disabled="busy" :aria-pressed="filter===key" @click="filter=key;load()">
            {{ title }} <small>{{ result?.counts[key] }}</small>
          </button>
        </div>
        <form class="post-search" @submit.prevent="search">
          <input v-model="query" type="search" maxlength="80" placeholder="搜索标题或分类" aria-label="搜索标题或分类" @search="search">
          <button class="icon-btn" :disabled="busy" aria-label="搜索"><Search/></button>
        </form>
      </div>
      <div v-if="failed" class="no-items"><button @click="load()" class="button ghost">重新加载</button></div>
      <div v-else-if="!result?.items.length" class="no-items">
        <FilePenLine/>
        <p>{{ busy ? '加载中…' : applied ? '没有找到匹配的文章' : filter==='all' ? '还没有文章' : '这里暂时没有文章' }}</p>
        <a v-if="!busy && !applied && filter==='all'" href="#new" class="subtle">写第一篇文章</a>
      </div>
      <template v-else>
        <article v-for="post in result.items" :key="post.id" class="post-row">
          <img v-if="post.cover" :src="post.cover" alt="" loading="lazy">
          <div class="post-info">
            <div class="item-heading">
              <span class="status" :class="status(post)">{{ filters[status(post)] }}</span>
              <Pin v-if="post.pinned" aria-label="置顶"/>
              <strong v-if="post.deleted_at">{{ post.title }}</strong>
              <a v-else :href="'#edit/'+post.id">{{ post.title }}</a>
            </div>
            <div class="row-meta">
              <span>{{ post.category }}</span>
              <time>{{ post.deleted_at?'移除于':post.status==='published'?'发布于':'更新于' }} {{ dateText(post.deleted_at || (post.status==='published' && post.published_at) || post.updated_at) }}</time>
              <span><Heart/> {{ post.likes }}</span><span><MessageSquare/> {{ post.comments }}</span>
            </div>
          </div>
          <div class="row-actions">
            <template v-if="post.deleted_at">
              <button @click="transition(post,'restore')">恢复为草稿</button>
              <button class="error" @click="transition(post,'delete')">永久删除</button>
            </template>
            <template v-else>
              <a v-if="status(post)==='published'" :href="articleUrl(post.slug)" target="_blank" rel="noreferrer">查看 <ExternalLink/></a>
              <a :href="'#edit/'+post.id">编辑</a>
              <button v-if="post.status==='published'" @click="transition(post,'pin')">{{ post.pinned?'取消置顶':'置顶' }}</button>
              <button v-if="post.status==='published'" @click="transition(post,'draft')">撤回</button>
              <button class="error" @click="transition(post,'trash')">移到回收站</button>
            </template>
          </div>
        </article>
        <Pager :page="result.page" :total="result.total" :busy="busy" @go="load"/>
      </template>
    </section>
  </div>
</template>
