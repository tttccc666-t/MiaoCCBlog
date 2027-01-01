<script setup lang="ts">
import { ref, onBeforeUnmount, defineAsyncComponent } from 'vue'
import { Copy, Download, KeyRound, Bookmark, QrCode, X } from '@lucide/vue'
import { state, api, notify, report, downloadText, dateText, entry, rememberEntry, updatingBookmark, useChanges, type AdminState } from './state'
import { errorMessage } from '../http'

import Security from './Security.vue'

const EntryQr = defineAsyncComponent(()=>import('qrcode.vue'))
const mobileEntry = ref<HTMLDialogElement>()
const revealing = ref(false)
const original = location.origin + entry
let hideTimer:ReturnType<typeof setTimeout>

function hideEntry() {
  clearTimeout(hideTimer)
  revealing.value = false
  mobileEntry.value?.close()
  document.removeEventListener('visibilitychange',hideEntry)
  window.removeEventListener('pagehide',hideEntry)
}
function showEntry() {
  revealing.value = true
  mobileEntry.value?.showModal()
  hideTimer = setTimeout(hideEntry,60000)
  document.addEventListener('visibilitychange',hideEntry)
  window.addEventListener('pagehide',hideEntry)
}
onBeforeUnmount(hideEntry)

const code = ref('')
const props = defineProps<{initialPassword?: string}>()
const username = ref(state.username)
const current = ref(props.initialPassword || '')
const password = ref('')
const repeat = ref('')
const error = ref('')
const busy = ref(false)
const exporting = ref(false)
useChanges(()=>busy.value || !!password.value || !!repeat.value || username.value!==state.username)
async function copyEntry(full=false) {
  try {
    await navigator.clipboard.writeText(full?original:location.origin+'/me')
    notify(full?'已复制原入口，请勿公开分享':'已复制快捷地址，仅在记住入口的浏览器有效')
  } catch { notify('无法访问剪贴板，请检查浏览器权限。',true) }
}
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
    <section v-if="!state.mustChange" class="panel stack">
      <div class="between">
        <h2><Bookmark/>快捷入口</h2>
        <button type="button" class="switch" role="switch" aria-label="在此浏览器记住入口" :aria-checked="!!state.bookmark"
          :disabled="updatingBookmark" @click="rememberEntry(!state.bookmark)"></button>
      </div>
      <p v-if="state.bookmark" class="muted">长按左上角的站点头像，按 <kbd>Alt</kbd> + <kbd>M</kbd>，或在地址栏输入 <strong>/me</strong>。此浏览器记到 {{ dateText(state.bookmark).slice(0,10) }}，登录过期仍需验证。</p>
      <p v-else class="muted">在个人设备上记住入口 90 天，就可以从博客长按站点头像打开后台。登录过期仍需验证。</p>
      <div class="actions entry-actions">
        <button v-if="state.bookmark" class="button ghost" @click="copyEntry()"><Copy/>复制快捷地址</button>
        <button class="subtle" type="button" aria-haspopup="dialog" @click="showEntry"><QrCode/> 手机扫码</button>
        <button class="subtle" type="button" @click="copyEntry(true)">复制原入口</button>
      </div>
      <small class="muted">扫码会显示原入口，请在私密环境下操作。退出其他设备会一并撤销它们的快捷入口。</small>
      <dialog ref="mobileEntry" aria-labelledby="entry-title" class="studio-modal entry-code"
        @close="hideEntry" @click.self="hideEntry">
        <div>
          <div class="modal-heading between">
            <h2 id="entry-title">在手机上打开后台</h2>
            <button class="icon-btn" type="button" aria-label="关闭二维码" @click="hideEntry"><X/></button>
          </div>
          <p>用自己的手机相机扫码，按提示登录。勾选「在此浏览器记住入口」后可直接长按站点头像。</p>
          <div class="entry-qr" v-if="revealing">
            <EntryQr :value="original" :size="240" :margin="4" level="M" render-as="svg" role="img" aria-label="管理中心原入口二维码"/>
          </div>
          <p class="muted">二维码含原入口，请勿分享。窗口会在 60 秒后自动关闭，原地址仍然有效。</p>
        </div>
      </dialog>
    </section>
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
      <p class="muted">JSON 文件包含站点设置、个人链接、所有文章、专栏及章节顺序、说说、独立页面、图片信息和留言。导出内容可能含有未发布的文字，请妥善保管。图片文件需要在服务器上单独备份。</p>
      <div><button class="button ghost" :disabled="exporting" @click="download">下载 JSON</button></div>
    </section>
  </div>
</template>
