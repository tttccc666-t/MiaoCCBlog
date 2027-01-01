<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { X, Check } from '@lucide/vue'
import { api } from './state'
import { errorMessage } from '../http'
import { chapterLimit, chapterStatus, type Chapter } from './series'
import Pager from './Pager.vue'

const props=defineProps<{id:number;items:Chapter[]}>()
const emit=defineEmits<{close:[];add:[items:Chapter[]]}>()
const panel=ref<HTMLDialogElement>()
const search=ref('')
const page=ref(1)
const list=ref<{items:Chapter[];total:number;page:number}>()
const included=computed(()=>new Set(props.items.map(item=>item.id)))
const picked=ref(new Map<number,Chapter>())
const remaining=computed(()=>chapterLimit-props.items.length-picked.value.size)
const loading=ref(false)
const error=ref('')
const retry=ref(0)

function select(item:Chapter) {
  if (picked.value.has(item.id)) picked.value.delete(item.id)
  else if (!included.value.has(item.id) && remaining.value) picked.value.set(item.id,item)
}
watch(search,()=>page.value=1)
watch([search,page,retry],([text,current],_,cleanup)=>{
  loading.value=true
  error.value=''
  const controller=new AbortController()
  const timer=setTimeout(async()=>{
    try {
      const query=new URLSearchParams({q:text.trim(),page:String(current),id:String(props.id)})
      const result=await api<NonNullable<typeof list.value>>('series-posts?'+query,undefined,controller.signal)
      if (!controller.signal.aborted) {
        list.value=result
        panel.value?.querySelector('.chapter-choices')?.scrollTo(0,0)
      }
    } catch(e) {
      if (!controller.signal.aborted) error.value=errorMessage(e)
    } finally {
      if (!controller.signal.aborted) loading.value=false
    }
  },text?180:0)
  cleanup(()=>{clearTimeout(timer);controller.abort()})
},{immediate:true})
onMounted(()=>panel.value?.showModal())
</script>
<template>
  <dialog ref="panel" class="studio-modal chapter-dialog" aria-label="选择文章" @cancel.prevent="emit('close')" @click.self="emit('close')">
    <div>
      <div class="between">
        <h2>选择文章</h2>
        <button type="button" class="icon-btn" aria-label="关闭选择文章" @click="emit('close')"><X/></button>
      </div>
      <input type="search" placeholder="搜索标题、分类、标签或地址" aria-label="搜索可选文章" v-model="search" maxlength="80" autofocus>
      <div class="chapter-choices" :aria-busy="loading">
        <div v-if="error" role="alert" class="error">{{ error }} <button type="button" class="subtle" @click="retry++">重试</button></div>
        <p class="muted" v-else-if="!list?.items.length">{{ loading?'加载中…':search?'没有找到匹配的文章。':'暂无可选文章。已加入其他专栏的文章需先移出。' }}</p>
        <button type="button" v-else v-for="item in list.items" :key="item.id" :aria-pressed="included.has(item.id)||picked.has(item.id)"
          :disabled="loading||included.has(item.id)||(!remaining&&!picked.has(item.id))" @click="select(item)">
          <span class="chapter-tick"><Check v-if="included.has(item.id)||picked.has(item.id)"/></span>
          <span>{{ item.title }}</span>
          <span class="status">{{ included.has(item.id)?'已加入':chapterStatus(item) }}</span>
        </button>
      </div>
      <Pager v-if="list" :page="list.page" :total="list.total" :size="12" :busy="loading" @go="page=$event"/>
      <div class="between">
        <small class="muted" aria-live="polite">{{ remaining?'按勾选顺序加入':'已达 500 篇上限' }}</small>
        <button type="button" class="button" :disabled="!picked.size" @click="emit('add',[...picked.values()])">加入目录 ({{ picked.size }})</button>
      </div>
    </div>
  </dialog>
</template>
