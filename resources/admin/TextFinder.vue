<script setup lang="ts">
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { ChevronDown, ChevronUp, X, Undo2, CaseSensitive } from '@lucide/vue'
import { play } from '../feedback'

const props=defineProps<{editor:HTMLTextAreaElement;layer:HTMLDivElement}>()
const body=defineModel<string>({required:true})
const emit=defineEmits<{close:[]}>()
const input=ref<HTMLInputElement>()
const mark=ref<HTMLElement>()
const query=ref('')
const replacement=ref('')
const sensitive=ref(true)
const cursor=ref(0)
const info=ref('')
const undo=ref<{before:string;after:string;index:number}>()
const matches=computed(()=>{
  const result:number[]=[]
  if (!query.value) return result
  // Always literal, including special characters from Markdown and source code.
  const escaped=query.value.replace(/[.*+?^$()|[\]\\]/g,'\\$&')
  const literal=new RegExp(escaped,sensitive.value?'gu':'igu')
  for (const m of body.value.matchAll(literal)) result.push(m.index!)
  return result
})
const count=computed(()=>matches.value.length)
const start=computed(()=>matches.value[cursor.value]??-1)
const end=computed(()=>start.value+query.value.length)
let observer:ResizeObserver|undefined
function syncLayer() {
  props.layer.style.width=props.editor.clientWidth+'px'
  props.layer.scrollTop=props.editor.scrollTop
}
async function reveal() {
  await nextTick()
  if (!mark.value) return
  syncLayer()
  const box=props.editor
  const top=mark.value.offsetTop
  if (top<box.scrollTop || top+mark.value.offsetHeight>box.scrollTop+box.clientHeight) {
    box.scrollTop=Math.max(0,top-box.clientHeight/3)
  }
  syncLayer()
}
function focus() {
  const editor=props.editor
  const selection=editor.value.slice(editor.selectionStart,editor.selectionEnd)
  if (selection && selection.length<=300 && !selection.includes('\n')) query.value=selection
  input.value?.select()
}
function move(by:number) {
  if (!count.value) return
  cursor.value=(cursor.value+count.value+by)%count.value
  void reveal()
}
function apply(all=false) {
  if (start.value<0) return
  const before=body.value, value=replacement.value, n=all?count.value:1
  const limit=props.editor.maxLength>0?props.editor.maxLength:150000
  if (before.length+n*(value.length-query.value.length)>limit) {
    info.value='替换后会超过 '+(limit===150000?'15 万':limit)+' 字符，请缩短替换文字。'
    return
  }
  if (all && n>1 && !confirm('替换正文中的全部 '+n+' 处匹配吗？')) return
  const index=cursor.value
  const from=all?0:start.value+value.length
  let after='', offset=0
  for (const at of all?matches.value:[start.value]) {
    after+=before.slice(offset,at)+value
    offset=at+query.value.length
  }
  after+=before.slice(offset)
  if (before===after) {info.value='正文没有变化';return}
  undo.value={before,after,index}
  body.value=after
  nextTick(()=>{
    cursor.value=Math.max(0,matches.value.findIndex(at=>at>=from))
    info.value='已替换 '+n+' 处'
    void reveal()
  })
  void play('drop')
}
function revert() {
  if (!undo.value || undo.value.after!==body.value) return
  const {before,index}=undo.value
  undo.value=undefined
  body.value=before
  nextTick(()=>{
    cursor.value=Math.min(index,Math.max(0,count.value-1))
    info.value='已撤销替换'
    void reveal()
  })
}
function close() {
  const editor=props.editor
  if (start.value>=0) editor.setSelectionRange(start.value,end.value)
  emit('close')
  editor.focus({preventScroll:true})
}
function keyboard(e:KeyboardEvent) {
  if (e.isComposing || e.key!=='Enter') return
  e.preventDefault()
  if (e.target===input.value) move(e.shiftKey?-1:1)
  else apply()
}
watch([query,sensitive],()=>{
  info.value=''
  const first=matches.value.findIndex(at=>at>=props.editor.selectionStart)
  cursor.value=Math.max(0,first)
  void reveal()
})
watch(body,value=>{
  if (undo.value && undo.value.after!==value) {undo.value=undefined;info.value=''}
  if (cursor.value>=count.value) cursor.value=0
  nextTick(syncLayer)
})
onMounted(()=>{
  observer=new ResizeObserver(()=>{syncLayer();void reveal()})
  observer.observe(props.editor)
  props.editor.addEventListener('scroll',syncLayer)
  focus()
})
onBeforeUnmount(()=>{
  observer?.disconnect()
  props.editor.removeEventListener('scroll',syncLayer)
})
defineExpose({focus,close})
</script>
<template>
  <div class="text-finder" role="search" aria-label="查找与替换" @keydown.esc.stop.prevent="close">
    <div>
      <input ref="input" v-model="query" maxlength="300" aria-label="查找文字" placeholder="查找" @keydown="keyboard">
      <span aria-live="polite">{{ count?cursor+1:0 }} / {{ count }}</span>
      <button class="icon-btn" type="button" aria-label="区分大小写" title="区分大小写" :aria-pressed="sensitive" @click="sensitive=!sensitive"><CaseSensitive/></button>
      <button class="icon-btn" type="button" aria-label="上一个匹配" title="上一个匹配" :disabled="!count" @click="move(-1)"><ChevronUp/></button>
      <button class="icon-btn" type="button" aria-label="下一个匹配" title="下一个匹配" :disabled="!count" @click="move(1)"><ChevronDown/></button>
      <button class="icon-btn" type="button" aria-label="关闭查找" @click="close"><X/></button>
    </div>
    <div>
      <input v-model="replacement" aria-label="替换文字" placeholder="替换为" maxlength="1000" @keydown="keyboard">
      <button type="button" class="subtle" :disabled="!count" @click="apply()">替换</button>
      <button type="button" class="subtle" :disabled="!count" @click="apply(true)">全部替换</button>
      <button type="button" class="icon-btn" :disabled="!undo" aria-label="撤销上次替换" title="撤销上次替换" @click="revert"><Undo2/></button>
    </div>
    <p role="status" v-if="info">{{ info }}</p>
    <Teleport :to="layer"><template v-if="start>=0">{{ body.slice(0,start) }}<mark ref="mark">{{ body.slice(start,end) }}</mark>{{ body.slice(end) }}</template></Teleport>
  </div>
</template>
