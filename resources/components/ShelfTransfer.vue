<script setup lang="ts">
import { computed, onMounted, ref, shallowRef } from 'vue'
import { ArrowRight, Check, Download, FileUp, X } from '@lucide/vue'
import { areas, readLocal, readBackup, merge, commit, downloadBackup, type Local, type Backup } from '../transfer'
import { errorMessage } from '../http'
import { play } from '../feedback'

const emit=defineEmits<{close:[];updated:[]}>()
const modal=ref<HTMLDialogElement>()
const file=ref<HTMLInputElement>()
const local=shallowRef<Local>()
const backup=shallowRef<Backup>()
const names={saved:'收藏',recent:'最近阅读',clips:'摘录与笔记'}
const chosen=ref({saved:true,recent:true,clips:true})
const active=computed(()=>backup.value??local.value?.data)
const count=computed(()=>areas.reduce((sum,key)=>sum+(chosen.value[key] ? active.value?.[key].length||0 : 0),0))
const error=ref('')
const success=ref('')
const busy=ref(false)
const useBackup=ref(false)
const plan=computed(()=>local.value&&backup.value?merge(local.value.data,backup.value,chosen.value,useBackup.value):undefined)
function reset() {
  error.value=''
  success.value=''
  useBackup.value=false
  backup.value=undefined
  chosen.value={saved:true,recent:true,clips:true}
  try {local.value=readLocal()}
  catch(e) {local.value=undefined;error.value=errorMessage(e)}
}
async function load() {
  const selected=file.value?.files?.[0]
  if (!selected||busy.value) return
  file.value!.value=''
  reset()
  busy.value=true
  try {backup.value=await readBackup(selected)}
  catch(e) {error.value=errorMessage(e)}
  finally {busy.value=false}
}
function download() {
  if (!count.value||!local.value) return
  try {
    local.value=readLocal()
    downloadBackup(local.value.data,chosen.value)
    error.value=''
    success.value='已生成备份，请妥善保存下载的 JSON 文件。'
    void play('drop')
  } catch(e) {error.value=errorMessage(e)}
}
function apply() {
  if (!local.value||!plan.value?.changed.length) return
  try {
    if (!commit(local.value,plan.value)) {
      local.value=readLocal()
      error.value='本机书架刚刚发生了变化，已更新预览，请重新核对。'
      return
    }
    emit('updated')
    reset()
    success.value='合并完成，已更新当前浏览器的书架。'
    void play('confirm')
  } catch(e) {error.value=errorMessage(e)}
}
function close() {
  void play('snap')
  emit('close')
}
onMounted(()=>{reset();modal.value?.showModal()})
</script>
<template>
  <dialog ref="modal" class="site-dialog transfer" aria-labelledby="transfer-title" @cancel.prevent="close" @click.self="close">
    <div>
      <header><h2 id="transfer-title">{{ backup?'核对备份':'迁移书架' }}</h2>
        <button type="button" aria-label="关闭迁移书架" @click="close"><X/></button>
      </header>
      <p v-if="backup">备份时间 · {{ new Date(backup.exportedAt).toLocaleString('zh-CN') }}</p>
      <p v-else>在旧设备上导出文件，在新设备上打开本站再选择备份。文件仅在浏览器内处理，含明文记录，请妥善保管。</p>
      <div class="transfer-data" v-if="local&&active">
        <div class="transfer-row"><span>选择内容</span><span v-if="backup">备份</span><span>{{ backup?'本机 → 合并后':'本机' }}</span></div>
        <label class="transfer-row" v-for="key in areas" :key="key">
          <span><input type="checkbox" v-model="chosen[key]" :disabled="!active[key].length" @change="success=''">{{ names[key] }}</span>
          <span>{{ active[key].length }}</span>
          <span v-if="plan">{{ local.data[key].length }} <ArrowRight/> <strong>{{ plan.data[key].length }}</strong></span>
        </label>
      </div>
      <template v-if="plan">
        <p>重复文章按最近时间合并，阅读记录最多保留 60 篇。{{ plan.omitted?'将略去较早的 '+plan.omitted+' 条阅读记录。':'' }}</p>
        <p v-if="plan.skipped">有 {{ plan.skipped }} 条摘录编号相同但原文不同，将保留本机内容。</p>
        <label class="transfer-conflict" v-if="plan.conflicts">
          {{ plan.conflicts }} 条摘录的笔记内容不同
          <select aria-label="笔记冲突处理" v-model="useBackup">
            <option :value="false">保留本机笔记</option>
            <option :value="true">用备份中的笔记替换</option>
          </select>
        </label>
        <p v-if="!plan.changed.length" class="success" role="status">{{ count?'所选内容已在书架中，无需重复导入。':'请勾选要导入的内容。' }}</p>
      </template>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <p v-else-if="success" class="success" role="status"><Check/>{{ success }}</p>
      <input ref="file" type="file" hidden accept=".json,application/json" aria-label="书架备份文件" @change="load">
      <footer v-if="backup">
        <button type="button" class="button ghost" @click="reset">取消导入</button>
        <button type="button" class="button" :disabled="!plan?.changed.length" data-cue="manual" @click="apply">确认合并</button>
      </footer>
      <footer v-else>
        <button type="button" class="button ghost" :disabled="busy||!local" @click="file?.click()"><FileUp/>{{ busy?'读取中…':'选择备份' }}</button>
        <button type="button" class="button" :disabled="busy||!count||!local" data-cue="manual" @click="download"><Download/>导出备份</button>
      </footer>
    </div>
  </dialog>
</template>
