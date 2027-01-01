<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { X, History, Cloud, Trash2, Undo2 } from '@lucide/vue'
import { api, dateText, type WorkCopy, type Post, type RestoredCopy } from './state'
import { errorMessage } from '../http'
const props = defineProps<{post:Post;active:string;initial?:string;modified:boolean}>()
const emit = defineEmits<{close:[];restore:[data:Partial<Post>,copy?:RestoredCopy]}>()
type Version = {title:string;revision:number;saved_at:number}
const dialog = ref<HTMLDialogElement>()
const versions = ref<Version[]>([])
const copies = ref<WorkCopy[]>([])
const selection = ref<Partial<Post>>()
const copy = ref<RestoredCopy>()
const source = ref<WorkCopy|Version>()
const error = ref('')
const busy = ref(false)
async function select(item:WorkCopy|Version) {
  busy.value=true
  error.value=''
  selection.value=undefined
  source.value=item
  copy.value=undefined
  try {
    if ('token' in item) {
      const data = await api<{post_id:number|null;snapshot:Partial<Post>;fingerprint:string}>('recover?token='+item.token)
      if ((data.post_id||0)!==(props.post.id||0)) throw new Error('这份暂存属于另一篇文章。')
      selection.value = data.snapshot
      copy.value = {token:item.token,fingerprint:data.fingerprint}
    } else selection.value = await api<Post>('snapshot?id='+props.post.id+'&revision='+item.revision)
  } catch(e) {error.value=errorMessage(e)}
  finally {busy.value=false}
}
async function discard(item:WorkCopy) {
  if (!confirm('要永久删除这份暂存吗？不会改动原文章。')) return
  busy.value=true
  try {
    await api('discard',{token:item.token})
    copies.value = copies.value.filter(row=>row.token!==item.token)
    if (source.value===item) {selection.value=undefined;source.value=undefined}
  }catch(e){error.value=errorMessage(e)}
  finally{busy.value=false}
}
function restore() {
  if (!selection.value || !source.value) return
  if (props.modified && !confirm('载入后会替换当前编辑器中的未保存内容，确定继续吗？')) return
  emit('restore',selection.value,copy.value)
  dialog.value?.close()
}
onMounted(async()=>{
  dialog.value?.showModal()
  busy.value=true
  try {
    const [items,history] = await Promise.all([
      api<WorkCopy[]>('copies?id='+(props.post.id||0)),
      props.post.id?api<Version[]>('versions?id='+props.post.id):Promise.resolve([]),
    ])
    copies.value = items.filter(item=>item.token!==props.active)
    versions.value = history
    const initial = copies.value.find(item=>item.token===props.initial)
    if (initial) await select(initial)
    else if (props.initial) error.value='暂存已被清除，或该文章已另存。'
  } catch(e){error.value=errorMessage(e)}
  finally {busy.value=false}
})
</script>
<template>
  <Teleport to="body">
    <dialog class="studio-modal" aria-label="暂存与历史版本" ref="dialog" @click.self="dialog?.close()" @close="emit('close')">
      <div>
        <div class="between modal-heading"><h2><History/>暂存与历史版本</h2><button type="button" class="icon-btn" aria-label="关闭历史版本" @click="dialog?.close()"><X/></button></div>
        <p class="muted">载入只会替换编辑器中的内容。手动保存后才会更新文章。历史版本最多保留 30 份。</p>
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <div class="history-grid">
          <div class="history-list">
            <h3><Cloud/> 其他窗口的暂存</h3>
            <p v-if="!copies.length&&!busy" class="muted">暂无可恢复的内容</p>
            <div class="revision" v-for="item in copies" :key="item.token" :class="{active:item===source}">
              <button :disabled="busy" @click="select(item)">{{ item.title || '未命名文章' }}<small>{{ dateText(item.saved_at) }}</small></button>
              <button class="icon-btn error" aria-label="删除暂存" :disabled="busy" @click="discard(item)"><Trash2/></button>
            </div>
            <h3 v-if="post.id"><History/> 历史版本</h3>
            <p v-if="post.id&&!versions.length&&!busy" class="muted">编辑并保存后，可在这里恢复之前的版本。</p>
            <div class="revision" v-for="item in versions" :key="item.revision" :class="{active:item===source}">
              <button :disabled="busy" @click="select(item)">{{ item.title }}<small>V{{ item.revision }} · {{ dateText(item.saved_at) }}</small></button>
            </div>
          </div>
          <div v-if="selection" class="history-copy">
            <div class="between">
              <h3>{{ selection.title || '未命名文章' }}</h3>
              <button class="button" @click="restore"><Undo2/>载入编辑器</button>
            </div>
            <p class="muted">{{ selection.category || '未分类' }} · {{ selection.body?.length || 0 }} 字符 · {{ selection.tags?.join(' / ') }}</p>
            <p v-if="selection.revision && selection.revision!==post.revision" class="history-alert">这是较早的版本，请确认差异后再保存。</p>
            <pre>{{ selection.body }}</pre>
            <details v-if="post.body"><summary>对照当前正文</summary><pre>{{ post.body }}</pre></details>
          </div>
          <p class="history-empty muted" v-else>{{ busy?'正在加载…':'选择一份暂存或历史版本预览正文。' }}</p>
        </div>
      </div>
    </dialog>
  </Teleport>
</template>
