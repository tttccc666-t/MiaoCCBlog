<script setup lang="ts">
import { defineAsyncComponent, ref } from 'vue'
import { ShieldCheck, Download, MonitorX } from '@lucide/vue'
import { state, api, notify, downloadText, dateText, useChanges, type AdminState } from './state'
import { errorMessage } from '../http'
const Qrcode = defineAsyncComponent(()=>import('qrcode.vue'))
type Action = 'begin'|'enable'|'disable'|'revoke'|'codes'
const names = {begin:'绑定验证器', enable:'确认开启', disable:'关闭两步验证', revoke:'退出其他设备', codes:'更新备用码'}
const action = ref<Action>()
const busy = ref(false)
const current = ref('')
const code = ref('')
const error = ref('')
const enrollment = ref<{secret:string;uri:string}>()
const codes = ref<string[]>([])
useChanges(()=> !!codes.value.length || busy.value)
function start(next?: Action) {
  current.value = code.value = error.value = ''
  enrollment.value = undefined
  action.value = next
}
async function submit() {
  const step = action.value
  if (busy.value || !step) return
  if ((step==='disable' || step==='codes') && !confirm(step==='codes'?'更新后所有旧备用码立即失效，确定继续吗？':'确定关闭两步验证并注销其他设备吗？')) return
  busy.value = true
  error.value = ''
  try {
    const input = {action:step, current:current.value, code:code.value}
    if (step==='begin') {
      enrollment.value = await api('security', input)
      current.value = ''
      action.value = 'enable'
      return
    }
    const response = await api<Pick<AdminState,'security'|'csrf'|'bookmark'> & {codes:string[]}>('security',input)
    state.csrf = response.csrf
    state.security = response.security
    state.bookmark = response.bookmark
    codes.value = response.codes
    start()
    notify({enable:'两步验证已开启',disable:'两步验证已关闭',revoke:'其他设备已退出',codes:'旧备用码已失效'}[step])
  } catch(e) { error.value = errorMessage(e) }
  finally { busy.value = false }
}
function saveCodes() {
  downloadText('miaocc-recovery.txt',state.siteName+' · 管理员备用码\n每组仅可使用一次，请保存在安全的位置。\n\n'+codes.value.join('\n'))
}
</script>
<template>
  <section class="panel stack">
    <div class="between">
      <h2><ShieldCheck/>两步验证</h2>
      <span class="status" :class="{published:state.security.enabledAt}">{{ state.security.enabledAt ? '已开启':'未开启' }}</span>
    </div>
    <p class="muted" v-if="state.security.enabledAt">{{ dateText(state.security.enabledAt) }} 开启，剩余 {{ state.security.remaining }} 组备用码。</p>
    <p v-else class="muted">开启后，登录还需输入验证器上的六位动态验证码。支持常用的 TOTP 验证器。</p>
    <div class="stack" v-if="codes.length">
      <strong>请先保存这 8 组备用码。每组仅能使用一次，离开后无法再次查看。</strong>
      <div class="recovery"><code v-for="item in codes" :key="item">{{ item }}</code></div>
      <div class="row-actions">
        <button class="button" @click="saveCodes"><Download/>下载备用码</button>
        <button class="subtle" @click="codes=[]">我已妥善保存</button>
      </div>
    </div>
    <form v-else-if="action" class="stack" @submit.prevent="submit">
      <div v-if="enrollment" class="enrollment">
        <Qrcode :value="enrollment.uri" :size="200" :margin="4" level="M" render-as="svg"/>
        <p>请用验证器扫描二维码，或手动添加以下密钥。在 10 分钟内输入验证码确认。
          <code>{{ enrollment.secret }}</code></p>
      </div>
      <label v-else class="field">当前密码
        <input v-model="current" type="password" autocomplete="current-password" required>
      </label>
      <label v-if="action==='enable' || action==='disable' || action==='codes'" class="field">
        {{ action==='enable' ? '六位动态验证码' : '动态验证码或备用码' }}
        <input v-model.trim="code" autocomplete="one-time-code" required :maxlength="action==='enable'?6:50">
      </label>
      <p class="muted" v-if="action!=='begin'">确认后，其他设备需要重新登录。</p>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <div class="actions">
        <button class="button" :class="{danger:action==='disable'}" :disabled="busy">{{ names[action] }}</button>
        <button type="button" class="button ghost" @click="start()" :disabled="busy">取消</button>
      </div>
    </form>
    <div v-else class="row-actions">
      <template v-if="state.security.enabledAt">
        <button class="button ghost" @click="start('codes')">更新备用码</button>
        <button class="error" @click="start('disable')">关闭两步验证</button>
      </template>
      <button v-else class="button" @click="start('begin')">绑定验证器</button>
      <button class="subtle" @click="start('revoke')"><MonitorX/> 退出其他设备</button>
    </div>
  </section>
</template>
