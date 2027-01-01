<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { X } from '@lucide/vue'
import { codeBlock, linkLabel, linkUrl, paragraph, replace, selected, table, type Selection } from './entryMarkdown'
import { commands, starter } from './entryCommands'
import type { EntryKind } from './entries'
import { sharedText } from './filePicker'

const props=defineProps<{tool:'link'|'table'|'block'|'templates'|'emoji'|'help';kind:EntryKind;range:Selection;limit:number}>()
const emit=defineEmits<{close:[];insert:[data:Selection]}>()
const dialog=ref<HTMLDialogElement>()
const error=ref('')
const visible=selected(props.range)
const link=ref(linkUrl(visible))
const text=ref(link.value?'':visible.replace(/\s+/g,' '))
const language=ref('')
const template=ref(0)
const samples=starter[props.kind]
const faces=[
  ['✨','💫','⭐','🌙','☀️','🌧️','❄️','🌈','🌸','🌱','🍀','🌊','🐱','🐾','🐟','🦊','🥬','🍓','🍰','☕','🎵','🎧','🎹','🎤'],
  ['🥰','😎','😂','🙏','🥹','😺','😻','😿','🤔','🤯','🫠','🤍','💚','🩵','🩷','💜','🎉','👍','👏','🔥','📸','💻','🛠️','🚀'],
  ['✅','❌','⚠️','💡','📌','📎','📁','🔗','🔔','💬','🔍','🎯','→','↑','↓','↗','☆','♡','♪','✦','❀','✧','✿','∞'],
]
const kaomoji=['(=^･ω･^=)','(｡•̀ᴗ-)✧','ฅ^•ﻌ•^ฅ','(๑•̀ㅂ•́)و✧','(≧▽≦)','(╥﹏╥)']
const keys=[['Ctrl / ⌘ + S','保存草稿，已发布或排期中的内容只暂存'],['Ctrl / ⌘ + B、I','粗体、斜体'],['Ctrl / ⌘ + K','插入链接'],['Alt + L、G','站内链接、Gemini 协作'],['Ctrl / ⌘ + F','查找与替换'],['Ctrl / ⌘ + Z、Shift + Z','撤销、重做'],['Ctrl / ⌘ + [、]','减少、增加缩进'],['Alt + X','勾选或取消任务'],['Shift + Enter','强制换行'],['/','在行首输入斜杠搜索插入命令'],['Esc','关闭工具或退出专注模式']]
const rows=ref(3)
const cols=ref(3)
const grid=ref(Array.from({length:16},()=>Array<string>(8).fill('')))
const heading=computed(()=>commands[props.tool])
function apply(data:Selection) {
  if (data.value.length>props.limit) {error.value='插入后会超过正文的 '+props.limit+' 字符限制。';return}
  emit('insert',data)
  dialog.value?.close()
}
function submit() {
  const s=props.range
  if (props.tool==='link') {
    const url=linkUrl(link.value)
    if (!url) {error.value='请填写完整的 HTTP(S) 网址、站内路径或锚点。';return}
    apply(replace(s,'['+linkLabel(text.value||url)+']('+url+')'))
  } else if (props.tool==='block') {
    if (!/^[\w.+#-]{0,40}$/.test(language.value)) {error.value='请填写语言名称，例如 php 或 typescript。';return}
    apply(codeBlock(s,language.value))
  } else if (props.tool==='table') {
    const fields=grid.value.slice(0,rows.value).map((row,r)=>row.slice(0,cols.value).map((v,c)=>v.trim()||(!r?'标题 '+(c+1):'')))
    apply(paragraph(s,table(fields)))
  } else if (props.tool==='templates') {
    const body=samples[template.value].body
    // Templates insert after a selection instead of erasing the author's text.
    apply(paragraph({...s,start:s.end},body))
  }
}
function pasteLink(e:ClipboardEvent) {
  const value=e.clipboardData?.getData('text/plain')||''
  const imported=sharedText(value)
  if (!imported) return
  e.preventDefault()
  link.value=imported
  error.value=value.includes('访问码')?'已忽略访问码。':''
}
function pasteGrid(value:string,row:number,col:number) {
  const entries=value.replace(/\r\n?/g,'\n').replace(/\n+$/,'').split('\n').map(line=>line.split('\t'))
  const width=entries.reduce((n,line)=>Math.max(n,line.length),0)
  if (entries.length+row>16 || width+col>8 || entries.some(line=>line.some(cell=>cell.length>1000))) {
    error.value='最多 16 行、8 列，每格最多 1000 字符。请缩小选区再粘贴。'
    return
  }
  error.value=''
  const fit=!row && !col && grid.value.every(line=>line.every(cell=>!cell))
  cols.value=Math.max(col+width,fit?1:cols.value)
  rows.value=Math.max(row+entries.length,fit?2:rows.value)
  entries.forEach((line,i)=>line.forEach((cell,j)=>{grid.value[row+i][col+j]=cell}))
}
function paste(e:ClipboardEvent,row:number,col:number) {
  const value=e.clipboardData?.getData('text/plain')||''
  if (!/[\t\n]/.test(value)) return
  e.preventDefault()
  pasteGrid(value,row,col)
}
onMounted(()=>{
  if (props.tool==='table' && visible) pasteGrid(visible,0,0)
  dialog.value?.showModal()
})
</script>
<template>
  <Teleport to="body">
    <dialog ref="dialog" class="studio-modal entry-insert" :class="'insert-'+tool" @close="emit('close')" @click.self="dialog?.close()" :aria-label="heading.name">
      <div>
        <div class="between modal-heading">
          <h2><component :is="heading.icon"/>{{ heading.name }}</h2>
          <button class="icon-btn" aria-label="关闭工具" @click="dialog?.close()"><X/></button>
        </div>
        <form class="stack" @submit.prevent="submit">
          <template v-if="tool==='link'">
            <label class="field">链接文字<input v-model="text" placeholder="留空则显示网址" maxlength="2000" :autofocus="!!link"></label>
            <label class="field">链接地址<input v-model.trim="link" @paste="pasteLink" placeholder="https:// 或 /page/projects" required maxlength="2048" :autofocus="!link"></label>
          </template>
          <template v-else-if="tool==='block'">
            <label class="field">代码语言<input v-model.trim="language" autofocus list="entry-languages" maxlength="40" placeholder="可选，如 php"><small>填写语言名可在预览时查看语法高亮。</small></label>
            <datalist id="entry-languages"><option v-for="lang in ['php','javascript','typescript','css','html','python','bash','json','sql','yaml','markdown']" :key="lang" :value="lang"/></datalist>
          </template>
          <template v-else-if="tool==='emoji'">
            <div v-for="(group,i) in faces" :key="i" class="faces">
              <button type="button" v-for="face in group" :key="face" @click="apply(replace(range,face))">{{ face }}</button>
            </div>
            <div class="kaomoji">
              <button type="button" v-for="face in kaomoji" :key="face" @click="apply(replace(range,face))">{{ face }}</button>
            </div>
          </template>
          <template v-else-if="tool==='table'">
            <div class="dimensions">
              <label>行数<select v-model="rows"><option v-for="n in 15" :key="n" :value="n+1">{{ n+1 }}</option></select></label>
              <label>列数<select v-model="cols"><option v-for="n in 8" :key="n" :value="n">{{ n }}</option></select></label>
            </div>
            <p class="muted">首行为表头。可从电子表格复制单元格，粘贴到任意起点，最多 16 行、8 列。</p>
            <div class="entry-cells" :style="{'--cols':cols}">
              <template v-for="r in rows" :key="r">
                <input v-for="c in cols" :key="c" :aria-label="'第'+r+'行第'+c+'列'" :autofocus="r===1 && c===1"
                  :class="{'cell-heading':r===1}" maxlength="1000" v-model="grid[r-1][c-1]" :placeholder="r===1?'标题 '+c:''" @paste="paste($event,r-1,c-1)">
              </template>
            </div>
          </template>
          <template v-else-if="tool==='templates'">
            <div class="samples">
              <button v-for="(sample,i) in samples" :key="sample.name" type="button" :aria-pressed="template===i" @click="template=i">
                <component :is="sample.icon"/>{{ sample.name }}
              </button>
            </div>
            <pre>{{ samples[template].body }}</pre>
            <p class="muted">插入到光标处，保留已有正文。</p>
          </template>
          <template v-else-if="tool==='help'">
            <dl><template v-for="[key,meaning] in keys" :key="key"><dt><kbd>{{ key }}</kbd></dt><dd>{{ meaning }}</dd></template></dl>
          </template>
          <p v-if="error" class="error" role="alert">{{ error }}</p>
          <button v-if="tool!=='help' && tool!=='emoji'" class="button insert-confirm">插入{{ tool==='templates'?'模板':tool==='block'?'代码块':tool==='table'?'表格':'链接' }}</button>
        </form>
      </div>
    </dialog>
  </Teleport>
</template>
<style scoped>
.entry-insert {width:min(530px,94vw)}
.insert-table {width:min(820px,94vw)}
.insert-help {width:min(620px,94vw)}
.insert-confirm {align-self:end}
.faces {display:grid;grid-template-columns:repeat(8,minmax(0,1fr));gap:3px}
.faces button {font-size:23px;padding-block:2px}
.faces button,.kaomoji button,.samples button {border-radius:8px}
.faces button:hover,.kaomoji button:hover,.samples button:is(:hover,[aria-pressed=true]) {background:var(--wash);color:var(--accent)}
.kaomoji,.samples {display:flex;flex-wrap:wrap;gap:6px}
.kaomoji button,.samples button {font-size:14px;padding:6px 10px;background:var(--soft)}
.samples button {flex:1 1 40%;display:flex;align-items:center;justify-content:center;gap:8px;min-height:42px;font-weight:600;white-space:nowrap}
.samples button[aria-pressed=true] {box-shadow:inset 0 0 0 1px var(--aqua)}
.entry-insert pre {margin:0;white-space:pre-wrap;background:var(--soft);font:14px/1.75 var(--mono);padding:16px;border-radius:10px;overflow:auto;max-height:36dvh}
.entry-insert dl {display:grid;grid-template-columns:auto 1fr;gap:12px;font-size:14px}
.dimensions,.dimensions label {display:flex;align-items:center;gap:12px;white-space:nowrap}
.dimensions select {min-width:75px}
.entry-cells {display:grid;overflow:auto;grid-template-columns:repeat(var(--cols),minmax(105px,1fr));gap:4px;padding:3px;max-height:42dvh}
.entry-cells input {padding:7px 9px}
.entry-cells .cell-heading {background:var(--soft);font-weight:600}
@media(max-width:470px) {
  .faces {grid-template-columns:repeat(6,minmax(0,1fr))}
  .faces button {font-size:21px}
  .entry-insert dl {grid-template-columns:minmax(0,1fr);gap:8px}
  .samples button {font-size:13px}
}
</style>
