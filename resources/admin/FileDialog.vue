<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { ArrowUpFromLine, ArrowDownToLine, FolderOpen, X, ExternalLink } from '@lucide/vue'
import { api, notify, useChanges } from './state'
import { errorMessage } from '../http'
import { hosts, shareUrl, type FileLink } from '../filetrans'
import { markdown, sharedText, useFilePicker } from './filePicker'
import FileCard from '../components/FileCard.vue'
import FileList from './FileList.vue'

const props=defineProps<{item?:FileLink; editor?:HTMLTextAreaElement}>()
const emit=defineEmits<{close:[];saved:[]}>()
const dialog=ref<HTMLDialogElement>()
const saved=ref(false)
const address=ref(props.item?.url || '')
const url=computed(()=>shareUrl(address.value.trim()))
const title=ref(props.item?.title||'')
const note=ref(props.item?.note||'')
const listed=ref(!!props.item?.listed)
const pinned=ref(!!props.item?.pinned)
const error=ref('')
const warning=ref('')
const busy=ref(false)
const heading=props.editor?'插入文件分享':props.item?'编辑文件分享':'添加文件分享'
const {open,host,hint,waiting,cancel}=useFilePicker(value=>select(value))
const preview=ref<HTMLElement>()
let start=0, end=0
onMounted(()=>{
  if (props.editor) {
    start=props.editor.selectionStart
    end=props.editor.selectionEnd
    const selected=props.editor.value.slice(start,end).trim()
    if (sharedText(selected)) address.value=sharedText(selected)
  }
  if (props.item) host.value=new URL(props.item.url).origin
  dialog.value?.showModal()
})
useChanges(()=>!busy.value && (address.value!==(props.item?.url||'') || title.value!==(props.item?.title||'') ||
  listed.value!==!!props.item?.listed || note.value!==(props.item?.note||'') || pinned.value!==!!props.item?.pinned))
watch(address,()=>{
  error.value=''
  if (props.item && url.value!==props.item.url) listed.value=false
})
function select(value:string,label='') {
  saved.value=false
  cancel()
  address.value=value
  if (props.editor) title.value=label
  warning.value=''
  nextTick(()=>preview.value?.scrollIntoView({block:'nearest'}))
}
function paste(event:ClipboardEvent) {
  const text=event.clipboardData?.getData('text/plain')||''
  const found=sharedText(text)
  if (!found) return
  event.preventDefault()
  select(found)
  if (text.includes('访问码')) warning.value='已忽略访问码。请通过其他渠道单独告知收件人。'
}
function insert(el:HTMLTextAreaElement) {
  const before=el.value.slice(0,start), after=el.value.slice(end)
  const leading=before && !before.endsWith('\n\n') ? before.endsWith('\n')?'\n':'\n\n' : ''
  const trailing=after.startsWith('\n\n')?'':after.startsWith('\n')?'\n':'\n\n'
  const snippet=leading+markdown(url.value,title.value)+trailing
  if (el.maxLength>0 && before.length+snippet.length+after.length>el.maxLength) {
    error.value='插入后会超过正文长度限制，请先缩短内容。'
    return
  }
  el.setRangeText(snippet,start,end,'end')
  el.dispatchEvent(new Event('input',{bubbles:true}))
  dialog.value?.close()
  nextTick(()=>el.focus())
}
async function confirmLink() {
  if (!url.value || busy.value || waiting.value) return
  if (props.editor) return insert(props.editor)
  busy.value=true
  try {
    await api('file-save',{id:props.item?.id,revision:props.item?.revision,url:url.value,
      title:title.value,note:note.value,listed:listed.value,pinned:pinned.value})
    emit('saved')
    dialog.value?.close()
    notify(listed.value?'已在文件页公开':'已保存到后台列表')
  } catch(e) {error.value=errorMessage(e)}
  finally {busy.value=false}
}
function close() {if (!busy.value) dialog.value?.close()}
</script>
<template>
  <Teleport to="body">
    <dialog ref="dialog" class="studio-modal ft-dialog" :aria-label="heading"
      @close="emit('close')" @cancel.prevent="close" @click.self="close">
      <div>
        <div class="between modal-heading">
          <h2>{{ heading }}</h2>
          <button class="icon-btn" aria-label="关闭文件分享" @click="close"><X/></button>
        </div>
        <div v-if="editor" class="segmented">
          <button :aria-pressed="!saved" @click="saved=false">分享链接</button>
          <button :aria-pressed="saved" @click="saved=true;cancel()">从已保存选择</button>
        </div>
        <FileList v-if="saved" picker @choose="select($event.url,$event.title)" @add="saved=false"/>
        <div v-else class="ft-form">
          <div class="ft-source">
            <div class="ft-origin">
              <strong>FileTrans</strong>
              <select v-model="host" aria-label="FileTrans 域名" :disabled="waiting||busy">
                <option v-for="domain in hosts" :key="domain" :value="domain">{{ domain.slice(8) }}</option>
              </select>
            </div>
            <div class="ft-methods">
              <button @click="open('pick')" :disabled="waiting||busy"><FolderOpen/>已有链接</button>
              <button @click="open('publish')" :disabled="waiting||busy"><ArrowUpFromLine/>新建发布</button>
              <button @click="open('collect')" :disabled="waiting||busy"><ArrowDownToLine/>新建收集</button>
            </div>
            <p class="muted" role="status">{{ hint || '选择链接或创建新任务。上传和访问码设置在 FileTrans 窗口中完成。' }}
              <button v-if="waiting" class="subtle" @click="cancel">停止等待</button>
              <a v-if="hint && !waiting" class="subtle" :href="host" target="_blank" rel="noreferrer">手动打开 <ExternalLink/></a>
            </p>
          </div>
          <label class="field">分享链接
            <input v-model="address" type="url" placeholder="https://filetrans.dev/s/…" maxlength="128" autocomplete="off"
              spellcheck="false" :disabled="waiting||busy" @paste="paste" @keydown.enter.prevent="confirmLink">
            <small v-if="address && !url" role="alert">请使用这两个域名下的 /s/ 分享地址，不要附带参数或访问码。</small>
            <small v-if="warning" role="status">{{ warning }}</small>
          </label>
          <div ref="preview" v-if="url"><FileCard :url="url" :label="title" :note="note" :pinned="!editor&&pinned"/></div>
          <label class="field">显示标题（可选）
            <input v-model="title" placeholder="留空时自动读取公开标题" maxlength="80" :disabled="busy">
          </label>
          <template v-if="!editor">
            <label class="field">说明（可选）
              <textarea v-model="note" placeholder="补充下载或提交说明，请勿填写访问码" maxlength="240" rows="2" :disabled="busy"/>
            </label>
            <div class="ft-flags">
              <label><input type="checkbox" v-model="listed" :disabled="busy">在文件页公开</label>
              <label><input type="checkbox" v-model="pinned" :disabled="busy">置顶</label>
            </div>
          </template>
          <p class="muted">{{ editor?'插入后会成为正文的一部分，随正文一起发布。':'关闭公开只会从文件页隐藏链接，已插入正文的链接仍可使用。' }}</p>
          <p v-if="error" class="ft-error" role="alert">{{ error }}</p>
          <div class="ft-submit">
            <button class="button ghost" @click="close" :disabled="busy">取消</button>
            <button class="button" :disabled="!url||busy||waiting" @click="confirmLink">{{ editor?'插入正文':busy?'保存中…':listed?'保存并公开':'保存到列表' }}</button>
          </div>
        </div>
      </div>
    </dialog>
  </Teleport>
