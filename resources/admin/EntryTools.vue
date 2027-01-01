<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { Search, X, Wrench } from '@lucide/vue'
import { commands, groups, matching, type Command } from './entryCommands'
const emit=defineEmits<{choose:[key:Command];close:[]}>()
const dialog=ref<HTMLDialogElement>()
const search=ref('')
const sections=computed(()=>groups.map(section=>({...section,keys:matching(section.keys,search.value)})).filter(group=>group.keys.length))
const keys=computed(()=>sections.value.flatMap(group=>group.keys))
const current=ref(0)
watch(search,()=>{current.value=0})
function choose(key:Command) {
  dialog.value?.close()
  emit('choose',key)
}
function keydown(e:KeyboardEvent) {
  if (e.isComposing || !keys.value.length) return
  if (e.key==='Enter') {e.preventDefault();choose(keys.value[current.value]);return}
  if (e.key!=='ArrowDown' && e.key!=='ArrowUp') return
  e.preventDefault()
  current.value=(current.value+(e.key==='ArrowUp'?-1:1)+keys.value.length)%keys.value.length
  dialog.value?.querySelector('#tool-'+keys.value[current.value])?.scrollIntoView({block:'nearest'})
}
onMounted(()=>dialog.value?.showModal())
</script>
<template>
  <Teleport to="body">
    <dialog ref="dialog" class="studio-modal entry-tools" aria-label="全部工具" @close="emit('close')" @click.self="dialog?.close()">
      <div>
        <div class="between modal-heading">
          <h2><Wrench/>全部工具</h2><button class="icon-btn" aria-label="关闭全部工具" @click="dialog?.close()"><X/></button>
        </div>
        <label class="tool-search"><Search/>
          <input type="search" v-model="search" aria-label="查找工具" placeholder="搜索工具，或在正文行首输入 /" autofocus @keydown="keydown">
        </label>
        <p class="muted" v-if="!keys.length">没有匹配的工具。</p>
        <section v-for="group in sections" :key="group.title">
          <h3>{{ group.title }}</h3>
          <div>
            <button v-for="key in group.keys" :key="key" :id="'tool-'+key" :class="{chosen:keys[current]===key && !!search}" @click="choose(key)">
              <component :is="commands[key].icon"/>{{ commands[key].name }}<small v-if="commands[key].hint">{{ commands[key].hint }}</small>
            </button>
          </div>
        </section>
      </div>
    </dialog>
  </Teleport>
</template>
<style scoped>
.entry-tools {width:min(800px,94vw)}
.tool-search {position:relative;display:block}
.tool-search svg {position:absolute;top:12px;left:12px;color:var(--muted)}
.tool-search input {padding-left:40px}
.entry-tools h3 {font-size:14px;color:var(--muted);margin:18px 0 6px}
.entry-tools section>div {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(214px,100%),1fr));gap:5px}
.entry-tools section button {display:flex;align-items:center;gap:9px;padding:10px;border-radius:7px;font-size:15px;scroll-margin-top:74px}
.entry-tools section button:is(:hover,.chosen) {background:var(--wash);color:var(--accent)}
.entry-tools section svg {color:var(--accent)}
.entry-tools small {margin-left:auto;color:var(--muted);font-size:12px}
@media(max-width:550px) {
  .entry-tools section>div {grid-template-columns:repeat(2,minmax(0,1fr))}
  .entry-tools section button {font-size:14px;padding:10px 5px;gap:6px;text-align:left}
  .entry-tools small {display:none}
}
</style>
