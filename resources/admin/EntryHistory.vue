<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { Cloud, History, Trash2, Undo2, X } from '@lucide/vue'
import { api, dateText, type RestoredCopy } from './state'
import { entryLabel, type Entry, type EntryCopy, type EntryVersion } from './entries'
import { errorMessage } from '../http'
import { compare } from './geminiDiff'
const props=defineProps<{entry:Entry;active:string;initial?:string;modified:boolean}>()
const emit=defineEmits<{close:[];restore:[data:Entry,copy?:RestoredCopy,bodyOnly?:boolean]}>()
const dialog=ref<HTMLDialogElement>()
const panel=ref<HTMLElement>()
const copies=ref<EntryCopy[]>([])
const versions=ref<EntryVersion[]>([])
const source=ref<EntryCopy|EntryVersion>()
const selected=ref<Entry>()
const copy=ref<RestoredCopy>()
const busy=ref(false)
const error=ref('')
const changes=ref(false)
const diff=computed(()=>compare(props.entry.body,selected.value?.body??''))
const label=entryLabel(props.entry.kind)
async function select(item:EntryCopy|EntryVersion) {
  busy.value=true
  error.value=''
  source.value=item
  selected.value=undefined
  copy.value=undefined
  changes.value=false
  try {
    if ('token' in item) {
      const data=await api<{entry_id:number|null;snapshot:Entry;fingerprint:string}>('entry-recover',{token:item.token})
      if (data.entry_id!==(props.entry.id??null) || data.snapshot.kind!==props.entry.kind) throw new Error('这份暂存不属于当前内容。')
      selected.value=data.snapshot
      copy.value={token:item.token,fingerprint:data.fingerprint}
    } else {
      selected.value=await api<Entry>('entry-snapshot?id='+props.entry.id+'&revision='+item.revision)
    }
    await nextTick()
    if (panel.value) panel.value.scrollTop=0
  } catch(e){error.value=errorMessage(e)}
  finally{busy.value=false}
}
async function discard() {
  if (!copy.value || !confirm('永久删除这份暂存吗？已保存的内容不受影响。')) return
  busy.value=true
  try {
    await api('entry-discard',copy.value)
    copies.value=copies.value.filter(row=>row.token!==copy.value!.token)
    selected.value=source.value=copy.value=undefined
    error.value=''
  }catch(e){error.value=errorMessage(e)}
  finally{busy.value=false}
}
function restore(bodyOnly=false) {
  if (!selected.value || busy.value) return
  if (props.modified && !confirm('当前编辑器中有未保存的修改，确定替换'+(bodyOnly?'正文':'内容')+'吗？')) return
  emit('restore',selected.value,copy.value,bodyOnly)
  dialog.value?.close()
}
onMounted(async()=>{
  dialog.value?.showModal()
  busy.value=true
  try {
    const [pending,saved]=await Promise.all([
      api<EntryCopy[]>('entry-copies?kind='+props.entry.kind+'&id='+(props.entry.id||0)),
      props.entry.id?api<EntryVersion[]>('entry-versions?id='+props.entry.id):[],
    ])
    copies.value=pending.filter(row=>row.token!==props.active)
    versions.value=saved
    const initial=copies.value.find(row=>row.token===props.initial)
    if (initial) await select(initial)
    else if (props.initial) error.value='暂存已移除或在其他窗口保存。'
  }catch(e){error.value=errorMessage(e)}
  finally {busy.value=false}
})
</script>
<template>
  <Teleport to="body">
    <dialog class="studio-modal entry-history" aria-label="暂存与历史版本" ref="dialog" @close="emit('close')" @click.self="dialog?.close()">
      <div>
        <div class="between modal-heading">
          <h2><History/>暂存与历史版本</h2>
          <button class="icon-btn" aria-label="关闭历史版本" @click="dialog?.close()"><X/></button>
        </div>
        <p class="muted">仅载入编辑器，手动保存后才会更新{{ label }}。最多保留 30 个历史版本。</p>
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <div class="history-grid">
          <div class="history-list">
            <h3><Cloud/> 其他窗口的暂存</h3>
            <p v-if="!busy && !copies.length" class="muted">暂无可恢复内容</p>
            <div class="revision" v-for="item in copies" :key="item.token" :class="{active:source===item}">
              <button :disabled="busy" :aria-pressed="source===item" @click="select(item)">{{ item.title || '未命名'+label }}<small>{{ dateText(item.saved_at) }}</small></button>
            </div>
            <h3 v-if="entry.id"><History/> 历史版本</h3>
            <p v-if="entry.id && !busy && !versions.length" class="muted">修改并保存后可在这里恢复之前的版本。</p>
            <div class="revision" v-for="item in versions" :key="item.revision" :class="{active:source===item}">
              <button :disabled="busy" :aria-pressed="source===item" @click="select(item)">{{ item.title || '未命名'+label }}<small>V{{ item.revision }} · {{ dateText(item.saved_at) }}</small></button>
            </div>
          </div>
          <div v-if="selected" class="history-copy" ref="panel">
            <div class="between">
              <button class="button" :disabled="busy" @click="restore()"><Undo2/>载入编辑器</button>
              <button class="subtle" :disabled="busy||selected.body===entry.body" @click="restore(true)">仅载入正文</button>
              <button v-if="copy" class="icon-btn error" :disabled="busy" title="删除暂存" aria-label="删除暂存" @click="discard"><Trash2/></button>
            </div>
            <h3>{{ selected.title || label }}</h3>
            <p class="muted">{{ selected.body.length }} 字符 {{ selected.cover?' · 有配图':'' }}<template v-if="entry.kind==='page'"> · {{ selected.cards.length }} 张卡片 · 顺序 {{ selected.position }}</template></p>
            <p v-if="selected.revision && selected.revision!==entry.revision" class="history-alert">这是较早的版本，请先核对差异。{{ entry.kind==='page' && !copy?'载入历史版本会保留当前页面地址。':'' }}</p>
            <details v-if="selected.cover || selected.cards.length">
              <summary>查看图片与卡片</summary>
              <img v-if="selected.cover" :src="selected.cover" alt="暂存的配图">
              <p v-for="(card,i) in selected.cards" :key="i"><strong>{{ card.title }}</strong> {{ card.url }} {{ card.description }}</p>
            </details>
            <div class="segmented">
              <button :aria-pressed="!changes" @click="changes=false">正文</button>
              <button :aria-pressed="changes" @click="changes=true">对比当前正文</button>
            </div>
            <pre v-if="!changes">{{ selected.body || '暂无正文' }}</pre>
            <template v-else>
              <p class="muted" v-if="entry.body===selected.body">正文相同</p>
              <template v-else>
                <p class="muted">载入后将<del>删除</del>、<ins>新增</ins>以下文字</p>
                <pre><template v-for="(part,i) in diff" :key="i"><template v-if="'common' in part">{{ part.common }}</template><template v-else><del v-if="part.removed">{{ part.removed }}</del><ins v-if="part.added">{{ part.added }}</ins></template></template></pre>
              </template>
            </template>
          </div>
          <div class="history-empty muted" v-else>{{ busy?'读取中…':'选择一份暂存或历史版本进行预览。' }}</div>
        </div>
      </div>
    </dialog>
  </Teleport>
</template>
<style scoped>
.history-copy .between {gap:8px;flex-wrap:wrap;justify-content:start;margin-bottom:10px}
.history-copy .button {min-height:36px;padding:6px 12px;font-size:14px}
.history-copy .icon-btn {margin-left:auto}
.history-copy details {font-size:14px;margin-top:10px}
.history-copy img {max-height:140px}
.segmented {width:fit-content;margin:15px 0 10px;max-width:100%}
.segmented button {font-size:14px;padding-inline:11px}
del {color:var(--error);background:color-mix(in srgb,var(--error) 11%,transparent)}
ins {color:var(--accent);background:var(--wash)}
</style>
