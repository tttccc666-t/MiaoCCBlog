<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { Activity, ArrowUpRight, CheckCircle2, CircleAlert, Download, Info, RefreshCw, X } from '@lucide/vue'
import { api, dateText, downloadText } from './state'
import { errorMessage } from '../http'

const emit=defineEmits<{close:[]}>()
const labels={ok:'通过',error:'异常',info:'提示',optional:'可选'} as const
interface Report {
  version:string|null;commit:string|null;failed:number;checked_at:number
  items:{state:keyof typeof labels;label:string;hint:string}[]
}
const repo='https://github.com/tttccc666-t/MiaoCCBlog'
const dialog=ref<HTMLDialogElement>()
const report=ref<Report>()
const loading=ref(false)
const error=ref('')
const controller=new AbortController()
const summary=computed(()=>{
  const result=report.value
  if (!result) return ''
  return result.failed?'有 '+result.failed+' 项需要处理':'自检通过'
})
async function check() {
  if (loading.value) return
  loading.value=true
  error.value=''
  try { report.value=await api<Report>('diagnostics',{},controller.signal) }
  catch(e) { if (!controller.signal.aborted) error.value=errorMessage(e) }
  finally { loading.value=false }
}
function download() {
  const result=report.value
  if (!result) return
  const lines=['MiaoCCBlog '+(result.version||'版本未知'),result.commit||'',
    dateText(result.checked_at)+'（北京时间）',summary.value,'',
    ...result.items.map(item=>'['+labels[item.state]+'] '+item.label+(item.hint?' · '+item.hint:''))]
  downloadText('miaocc-check-'+result.checked_at+'.txt',lines.join('\n')+'\n')
}
onMounted(()=>{dialog.value?.showModal();void check()})
onBeforeUnmount(()=>controller.abort())
</script>

<template>
  <Teleport to="body">
    <dialog ref="dialog" class="studio-modal diagnostics" aria-labelledby="diagnostics-title"
      @click.self="dialog?.close()" @close="emit('close')">
      <div>
        <header class="between modal-heading">
          <h2 id="diagnostics-title"><Activity/>版本与自检</h2>
          <button class="icon-btn" aria-label="关闭自检" @click="dialog?.close()"><X/></button>
        </header>
        <div class="check-overview">
          <strong role="status" :class="{error:!loading&&(error||report?.failed)}">
            {{ loading?'正在检查站点…':error?'未完成检查':summary }}
          </strong>
          <button class="subtle" :disabled="loading" @click="check"><RefreshCw/>重新检查</button>
          <small class="muted" v-if="report&&!error">{{ dateText(report.checked_at) }}（北京时间）</small>
        </div>
        <p class="error" role="alert" v-if="error">{{ error }}</p>
        <template v-else-if="report">
          <div class="version-row">
            <a v-if="report.version" class="subtle" :href="repo+'/releases/tag/'+report.version" rel="noreferrer" target="_blank">{{ report.version }} <ArrowUpRight/></a>
            <span v-else class="muted">未识别到部署版本</span>
            <a class="subtle" :href="repo+'/releases/latest'" target="_blank" rel="noreferrer">最新发布 <ArrowUpRight/></a>
          </div>
          <ul aria-label="自检结果">
            <li v-for="item in report.items" :key="item.label">
              <span :data-state="item.state">
                <CheckCircle2 v-if="item.state==='ok'"/><CircleAlert v-else-if="item.state==='error'"/><Info v-else/>
                {{ labels[item.state] }}
              </span>
              <div>{{ item.label }}<p v-if="item.hint" class="muted">{{ item.hint }}</p></div>
            </li>
          </ul>
          <div class="actions">
            <button class="subtle" :disabled="loading" @click="download"><Download/>下载检查报告</button>
            <a class="subtle" :href="repo+'/blob/main/INSTALL.md'" target="_blank" rel="noreferrer">安装与升级 <ArrowUpRight/></a>
          </div>
        </template>
        <p class="muted">仅检查本机文件和运行环境。报告包含程序与 PHP 版本，请谨慎分享。升级前请备份数据和密钥。</p>
      </div>
    </dialog>
  </Teleport>
</template>

<style scoped>
.diagnostics {width:min(570px,94vw)}
.check-overview {background:var(--soft);display:grid;grid-template-columns:1fr auto;align-items:center;gap:3px 8px;border-radius:12px;margin-top:16px;padding:14px 16px}
.check-overview small {grid-column:1/-1}
.check-overview strong:not(.error),[data-state=ok] {color:var(--accent)}
.version-row,.actions {display:flex;flex-wrap:wrap;gap:4px 12px;justify-content:space-between;align-items:center;padding:8px 0}
.subtle,li span {display:inline-flex;align-items:center;gap:6px;font-weight:600}
.subtle {min-height:36px}
ul {padding:0;list-style:none}
li {display:grid;grid-template-columns:64px minmax(0,1fr);gap:10px;align-items:start;border-top:1px solid var(--line);padding:8px 0;font-size:14px;overflow-wrap:anywhere}
li span {font-size:13px;color:var(--muted)}
[data-state=error] {color:var(--error)}
li:last-child {border-bottom:1px solid var(--line)}
p.error {margin:12px 0}
@media (max-width:390px) {
  .check-overview {padding:12px 10px;font-size:14px}
  li {grid-template-columns:54px minmax(0,1fr);gap:6px}
}
@media (max-width:600px) {
  li {padding:5px 0}
  .version-row,.actions {padding:5px 0}
}
</style>
