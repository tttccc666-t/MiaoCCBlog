<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, nextTick } from 'vue'
import { Plus, X } from '@lucide/vue'
import { api, notify, report, useChanges } from './state'
import { seriesState, type SeriesOption } from './series'

const model=defineModel<number>({required:true})
defineProps<{disabled:boolean}>()
const emit=defineEmits<{working:[value:boolean]}>()
const options=ref<SeriesOption[]>([])
const loadState=ref<'loading'|'failed'|'ready'>('loading')
const show=ref(false)
const title=ref('')
const input=ref<HTMLInputElement>()
const selection=computed(()=>options.value.find(row=>row.id===model.value))
const controller=new AbortController()
useChanges(()=>show.value && !!title.value.trim())

async function load() {
  loadState.value='loading'
  try {
    options.value=await api<SeriesOption[]>('series-options',undefined,controller.signal)
    loadState.value='ready'
  } catch {loadState.value='failed'}
}
async function create() {
  if (!title.value.trim()) return
  emit('working',true)
  try {
    const item=await api<SeriesOption>('series-save',{title:title.value.trim(),status:'draft',posts:[]})
    options.value.push(item)
    model.value=item.id
    title.value=''
    show.value=false
    notify('专栏草稿已创建，保存文章后加入目录')
  } catch(e) {report(e)}
  finally { emit('working',false) }
}
function toggle() {
  show.value=!show.value
  if (show.value) nextTick(()=>input.value?.focus())
  else title.value=''
}
onMounted(load)
onUnmounted(()=>controller.abort())
</script>
<template>
  <div class="field post-series">
    <div class="between">
      <label for="post-series">所属专栏</label>
      <button v-if="loadState==='ready'" type="button" class="subtle" :disabled="disabled" @click="toggle">
        <template v-if="show"><X/>取消</template><template v-else><Plus/>新建专栏</template>
      </button>
    </div>
    <div class="series-create" v-if="show">
      <input v-model="title" ref="input" aria-label="新专栏名称" placeholder="专栏名称" maxlength="80" :disabled="disabled"
        @keydown.enter.prevent="!$event.isComposing && !disabled && create()">
      <button type="button" class="subtle" :disabled="disabled||!title.trim()" @click="create">创建草稿</button>
    </div>
    <select id="post-series" v-model="model" :disabled="loadState!=='ready'||disabled">
      <option :value="0">不加入专栏</option>
      <option v-if="model&&!selection" :value="model" disabled>{{ loadState==='ready'?'原专栏已移除':'保留所属专栏' }}</option>
      <option v-for="item in options" :key="item.id" :value="item.id">{{ item.title }} · {{ seriesState[item.status] }}</option>
    </select>
    <small v-if="loadState==='failed'">专栏列表加载失败。<button type="button" class="subtle" @click="load">重试</button></small>
    <small v-else-if="selection?.status==='draft'">专栏目录暂未公开，文章可单独发布。</small>
  </div>
</template>
