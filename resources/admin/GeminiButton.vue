<script setup lang="ts">
import { computed, defineAsyncComponent, nextTick, ref } from 'vue'
import { Sparkles, Undo2 } from '@lucide/vue'
import { changesMatch, type Target, type Caret, type Edit, type Suggestion, type PublishFields } from './gemini'
import { notify } from './state'

const GeminiDialog=defineAsyncComponent(()=>import('./GeminiDialog.vue'))
const props=defineProps<Target>()
const emit=defineEmits<{'update:modelValue':[value:string];metadata:[value:Partial<PublishFields>]}>()
const selection=ref<Caret>()
const previous=ref<Edit|Suggestion>()
const canUndo=computed(()=>{
  const last=previous.value
  if (!last) return false
  return typeof last.after==='string' ? props.modelValue===last.after : props.post && changesMatch(props.post,last.after)
})

function open() {
  if (props.disabled || selection.value) return
  const start=props.editor?.selectionStart ?? props.modelValue.length
  const end=props.editor?.selectionEnd ?? start
  selection.value={start,end}
}
function close() { selection.value=undefined }

function apply(change:Edit|Suggestion) {
  if (props.disabled) return
  previous.value=change
  close()
  if ('cursor' in change) {
    emit('update:modelValue',change.after)
    const {start,end}=change.cursor
    nextTick(()=>{
      props.editor?.focus({preventScroll:true})
      props.editor?.setSelectionRange(start,end)
    })
  } else emit('metadata',change.after)
  notify('已填入编辑器，尚未手动保存')
}
function undo() {
  const last=previous.value
  if (!last || props.disabled || !canUndo.value) return
  if ('cursor' in last) emit('update:modelValue',last.before)
  else emit('metadata',last.before)
  previous.value=undefined
  notify('已撤销 Gemini 修改')
}
defineExpose({open})
</script>

<template>
  <span class="gemini-tools">
    <button type="button" class="gemini-open" aria-haspopup="dialog" :disabled="disabled"
      :title="['post','page','moment'].includes(kind)?'Gemini 协作 · Alt + G':undefined" @mousedown.prevent @click="open">
      <Sparkles/>{{ label || 'Gemini' }}
    </button>
    <button v-if="canUndo" type="button" class="icon-btn" aria-label="撤销 Gemini 修改" title="撤销 Gemini 修改" :disabled="disabled" @click="undo"><Undo2/></button>
    <Teleport to="body">
      <GeminiDialog v-if="selection" v-bind="props" :selection="selection" @close="close" @apply="apply"/>
    </Teleport>
  </span>
</template>