</template>
<style>
.ft-dialog.studio-modal {width:min(620px,94vw);border-top:0;overscroll-behavior:contain;scroll-padding-block:80px}
.ft-dialog .segmented {margin-bottom:18px}
.ft-form {display:grid;gap:17px}
.ft-form>* {min-width:0}
.ft-source {display:grid;gap:14px;background:var(--soft);padding:16px;border-radius:14px}
.ft-origin,.ft-flags,.ft-flags label,.ft-submit {display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.ft-origin {justify-content:space-between}
.ft-origin select {width:auto;padding:6px 10px;font-size:13px}
.ft-methods {display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
.ft-methods button {display:flex;align-items:center;justify-content:center;gap:7px;padding:13px 3px;font-weight:600;
  font-size:14px;background:var(--paper);color:var(--ink);border:1px solid var(--line);border-radius:9px}
.ft-methods button:hover {border-color:var(--accent);color:var(--accent)}
.ft-methods button svg {color:var(--accent)}
.ft-methods button:last-child svg {color:#8665d0}
.ft-flags {gap:22px}
.ft-flags label {cursor:pointer}
.ft-flags input {width:17px;height:17px;accent-color:var(--accent)}
.ft-submit {position:sticky;bottom:0;justify-content:flex-end;background:var(--paper);padding:14px 0 8px;border-top:1px solid var(--line);
  box-shadow:0 -10px 9px -4px var(--paper)}
.ft-form .ft-error,.ft-form [role=alert] {color:var(--error)}
@media(max-width:520px){
  .ft-dialog.studio-modal>div {padding-bottom:5px}
  .ft-dialog .modal-heading {padding:9px 0}
  .ft-dialog .ft-form {gap:12px}
  .ft-dialog .field {gap:4px}
  .ft-dialog .ft-form .muted {font-size:13px}
  .ft-dialog .ft-source {gap:10px}
  .ft-methods button {flex-direction:column;gap:5px;font-size:13px}
  .ft-source {padding:12px}
  .ft-flags {gap:12px;font-size:14px}
}
</style>
