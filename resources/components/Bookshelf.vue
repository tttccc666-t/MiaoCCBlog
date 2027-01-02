<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted, onBeforeUnmount, ref } from 'vue'
import ClipList from './ClipList.vue'
import { clips } from '../clips'
import { play } from '../feedback'
import { ArrowLeftRight, Quote, Bookmark, Clock3, Pause, Play, Trash2, Search, ArrowUpRight, BookOpen } from '@lucide/vue'
import { books, writeBooks, removeBook, tracking, setTracking, type Book, type Shelf } from '../shelf'

const ShelfTransfer=defineAsyncComponent(()=>import('./ShelfTransfer.vue'))
const migration=ref(false)
function openTransfer() {
  if (list.value?.dirty) {error.value='请先保存或取消正在编辑的笔记。';return}
  error.value=''
  migration.value=true
}
const tabs = {saved:'收藏', recent:'最近阅读',clips:'摘录'}
const journal=ref(clips())
const list=ref<InstanceType<typeof ClipList>>()
const selected = ref<Shelf|'clips'>(location.hash==='#clips'?'clips':location.hash === '#recent' ? 'recent' : 'saved')
const saved = ref(books('saved'))
const recent = ref(books('recent'))
const recording = ref(tracking())
const term = ref('')
const error = ref('')
const collection = computed(() => selected.value === 'saved' ? saved.value : recent.value)
const filtered = computed(() => collection.value.filter(item => (item.title + ' ' + item.category).toLocaleLowerCase().includes(term.value.trim().toLocaleLowerCase())))
const href = (item: Book) => '/post/' + encodeURIComponent(item.slug)
const date = (item: Book) => new Date(item.time).toLocaleDateString('zh-CN')
const progress = (item: Book) => recent.value.find(row => row.id === item.id)?.progress || 0
function refresh() {
  error.value=''
  journal.value=clips()
  saved.value = books('saved')
  recent.value = books('recent')
  recording.value = tracking()
}
function switchTab(tab: Shelf|'clips') {
  if (selected.value===tab || list.value?.canLeave()===false) return
  void play('tick')
  selected.value = tab
  error.value = ''
  term.value = ''
  history.replaceState(null, '', '#' + tab)
}
function change(edit: () => void) {
  try {
    edit()
    refresh()
    error.value = ''
  } catch { error.value = '浏览器没有允许本地存储，暂时不能修改书架。' }
}
function remove(id:number) {
  const tab=selected.value
  if (tab!=='clips') change(()=>removeBook(tab,id))
}
function clear() {
  const tab=selected.value
  if (tab!=='clips' && confirm('确定要清空此浏览器中的全部' + tabs[selected.value] + '记录吗？')) {
    change(() => writeBooks(tab, []))
  }
}
onMounted(() => {
  window.addEventListener('storage', refresh)
  window.addEventListener('pageshow', refresh)
})
onBeforeUnmount(() => {
  window.removeEventListener('storage', refresh)
  window.removeEventListener('pageshow', refresh)
})
</script>
<template>
  <div class="shelf-intro">
    <p class="guest-lead">收藏、摘录和最近 60 篇文章的阅读进度仅保存在当前浏览器。</p>
    <button class="migrate" type="button" aria-haspopup="dialog" @click="openTransfer"><ArrowLeftRight/>迁移书架</button>
  </div>
  <ShelfTransfer v-if="migration" @updated="refresh" @close="migration=false"/>
  <p v-if="error" role="alert" class="error">{{ error }}</p>
  <div class="shelf-bar">
    <button v-for="(label,key) in tabs" :key="key" :aria-pressed="key===selected" @click="switchTab(key)">
      <Bookmark v-if="key==='saved'"/><Quote v-else-if="key==='clips'"/><Clock3 v-else/>{{ label }} <span>{{ key==='clips'?journal.length:key==='saved'?saved.length:recent.length }}</span>
    </button>
    <button v-if="selected==='recent'" class="recording" @click="change(()=>setTracking(!recording))">
      <Pause v-if="recording"/><Play v-else/>{{ recording ? '暂停记录' : '恢复记录' }}
    </button>
  </div>
  <ClipList v-if="selected==='clips'" ref="list" :rows="journal" @updated="refresh"/>
  <template v-else>
  <div v-if="collection.length" class="shelf-filter">
    <label><Search/><input v-model="term" placeholder="按标题或分类筛选" type="search" aria-label="筛选书架"></label>
    <button @click="clear"><Trash2/>清空{{ tabs[selected] }}</button>
  </div>
  <ul v-if="filtered.length" class="shelf-list">
    <li v-for="item in filtered" :key="item.id">
      <div>
        <a :href="href(item)"><strong>{{ item.title }}</strong><ArrowUpRight/></a>
        <small>{{ item.category }} · {{ date(item) }} <span v-if="progress(item)>=98"> · 已读完</span></small>
      </div>
      <a v-if="progress(item)>=5 && progress(item)<98" class="continue" :href="href(item)+'#resume'">继续 {{ progress(item) }}%</a>
      <button :aria-label="'移除《'+item.title+'》'" title="移除" @click="remove(item.id)"><Trash2/></button>
    </li>
  </ul>
  <div v-else class="shelf-empty">
    <BookOpen/>
    <p>{{ collection.length ? '没有匹配的文章。' : selected==='saved' ? '在文章页点一下收藏，就可以把它放到书架上。' : recording ? '读过的文章会留在这里。' : '已暂停保存阅读记录。' }}</p>
    <a class="button ghost" href="/archives">浏览归档 <ArrowUpRight/></a>
  </div>
  </template>
</template>
