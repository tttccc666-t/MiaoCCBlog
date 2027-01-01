<script setup lang="ts">
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { ArrowDown, ArrowUp, ClipboardCheck, ClipboardList, Columns2, CornerDownLeft, Ellipsis, Eye, FilePenLine, ImagePlus,
  Keyboard, LoaderCircle, Maximize2, Minimize2, Redo2, TextSearch, Undo2, X } from '@lucide/vue'
import { entryLimit, type Entry } from './entries'
import { useEntryBuffer } from './entryBuffer'
import { type Selection, block, continueLine, footnote, inFence, inline, linkLabel, linkUrl, paragraph, replace, selected, toggleTask } from './entryMarkdown'
import { bar, commands, matching, slashKeys, type Command } from './entryCommands'
import { useEntryFiles } from './entryFiles'
import EntryPreview from './EntryPreview.vue'
import TextFinder from './TextFinder.vue'
import GeminiButton from './GeminiButton.vue'

const EntryInsert=defineAsyncComponent(()=>import('./EntryInsert.vue'))
const EntryTools=defineAsyncComponent(()=>import('./EntryTools.vue'))
const InternalLinks=defineAsyncComponent(()=>import('./InternalLinks.vue'))
const FileDialog=defineAsyncComponent(()=>import('./FileDialog.vue'))
const MediaPicker=defineAsyncComponent(()=>import('./MediaPicker.vue'))

const props=defineProps<{entry:Entry;busy:boolean;focused:boolean}>()
const emit=defineEmits<{working:[active:boolean];focusMode:[];check:[]}>()
const body=defineModel<string>({required:true})
const pages=props.entry.kind==='page'
const limit=entryLimit(props.entry.kind)
const container=ref<HTMLElement>()
const text=ref<HTMLTextAreaElement>()
const layer=ref<HTMLDivElement>()
const preview=ref<InstanceType<typeof EntryPreview>>()
const assistant=ref<InstanceType<typeof GeminiButton>>()
const finder=ref<InstanceType<typeof TextFinder>>()
const imageInput=ref<HTMLInputElement>()
const fileInput=ref<HTMLInputElement>()
const {current,apply,travel,draft,beforeInput,readSelection,selection,canUndo,canRedo,setCaret,measureCaret}=useEntryBuffer(body,text,limit)
const {pending,dragging,insertImage,paste,choose,drop,drag,exportFile}=useEntryFiles(()=>props.entry,value=>emit('working',value),current,apply)
const linked=ref(true)
// Use the same measured width for panes and toolbars. A size containment
// boundary around this editor can leave its entire subtree at zero height
// when a modal opens during layout (notably Chromium 158 on draft recovery).
const width=ref(0)
const wide=computed(()=>width.value>=790)
const toolbarSize=computed(()=>[950,825,680,540,365,320].filter(n=>width.value<=n).map(n=>'composer-max-'+n))
type Mode='edit'|'split'|'preview'
const mode=ref<Mode>('edit')
const modes=[{id:'edit',title:'编辑',icon:FilePenLine},{id:'split',title:'分栏',icon:Columns2},{id:'preview',title:'预览',icon:Eye}] as const
const search=ref(false)
const tools=ref(false)
const media=ref(false)
const files=ref(false)
const internal=ref<Selection>()
const insert=ref<{tool:'link'|'table'|'block'|'templates'|'emoji'|'help';range:Selection}>()
const selectedLength=computed(()=>Math.max(0,selection.value.end-selection.value.start))
const stats=computed(()=>{
  const lines=body.value.split('\n')
  const tasks=lines.filter(line=>/^\s*[-+*] +\[[ xX]\] /.test(line))
  const done=tasks.filter(line=>/^\s*[-+*] +\[[xX]\] /.test(line)).length
  return {lines:lines.length,total:tasks.length,done}
})
const pref='miaocc-'+props.entry.kind+'-split'
let splitPref=true
try {splitPref=localStorage.getItem(pref)!=='off'} catch { /* use the default for this window */ }
function changeView(view:Mode) {
  if (view==='split' && !wide.value) return
  if (view==='preview') search.value=false
  else if (wide.value) {
    splitPref=view==='split'
    try {localStorage.setItem(pref,splitPref?'on':'off')} catch { /* optional */ }
  }
  mode.value=view
  hideSlash()
  nextTick(sync)
}
function sync() {
  const el=text.value
  if (slash.value) placeSlash()
  if (mode.value==='split' && el && linked.value) preview.value?.scrollTo(el.scrollTop/Math.max(1,el.scrollHeight-el.clientHeight))
}
watch(linked,sync)
function focus() {
  if (mode.value==='preview') changeView(wide.value && splitPref?'split':'edit')
  nextTick(()=>text.value?.focus({preventScroll:true}))
}
async function locate(line:number) {
  search.value=false
  focus()
  await nextTick()
  const value=body.value
  const lines=value.split('\n')
  const i=Math.max(0,Math.min(lines.length-1,line-1))
  const start=lines.slice(0,i).join('\n').length+(i?1:0)
  setCaret({value,start,end:start+lines[i].length})
  text.value?.scrollIntoView({block:'center'})
}
defineExpose({focus,locate})
function followLink(title:string,url:string) {
  if (internal.value && linkUrl(url)) apply(replace(internal.value,'['+linkLabel(title)+']('+linkUrl(url)+')'))
  internal.value=undefined
}

