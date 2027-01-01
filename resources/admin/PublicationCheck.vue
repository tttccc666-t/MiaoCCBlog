<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { ArrowRight, CheckCircle2, ClipboardCheck, X } from '@lucide/vue'
import { api, type Post } from './state'
import type { Entry } from './entries'
import { errorMessage } from '../http'

type Field='body'|'title'|'slug'|'tags'|'cover'|'card'
interface Issue {field:Field;line:number;message:string}
interface Report {characters:number;minutes:number;images:number;headings:number;links:number;total:number;issues:Issue[];cards?:number}
const props=defineProps<{post:Post|Entry}>()
const emit=defineEmits<{close:[];jump:[field:Field,line:number]}>()
const labels={body:'正文',title:'标题',slug:'地址',tags:'标签',cover:'封面',card:'卡片'}
const dialog=ref<HTMLDialogElement>()
const report=ref<Report>()
const loading=ref(false)
const error=ref('')
const stats=computed(()=>{
  const row=report.value
  if (!row) return []
  return [['字数',row.characters.toLocaleString('zh-CN')],['小标题',row.headings],['图片',row.images],['链接',row.links]]
})
const controller=new AbortController()
async function check() {
  if (loading.value) return
  error.value=''
  loading.value=true
  try {
    if ('kind' in props.post) report.value=await api<Report>('entry-check',props.post,controller.signal)
    else {
      const {id,title,slug,body,tags,cover}=props.post
      report.value=await api<Report>('publication-check',{id,title,slug,body,tags,cover},controller.signal)
    }
  }
  catch (e) {if (!controller.signal.aborted) error.value=errorMessage(e)}
  finally {loading.value=false}
}
function select(item:Issue) {
  dialog.value?.close()
  emit('jump',item.field,item.line)
}
onMounted(()=>{dialog.value?.showModal();void check()})
onBeforeUnmount(()=>controller.abort())
</script>
<template>
  <Teleport to="body">
    <dialog ref="dialog" class="studio-modal publication-check" aria-labelledby="check-heading" @close="emit('close')" @click.self="dialog?.close()">
      <div>
        <div class="between modal-heading">
          <h2 id="check-heading"><ClipboardCheck/>发布前检查</h2>
          <button class="icon-btn" type="button" aria-label="关闭检查结果" @click="dialog?.close()"><X/></button>
        </div>
        <p v-if="loading" role="status" class="muted">正在核对正文和站内链接…</p>
        <p v-else-if="error" role="alert" class="error">{{ error }} <button class="subtle" @click="check">重试</button></p>
        <template v-else-if="report">
          <dl>
            <div v-for="stat in stats" :key="stat[0]"><dt>{{ stat[0] }}</dt><dd>{{ stat[1] }}</dd></div>
          </dl>
          <div class="between result" role="status">
            <strong v-if="report.total">{{ report.total }} 处建议核对</strong>
            <strong v-else><CheckCircle2/> 未发现需要调整的地方</strong>
            <span class="muted"><template v-if="report.cards">{{ report.cards }} 张卡片 · </template>约 {{ report.minutes }} 分钟阅读</span>
          </div>
          <ol v-if="report.total">
            <li v-for="(issue,i) in report.issues" :key="i">
              <button type="button" @click="select(issue)">
                <span>{{ issue.field==='card'?'卡片 '+issue.line:issue.line?'第 '+issue.line+' 行':labels[issue.field] }}</span>
                <span>{{ issue.message }}</span><ArrowRight/>
              </button>
            </li>
          </ol>
          <p v-if="report.total>report.issues.length" class="muted">仅列出前 {{ report.issues.length }} 项，处理后可再次检查。</p>
          <p class="muted">{{ report.total?'点一项回到编辑器。':'' }}仅检查当前内容和本站链接，不访问外部网站，不会修改或发布内容。</p>
        </template>
      </div>
    </dialog>
  </Teleport>
</template>
<style scoped>
.publication-check {width:min(630px,94vw)}
dl {display:grid;grid-template-columns:repeat(4,minmax(0,1fr));background:var(--soft);border-radius:12px;padding:16px 0;margin:16px 0}
dl div {text-align:center}
dl div+div {border-left:1px solid var(--line)}
dt {font-size:13px;color:var(--muted)}
dd {font-size:clamp(15px,3.9vw,22px);font-weight:650;font-variant-numeric:tabular-nums}
.result {margin:16px 0;flex-wrap:wrap;gap:6px}
.result svg {color:var(--accent)}
ol {list-style:none;margin:0 0 16px;padding:0}
li {border-bottom:1px solid var(--line)}
li button {display:grid;width:100%;text-align:left;grid-template-columns:5.2em minmax(0,1fr) 18px;align-items:center;gap:8px;padding:14px 0;font-size:15px}
li button:hover {background:var(--soft)}
li button span:first-child {font-size:14px;color:var(--accent);font-weight:600}
li svg {width:18px;color:var(--muted)}
@media(max-width:430px){li button {font-size:14px;grid-template-columns:4.2em minmax(0,1fr) 16px}li button span:first-child {font-size:13px}}
</style>
