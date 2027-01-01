<script setup lang="ts">
import { ref, nextTick } from 'vue'
import { ArrowRight, Eye, EyeOff } from '@lucide/vue'
import Account from './Account.vue'
import { api, state, type AdminState } from './state'
import { errorMessage } from '../http'

const username = ref('')
const password = ref('')
const show=ref(false)
const remember=ref(state.bookmark!==0)
const code = ref('')
const codeInput = ref<HTMLInputElement>()
const needsCode = ref(false)
const busy = ref(false)
const error = ref('')
async function login() {
  if (busy.value) return
  error.value = ''
  busy.value = true
  try {
    const next = await api<AdminState & {needsCode?:boolean}>('login', {username:username.value, password:password.value, code:code.value, remember:remember.value})
    if (next.needsCode) {
      needsCode.value = true
      await nextTick()
      codeInput.value?.focus()
      return
    }
    code.value = ''
    if (!next.mustChange) password.value = ''
    Object.assign(state, next)
  } catch (e) {
    error.value = errorMessage(e)
  } finally { busy.value = false }
}
</script>

<template>
  <main class="gate">
    <section class="panel gate-card">
      <h1 class="studio-logo"><img :src="state.logo" width="56" alt="">{{ state.siteName }}</h1>
      <Account v-if="state.mustChange" :initial-password="password"/>
      <form v-else class="stack" @submit.prevent="login">
        <h2>{{ needsCode ? '两步验证' : '登录管理中心' }}</h2>
        <template v-if="needsCode">
          <label class="field">动态验证码或备用码<input v-model.trim="code" ref="codeInput" autocomplete="one-time-code" maxlength="50" required autofocus>
            <small>输入验证器中的六位数字。若无法使用验证器，可输入一组未使用过的备用码。</small></label>
        </template>
        <template v-else>
        <label class="field">用户名<input v-model.trim="username" required autocomplete="username" maxlength="40" autofocus></label>
        <div class="field">
          <label for="gate-password">密码</label>
          <div class="password-field">
            <input id="gate-password" v-model="password" required :type="show?'text':'password'" autocomplete="current-password">
            <button class="icon-btn" type="button" :aria-label="show?'隐藏密码':'显示密码'" @click="show=!show"><EyeOff v-if="show"/><Eye v-else/></button>
          </div>
        </div>
        <div class="login-option">
          <label><input type="checkbox" v-model="remember" aria-describedby="entry-hint">在此浏览器记住入口</label>
          <small id="entry-hint">长按站点头像即可打开。公用设备请取消勾选。</small>
        </div>
        </template>
        <p class="error" v-if="error" role="alert">{{ error }}</p>
        <button class="button" :disabled="busy">{{ busy ? '验证中…' : '登录' }}<ArrowRight/></button>
      </form>
      <button v-if="needsCode && !state.mustChange" class="subtle" @click="needsCode=false; code=''; password=''; error=''">返回密码登录</button>
      <button v-else-if="state.mustChange" class="subtle" @click="$emit('logout')">退出登录</button>
      <a v-else class="subtle" href="/">回到博客</a>
    </section>
  </main>
</template>