const slash=ref<{start:number;keys:Command[]}>()
const menuPosition=ref<Record<string,string>>({})
function placeSlash() {
  const el=text.value
  if (!slash.value || !el) return
  const box=measureCaret(current())
  if (!box) return
  const space=el.clientHeight-box.bottom
  const above=box.top>space
  const available=above?box.top:space
  menuPosition.value={
    [above?'bottom':'top']:(above?el.clientHeight-box.top+5:box.bottom+5)+'px',
    '--menu-height':Math.max(42,available-58)+'px'
  }
}
const index=ref(0)
const choices=ref<HTMLDivElement>()
function hideSlash() {slash.value=undefined}
function detectSlash(e:Event) {
  const el=text.value
  if (!el || (e as InputEvent).isComposing || el.selectionStart!==el.selectionEnd) return hideSlash()
  const before=el.value.slice(0,el.selectionStart)
  const match=before.match(/(?:^|\n) {0,3}\/([\p{L}\p{N}_-]{0,20})$/u)
  if (!match || inFence(before)) return hideSlash()
  const keys=matching(slashKeys,match[1])
  if (!keys.length) return hideSlash()
  index.value=0
  slash.value={start:before.length-match[1].length-1,keys}
  nextTick(()=>{placeSlash();if (choices.value) choices.value.scrollTop=0})
}
function selectSlash(key:Command) {
  if (!slash.value) return
  const s=current()
  const range=replace({...s,start:slash.value.start},'')
  hideSlash()
  execute(key,range)
}
function execute(key:Command,s=current()) {
  if (props.busy) return
  tools.value=false
  hideSlash()
  switch(key) {
    case 'bold':case 'italic':case 'strike':case 'code':apply(inline(s,key));break
    case 'h2':case 'h3':case 'quote':case 'task':case 'bullet':case 'number':case 'indent':case 'outdent':apply(block(s,key));break
    case 'newline':apply(replace(s,'  \n'));break
    case 'done':apply(toggleTask(s));break
    case 'divider':apply(paragraph({...s,start:s.end},'---'));break
    case 'footnote':apply(footnote(s));break
    case 'link':case 'table':case 'block':case 'templates':case 'emoji':case 'help':insert.value={tool:key,range:s};break
    case 'internal':internal.value=s;break
    case 'export':exportFile();break
    case 'import':fileInput.value?.click();break
    case 'find':
      if (search.value) finder.value?.focus()
      else search.value=true
      break
    case 'upload':case 'media':case 'files':case 'gemini':
      // These tools consume the live textarea, including its own current selection.
      if (s.value!==body.value) apply(s)
      if (key==='upload') imageInput.value?.click()
      else if (key==='media') media.value=true
      else if (key==='files') files.value=true
      else nextTick(()=>assistant.value?.open())
      break
  }
}
function runShortcut(e:KeyboardEvent) {
  if (e.isComposing || e.defaultPrevented || document.querySelector('dialog[open]') || mode.value==='preview') return
  const key=e.key.toLowerCase()
  const cmd=e.ctrlKey||e.metaKey
  if (cmd && !e.altKey && !e.shiftKey && key==='f') {
    e.preventDefault()
    execute('find')
    return
  }
  if (e.target!==text.value || props.busy) return
  if (slash.value) {
    const keys=slash.value.keys
    if (e.key==='Escape') {e.preventDefault();hideSlash();return}
    if (e.key==='Enter' && !e.shiftKey) {e.preventDefault();selectSlash(keys[index.value]);return}
    if (['ArrowUp','ArrowDown'].includes(e.key)) {
      e.preventDefault()
      index.value=(index.value+(e.key==='ArrowDown'?1:-1)+keys.length)%keys.length
      nextTick(()=>choices.value?.querySelector('[aria-selected=true]')?.scrollIntoView({block:'nearest'}))
      return
    }
    if (e.key==='Tab' || e.key.startsWith('Arrow') || cmd) hideSlash()
  }
  if (cmd && !e.altKey) {
    if (key==='z' || key==='y') {e.preventDefault();travel(key==='y'||e.shiftKey);return}
    const action=({b:'bold',i:'italic',k:'link','[':'outdent',']':'indent'} as Record<string,Command>)[key]
    if (!e.shiftKey && action) {e.preventDefault();e.stopPropagation();execute(action)}
  } else if (e.altKey && !cmd && ['g','l','x'].includes(key)) {
    e.preventDefault()
    execute(key==='g'?'gemini':key==='x'?'done':'internal')
  } else if (!e.altKey && !cmd && e.key==='Enter') {
    const s=current()
    const next=e.shiftKey?replace(s,'  \n'):continueLine(s)
    if (next) {e.preventDefault();apply(next)}
  }
}
let observer:ResizeObserver
let resizeFrame=0
function resize(widthPx:number) {
  const before=wide.value
  width.value=widthPx
  if (wide.value!==before && mode.value!=='preview') mode.value=wide.value && splitPref?'split':'edit'
  nextTick(sync)
}
onMounted(()=>{
  resize(container.value!.getBoundingClientRect().width)
  // Changing tools can change the observed height. Apply their layout in the
  // next frame, outside the observer callback, including after a phone rotation.
  observer=new ResizeObserver(([box])=>{
    cancelAnimationFrame(resizeFrame)
    resizeFrame=requestAnimationFrame(()=>resize(box.contentRect.width))
  })
  observer.observe(container.value!)
})
onBeforeUnmount(()=>{
  observer?.disconnect()
  cancelAnimationFrame(resizeFrame)
})
</script>
<template>
  <div ref="container" class="entry-composer" :class="['mode-'+mode,toolbarSize]" @keydown="runShortcut">
    <div class="composer-nav">
      <div class="segmented" aria-label="编辑视图" role="group">
        <template v-for="view in modes" :key="view.id">
          <button v-if="view.id!=='split'||wide" :aria-pressed="mode===view.id" @click="changeView(view.id)"><component :is="view.icon"/>{{ view.title }}</button>
        </template>
      </div>
      <div class="actions">
        <button v-if="mode!=='preview'" class="subtle template-button" @click="execute('templates')" :disabled="busy"><ClipboardList/> 模板</button>
        <GeminiButton v-show="mode!=='preview'" ref="assistant" :kind="entry.kind" v-model="body" :editor="text" :disabled="busy"/>
        <button class="icon-btn" :aria-label="focused?'退出专注模式':'专注模式'" :title="focused?'退出专注模式 · Esc':'专注模式'" @click="emit('focusMode')"><Minimize2 v-if="focused"/><Maximize2 v-else/></button>
      </div>
    </div>
    <div v-show="mode!=='preview'" class="composer-bar" role="group" aria-label="排版与插入" @mousedown.prevent>
      <div class="command-set undo-set">
        <button class="icon-btn" aria-label="撤销" title="撤销 · Ctrl Z" :disabled="busy||!canUndo" @click="travel()"><Undo2/></button>
        <button class="icon-btn" aria-label="重做" title="重做 · Ctrl Shift Z" :disabled="busy||!canRedo" @click="travel(true)"><Redo2/></button>
      </div>
      <div class="command-set" v-for="(group,i) in bar" :key="i">
        <button v-for="key in group" :key="key" :class="['icon-btn','cmd-'+key]" :aria-label="commands[key].name" :disabled="busy"
          :title="commands[key].name+(commands[key].hint?' · '+commands[key].hint:'')" @click="execute(key)">
          <component :is="commands[key].icon"/>
        </button>
      </div>
      <div class="command-set command-end">
        <button class="icon-btn finder-btn" aria-label="查找与替换" title="查找与替换 · Ctrl F" :disabled="busy" :aria-pressed="search" @click="search?finder?.close():execute('find')"><TextSearch/></button>
        <button class="icon-btn all-tools" aria-label="全部工具" title="全部工具" :disabled="busy" @click="tools=true"><Ellipsis/></button>
      </div>
    </div>
    <TextFinder v-if="search && text && layer" ref="finder" v-model="body" :editor="text" :layer="layer" @close="search=false"/>
    <div class="entry-panes">
      <div class="source-pane" v-show="mode!=='preview'">
        <div class="entry-pane-head">
          <span class="pane-title">Markdown</span>
          <span v-if="pending"><LoaderCircle class="spin"/> {{ pending }}</span>
          <button class="slash-help" v-else @mousedown.prevent @click="tools=true" :disabled="busy"><kbd>/</kbd> 快捷插入</button>
        </div>
        <div class="edit-buffer" :class="{dragging}" @dragover="drag" @dragleave="dragging=false" @drop="drop">
          <div class="match-layer" ref="layer" aria-hidden="true"></div>
          <textarea ref="text" class="draft-body" v-model="draft" aria-label="内容正文" :maxlength="limit" :readonly="!!pending"
            :placeholder="pages?'从这里开始写正文，或选择一个写作模板…':'此刻想分享什么？可以直接粘贴图片…'"
            :aria-controls="slash?'slash-options':undefined" :aria-activedescendant="slash?'slash-'+index:undefined"
            spellcheck="false" @paste="paste" @scroll="sync" @beforeinput="beforeInput" @input="detectSlash" @click="hideSlash();readSelection()"
            @select="readSelection" @keyup="readSelection" @focus="readSelection" @blur="hideSlash"></textarea>
          <div class="drop-cue" v-if="dragging"><ImagePlus/>松开插入图片或导入文档</div>
          <div class="slash-menu" v-if="slash" :style="menuPosition" @mousedown.prevent>
            <div class="between"><span><ArrowUp/><ArrowDown/> 选择 · 回车插入</span><button class="icon-btn" aria-label="关闭快捷插入" @click="hideSlash"><X/></button></div>
            <div id="slash-options" role="listbox" aria-label="快捷插入" ref="choices">
              <button v-for="(key,i) in slash.keys" :key="key" :id="'slash-'+i" role="option" :aria-selected="index===i" tabindex="-1"
                @pointermove="index=i" @click="selectSlash(key)">
                <component :is="commands[key].icon"/>{{ commands[key].name }}<CornerDownLeft v-if="index===i"/>
              </button>
            </div>
          </div>
        </div>
      </div>
      <EntryPreview v-if="mode!=='edit'" ref="preview" :entry="entry" :split="mode==='split'" v-model:linked="linked"/>
    </div>
    <footer class="composer-foot">
      <slot name="save"/>
      <button class="check-entry subtle" :disabled="busy" aria-label="发布前检查" title="发布前检查" @click="emit('check')"><ClipboardCheck/><span>发布前检查</span></button>
      <div class="actions">
        <span class="task-progress" v-if="stats.total">{{ stats.done }}/{{ stats.total }} 项完成</span>
        <span v-if="selectedLength && mode!=='preview'">已选 {{ selectedLength }} 字符</span>
        <span v-else class="line-count">{{ stats.lines }} 行</span>
        <span :class="{error:body.length>=limit*.95}">{{ body.length }} / {{ limit }}</span>
        <button class="icon-btn" aria-label="快捷键" title="快捷键" @click="execute('help')"><Keyboard/></button>
      </div>
    </footer>
    <input ref="imageInput" type="file" hidden aria-label="上传正文图片" multiple accept="image/png,image/jpeg,image/webp" @change="choose($event)">
    <input ref="fileInput" type="file" hidden aria-label="选择正文文件" accept=".md,.markdown,.txt" @change="choose($event,true)">
    <EntryTools v-if="tools" @close="tools=false" @choose="execute"/>
    <EntryInsert v-if="insert" :tool="insert.tool" :kind="entry.kind" :limit="limit" :range="insert.range" @close="insert=undefined" @insert="apply"/>
    <InternalLinks v-if="internal" :selected="selected(internal)" :entry="entry" @select="followLink" @close="internal=undefined"/>
    <FileDialog v-if="files && text" :editor="text" @close="files=false"/>
    <MediaPicker v-if="media" @choose="insertImage" @close="media=false"/>
  </div>
</template>
