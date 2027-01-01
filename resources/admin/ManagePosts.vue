<script setup lang="ts">
import { ref, computed, defineAsyncComponent, onBeforeUnmount, watch } from 'vue'
import { BookOpen } from '@lucide/vue'
import { Plus, LibraryBig, Search, FilePenLine, Pin, ExternalLink, Heart, MessageSquare } from '@lucide/vue'
import { seriesState, type SeriesOption } from './series'
import Pager from './Pager.vue'
import { state, api, articleUrl, dateText, notify, report } from './state'

interface Row {
  id:number; revision:number; title:string; slug:string; category:string; cover:string; pinned:number;
  series_id:number; series_title:string|null
  status:'draft'|'published'; published_at:number|null; deleted_at:number|null; updated_at:number; comments:number; likes:number
}
const ReviewDialog=defineAsyncComponent(()=>import('./ReviewDialog.vue'))
const reviews=ref(false)
const filters = { all:'全部', published:'已发布', draft:'草稿', scheduled:'定时', trash:'回收站' }
const props=defineProps<{initialFilter?:string}>()
const filter = computed<keyof typeof filters>(()=>Object.prototype.hasOwnProperty.call(filters,props.initialFilter || '') ?
  props.initialFilter as keyof typeof filters : 'all')
function chooseFilter(key:keyof typeof filters) {
  location.hash=key==='all'?'posts':'posts/'+key
}
let loading:AbortController|undefined
onBeforeUnmount(()=>loading?.abort())
const query = ref('')
const applied = ref('')
const result = ref<{items:Row[],page:number,total:number,counts:Record<string,number>}>()
const busy = ref(false)
const failed = ref(false)
const selected=ref<number[]>([])
const category=ref('')
const series=ref<SeriesOption[]>([])
const destination=ref<number|''>('')
const actions={'category':'修改分类','series':'调整专栏','comments-on':'开启评论','comments-off':'关闭评论','draft':'撤回到草稿','trash':'移到回收站','restore':'恢复为草稿'}
const action=ref<keyof typeof actions>('category')
watch(action,async(current,_,cleanup)=>{
  destination.value=''
  if (current!=='series') return
  const controller=new AbortController()
  cleanup(()=>controller.abort())
  series.value=[]
  try {
    series.value=await api<SeriesOption[]>('series-options',undefined,controller.signal)
  } catch(e) {if (!controller.signal.aborted) report(e)}
})
const chosen=computed(()=>result.value?.items.filter(row=>selected.value.includes(row.id)) || [])
const full=computed(()=>selected.value.length>0 && chosen.value.length===result.value?.items.length)
function toggleAll() {
  selected.value=full.value ? [] : result.value?.items.map(item=>item.id) || []
}
async function applyBatch() {
  const items=chosen.value.map(({id,revision,series_id})=>({id,revision,series_id}))
  const operation=filter.value==='trash'?'restore':action.value
  const value=category.value.trim()
  if (!items.length || busy.value || (operation==='category'&&!value)) return
  if (operation==='series' && destination.value==='') return
  const target=series.value.find(row=>row.id===destination.value)
  let label=operation==='category'?'将分类改为「'+value+'」':actions[operation]
  if (operation==='series') {
    if (destination.value && !target) return
    label=target?'加入「'+target.title+'」，已有归属的文章会从原专栏移出':'移出原专栏，保留文章'
  }
  if (!confirm('已选择 '+items.length+' 篇文章，确定'+label+'吗？')) return
  busy.value=true
  try {
    const resultBatch=await api<{count:number}>('batch',{action:operation,items,category:value,series_id:destination.value})
    if (operation==='category' && !state.categories.includes(value)) state.categories.push(value)
    notify('已更新 '+resultBatch.count+' 篇文章')
    await load(result.value?.page)
  } catch(e) {report(e)}
  finally {busy.value=false}
}
function status(post: Row) {
  if (post.deleted_at) return 'trash'
  if (post.status==='draft' || !post.published_at) return 'draft'
  return post.published_at > Date.now()/1000 ? 'scheduled' : 'published'
}
async function load(page = 1) {
  loading?.abort()
  const job=new AbortController()
  loading=job
  busy.value = true
  failed.value = false
  selected.value=[]
  action.value='category'
  category.value=''
  try {
    const params = new URLSearchParams({state:filter.value, q:applied.value, page:String(page)})
    const data = await api<NonNullable<typeof result.value>>('posts?' + params,undefined,job.signal)
    if (job.signal.aborted) return
    if (page > 1 && !data.items.length) {
      await load(Math.max(1,Math.ceil(data.total/15)))
      return
    }
    result.value = data
  } catch (e) {
    if (!job.signal.aborted) {report(e);failed.value=true}
  } finally { if (loading===job) busy.value=false }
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
watch(filter,()=>load(),{immediate:true})
</script>

<template>
  <header class="desk-top">
    <h1>文章管理</h1>
    <div class="actions">
      <button class="subtle share-review" aria-label="试读链接" title="试读链接" @click="reviews=true"><BookOpen/><span> 试读链接</span></button>
      <a class="button" href="#new"><Plus/>写文章</a>
    </div>
  </header>
  <ReviewDialog v-if="reviews" @close="reviews=false"/>
  <div class="desk-body">
    <section class="panel">
      <div class="list-tools">
        <div class="filters" aria-label="文章状态" role="group">
          <button v-for="(title, key) in filters" :key="key" :disabled="busy" :aria-pressed="filter===key" @click="chooseFilter(key)">
            {{ title }} <small>{{ result?.counts[key] }}</small>
          </button>
        </div>
        <form class="post-search" @submit.prevent="search">
          <input v-model="query" type="search" maxlength="80" placeholder="搜索标题、分类、标签或专栏" aria-label="搜索标题、地址、分类、标签或专栏" @search="search">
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
        <div class="batch-bar">
          <label><input type="checkbox" :checked="full" :indeterminate="!full&&selected.length>0" :disabled="busy" @change="toggleAll">本页全选</label>
          <span v-if="!selected.length" class="muted">共 {{ result.total }} 篇</span>
          <template v-else>
            <span>已选 {{ selected.length }} 篇</span>
            <template v-if="filter!=='trash'">
              <select v-model="action" aria-label="批量操作" :disabled="busy">
                <template v-for="(label,key) in actions" :key="key">
                  <option v-if="key!=='restore'" :value="key">{{ label }}</option>
                </template>
              </select>
              <template v-if="action==='category'">
                <input class="batch-category" list="batch-categories" v-model.trim="category" maxlength="32" aria-label="新分类" placeholder="选择或输入分类" :disabled="busy">
                <datalist id="batch-categories"><option v-for="name in state.categories" :key="name">{{ name }}</option></datalist>
              </template>
              <select v-if="action==='series'" v-model="destination" class="batch-category" aria-label="目标专栏" :disabled="busy">
                <option value="" disabled>选择专栏</option>
                <option v-for="item in series" :key="item.id" :value="item.id">{{ item.title }} · {{ seriesState[item.status] }}</option>
                <option :value="0">移出原专栏</option>
              </select>
            </template>
            <button class="button ghost" @click="applyBatch" :disabled="busy||(filter!=='trash'&&((action==='category'&&!category.trim())||(action==='series'&&destination==='')))">
              {{ filter==='trash'?'恢复为草稿':'应用' }}
            </button>
            <button class="subtle" :disabled="busy" @click="selected=[]">取消选择</button>
          </template>
        </div>
        <article v-for="post in result.items" :key="post.id" class="post-row" :class="{chosen:selected.includes(post.id)}">
          <input type="checkbox" :value="post.id" v-model="selected" :disabled="busy" :aria-label="'选择《'+post.title+'》'">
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
              <a v-if="post.series_title" :href="'#series/'+post.series_id"><LibraryBig/> {{ post.series_title }}</a>
              <span v-else-if="post.series_id">专栏已移除</span>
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
