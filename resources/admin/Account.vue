<script setup lang="ts">
import { ref } from 'vue'
import { Download, KeyRound } from '@lucide/vue'
import { state, api, notify, report, downloadText, type AdminState } from './state'
import { errorMessage } from '../http'

import Security from './Security.vue'

const code = ref('')
const props = defineProps<{initialPassword?: string}>()
const username = ref(state.username)
const current = ref(props.initialPassword || '')
const password = ref('')
const repeat = ref('')
const error = ref('')
const busy = ref(false)
const exporting = ref(false)
async function update() {
  if (busy.value) return
  if (password.value !== repeat.value) {
    error.value = '两次输入的新密码不同。'
    return
  }
  busy.value = true
  error.value = ''
  try {
    const next = await api<AdminState>('account', {
      username: username.value, current: current.value, password: password.value, code: code.value,
    })
    current.value = password.value = repeat.value = code.value = ''
    Object.assign(state, next)
    notify('账号已更新，其他会话已退出。')
  } catch (e) {
    error.value = errorMessage(e)
  } finally { busy.value = false }
}
async function download() {
  exporting.value = true
  try {
    const data = await api('export', {})
    downloadText('miaocc-' + new Date().toISOString().slice(0,10) + '.json', JSON.stringify(data, null, 2), 'application/json')
  } catch (e) { report(e) }
  finally { exporting.value = false }
}
</script>
<template>
  <header v-if="!state.mustChange" class="desk-top"><h1>账户安全</h1></header>
  <div class="account-stack stack">
    <form class="stack" :class="{panel:!state.mustChange}" @submit.prevent="update">
      <h2><KeyRound/>{{ state.mustChange ? '设置新密码' : '修改登录信息' }}</h2>
      <p class="muted" v-if="state.mustChange">首次登录，请先将临时密码换成自己的密码。</p>
      <label class="field">用户名<input v-model.trim="username" autocomplete="username" maxlength="40" required></label>
      <label v-if="!initialPassword" class="field">{{ state.mustChange ? '临时密码' : '当前密码' }}
        <input v-model="current" autocomplete="current-password" type="password" required>
      </label>
      <label class="field">新密码<input v-model="password" autocomplete="new-password" type="password" minlength="12" placeholder="至少 12 个字符，最多 72 字节" required></label>
      <label class="field">确认新密码<input v-model="repeat" autocomplete="new-password" type="password" minlength="12" required></label>
      <label v-if="!state.mustChange && state.security.enabledAt" class="field">动态验证码或备用码<input v-model.trim="code" maxlength="50" required autocomplete="one-time-code"></label>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <div><button class="button" :disabled="busy">{{ state.mustChange ? '保存并进入管理中心' : '更新账号' }}</button></div>
    </form>
    <Security v-if="!state.mustChange"/>
    <section v-if="!state.mustChange" class="panel stack">
      <h2><Download/>导出博客数据</h2>
      <p class="muted">JSON 文件包含站点设置、个人链接、所有文章、说说、独立页面、图片信息和留言。导出内容可能含有未发布的文字，请妥善保管。图片文件需要在服务器上单独备份。</p>
      <div><button class="button ghost" :disabled="exporting" @click="download">下载 JSON</button></div>
    </section>
  </div>
</template>
