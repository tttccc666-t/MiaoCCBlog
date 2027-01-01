<script setup lang="ts">
import { ref, nextTick } from 'vue'
import { ArrowRight } from '@lucide/vue'
import Account from './Account.vue'
import { api, state, type AdminState } from './state'
import { errorMessage } from '../http'

const username = ref('')
const password = ref('')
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
    const next = await api<AdminState & {needsCode?:boolean}>('login', {username:username.value, password:password.value, code:code.value})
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
        <label class="field">密码<input v-model="password" required type="password" autocomplete="current-password"></label>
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
