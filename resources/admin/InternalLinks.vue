<script setup lang="ts">
import { nextTick, onMounted, ref, watch } from 'vue'
import { CornerDownLeft, Link2, Search, X } from '@lucide/vue'
import { request, errorMessage } from '../http'

const labels = {post:'文章',series:'专栏',page:'页面',moment:'说说'}
interface Match {kind:keyof typeof labels;title:string;url:string;id:number}
const props=defineProps<{selected:string;post?:number;entry?:{kind:'page'|'moment';id?:number}}>()
const emit=defineEmits<{close:[];select:[title:string,url:string]}>()
const dialog=ref<HTMLDialogElement>()
const input=ref<HTMLInputElement>()
const query=ref('')
const results=ref<Match[]>([])
const cursor=ref(0)
const loading=ref(false)
const error=ref('')
const retry=ref(0)
watch([query,retry],([q],_,cleanup)=>{
  cursor.value=0
  loading.value=true
  error.value=''
  results.value=[]
  const controller=new AbortController()
  const timer=setTimeout(async()=>{
    try {
      const list=await request<{items:Match[]}>('/api/search?q='+encodeURIComponent(q.trim()),undefined,undefined,controller.signal)
      if (controller.signal.aborted) return
      results.value=list.items.filter(row=>!(row.kind==='post' && row.id===props.post) &&
        !(row.kind===props.entry?.kind && row.id===props.entry.id))
    } catch (e) {
      if (!controller.signal.aborted) error.value=errorMessage(e)
    } finally {
      if (!controller.signal.aborted) loading.value=false
    }
  },q?180:0)
  cleanup(()=>{clearTimeout(timer);controller.abort()})
},{immediate:true})
function choose(item?:Match) {
  if (!item || loading.value) return
  dialog.value?.close()
  emit('select',props.selected||item.title,item.url)
}
async function keydown(e:KeyboardEvent) {
  if (e.isComposing || !results.value.length) return
  if (e.key==='Enter') {e.preventDefault();choose(results.value[cursor.value]);return}
  if (!['ArrowDown','ArrowUp'].includes(e.key)) return
  e.preventDefault()
  cursor.value=(cursor.value+(e.key==='ArrowDown'?1:-1)+results.value.length)%results.value.length
  await nextTick()
  dialog.value?.querySelector('[aria-selected=true]')?.scrollIntoView({block:'nearest'})
}
onMounted(()=>{dialog.value?.showModal();input.value?.focus()})
</script>
<template>
  <Teleport to="body">
    <dialog class="studio-modal internal-links" ref="dialog" @click.self="dialog?.close()" @close="emit('close')" aria-labelledby="link-heading">
      <div>
        <div class="between modal-heading">
          <h2 id="link-heading"><Link2/>插入站内链接</h2>
          <button class="icon-btn" aria-label="关闭站内搜索" @click="dialog?.close()"><X/></button>
        </div>
        <label class="post-search">
          <Search/>
          <input ref="input" type="search" role="combobox" aria-label="搜索站内链接" placeholder="搜索文章、专栏、说说或页面"
            aria-controls="internal-options" aria-expanded="true" aria-autocomplete="list"
            :aria-activedescendant="results.length?'internal-link-'+cursor:undefined" @keydown="keydown" v-model="query" maxlength="80">
        </label>
        <p v-if="error" class="error" role="alert">{{ error }} <button class="subtle" @click="retry++">重试</button></p>
        <p v-else-if="!results.length" class="muted" role="status">{{ loading?'正在搜索…':query?'没有匹配的公开内容。':'暂无可插入的其他公开内容。' }}</p>
        <div role="listbox" id="internal-options" aria-label="已公开的内容">
          <button v-for="(item,i) in results" :id="'internal-link-'+i" :key="item.url" type="button" role="option" tabindex="-1"
            :aria-selected="i===cursor" @click="choose(item)" @pointermove="cursor=i">
            <span>{{ labels[item.kind] }}</span><strong>{{ item.title }}</strong><CornerDownLeft v-if="i===cursor"/>
          </button>
        </div>
        <p class="muted">{{ selected?'将保留选中文字作为链接文字。':'默认使用目标标题作为链接文字。' }} 可用 ↑ ↓ 选择，回车插入。</p>
      </div>
    </dialog>
  </Teleport>
</template>
<style scoped>
.internal-links {width:min(560px,94vw)}
.post-search {display:block;width:100%;max-width:none;margin:16px 0}
.post-search svg {position:absolute;top:50%;left:12px;transform:translateY(-50%);color:var(--muted);pointer-events:none}
.internal-links .post-search input {padding-inline:39px 10px}
#internal-options {max-height:45dvh;overflow:auto}
#internal-options button {width:100%;display:grid;grid-template-columns:2.8em minmax(0,1fr) 18px;
  border-radius:9px;align-items:center;gap:8px;padding:12px;text-align:left;font-size:15px}
#internal-options button[aria-selected=true] {background:var(--wash)}
#internal-options span {font-size:13px;color:var(--accent)}
#internal-options strong {font-weight:500;overflow-wrap:anywhere}
#internal-options svg {color:var(--accent)}
p.muted:last-child {margin-top:16px}
</style>
