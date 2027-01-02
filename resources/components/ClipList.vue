<script setup lang="ts">
import { computed, defineAsyncComponent, ref } from 'vue'
import { Quote, ArrowUpRight, Pencil, Trash2, Download, Search, Image } from '@lucide/vue'
import { clips, exportClips, hrefForClip, writeClip, type Clip } from '../clips'
import { play } from '../feedback'

const props=defineProps<{rows:Clip[];local?:boolean}>()
const emit=defineEmits<{updated:[]; jump:[item:Clip]}>()
const term=ref('')
const QuoteCard=defineAsyncComponent(()=>import('./QuoteCard.vue'))
const poster=ref<Pick<Clip,'quote'|'title'|'slug'>>()
const editing=ref<Clip>()
const memo=ref('')
const error=ref('')
const filtered=computed(()=>props.rows.filter(item=>{
  const q=term.value.trim().toLocaleLowerCase()
  return [item.quote,item.title,item.memo].some(s=>s.toLocaleLowerCase().includes(q))
}))
function start(item:Clip) {
  if (editing.value && memo.value!==editing.value.memo && !confirm('要放弃正在编辑的笔记吗？')) return
  editing.value=item
  memo.value=item.memo
  error.value=''
}
function modify(item:Clip,remove=false) {
  if (remove && !confirm('删除这条摘录和笔记吗？')) return
  const current=clips().find(other=>other.key===item.key)
  if (!current || current.memo!==item.memo) {
    error.value='摘录已在另一个窗口更改，请核对后再试。'
    emit('updated')
    return
  }
  try {
    writeClip({...item,memo:remove?item.memo:memo.value.trim()},remove)
    if (editing.value?.key===item.key) editing.value=undefined
    error.value=''
    emit('updated')
    void play(remove?'snap':'confirm')
  } catch {error.value='无法修改摘录，请检查浏览器的本地存储权限和空间。'}
}
function canLeave() {
  return !editing.value || memo.value===editing.value.memo || confirm('要放弃正在编辑的笔记吗？')
}
const dirty=computed(()=>!!editing.value && memo.value!==editing.value.memo)
defineExpose({canLeave,dirty})
</script>
<template>
  <div class="journal">
    <div v-if="rows.length && !local" class="shelf-filter">
      <label><Search/><input v-model="term" type="search" placeholder="搜索原文、标题或笔记" aria-label="搜索摘录"></label>
      <button :disabled="!filtered.length" title="将筛选结果导出为 Markdown" @click="exportClips(filtered)"><Download/>导出摘录</button>
    </div>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <ul v-if="filtered.length">
      <li v-for="item in filtered" :key="item.key">
        <blockquote>{{ item.quote }}</blockquote>
        <template v-if="editing?.key===item.key">
          <textarea aria-label="编辑笔记" v-model="memo" rows="3" maxlength="1000" placeholder="添加笔记"></textarea>
          <div class="journal-actions">
            <button class="subtle" @click="editing=undefined">取消</button>
            <button class="button" @click="modify(editing)">保存笔记</button>
          </div>
        </template>
        <template v-else>
          <p v-if="item.memo" class="clip-memo">{{ item.memo }}</p>
          <div class="journal-actions">
            <button v-if="local" class="clip-source" @click="canLeave()&&emit('jump',item)">回到原文<ArrowUpRight/></button>
            <a v-else class="clip-source" :href="hrefForClip(item)" :title="item.title"><span>{{ item.title }}</span><ArrowUpRight/></a>
            <small>{{ new Date(item.time).toLocaleDateString('zh-CN') }}</small>
            <button aria-label="生成摘录图片" aria-haspopup="dialog" title="生成摘录图片" @click="poster={quote:item.quote,title:item.title,slug:item.slug}"><Image/></button>
            <button aria-label="编辑笔记" title="编辑笔记" @click="start(item)"><Pencil/></button>
            <button aria-label="删除摘录" title="删除摘录" @click="modify(item,true)"><Trash2/></button>
          </div>
        </template>
      </li>
    </ul>
    <div v-else class="shelf-empty">
      <Quote/>
      <p>{{ rows.length?'没有匹配的摘录。':'在文章正文中选中一段文字，点「摘录」就可以在这里重读。' }}</p>
      <a v-if="!local&&!rows.length" href="/archives" class="button ghost">浏览归档 <ArrowUpRight/></a>
    </div>
    <QuoteCard v-if="poster" v-bind="poster" @close="poster=undefined"/>
  </div>
</template>
