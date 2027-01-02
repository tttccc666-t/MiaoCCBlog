<script setup lang="ts">
import { ref } from 'vue'
import { play } from '../feedback'
import { UserRound, Link2, Check, Send } from '@lucide/vue'
import { errorMessage, request } from '../http'

const props = defineProps<{post: number | null}>()
const name = ref('')
const url = ref('')
const message = ref('')
const company = ref('')
const sending = ref(false)
const success = ref(false)
const error = ref('')
async function submit() {
  if (sending.value) return
  error.value = ''
  success.value = false
  if (!name.value.trim() || !message.value.trim()) {
    error.value = '请填写昵称和内容。'
    return
  }
  sending.value = true
  try {
    await request('/api/messages', {
      post: props.post, name: name.value.trim(), url: url.value.trim(), message: message.value.trim(), company: company.value,
    })
    success.value = true
    void play('confirm')
    message.value = ''
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <form class="message-form" @submit.prevent="submit">
    <textarea v-model="message" :aria-label="post ? '评论内容' : '留言内容'" :placeholder="post ? '写下你的评论…' : '想说的话…'"
      rows="5" maxlength="2000" required @input="success = false" @keydown.ctrl.enter.prevent="submit"/>
    <div class="message-line">
      <label><UserRound/><input v-model="name" aria-label="昵称" placeholder="昵称" maxlength="28" autocomplete="nickname" required></label>
      <label><Link2/><input v-model="url" type="url" aria-label="网址（可选）" placeholder="网址（可选）" autocomplete="url" maxlength="1000"></label>
      <input class="trap" v-model="company" name="company" autocomplete="off" tabindex="-1" aria-hidden="true">
      <button data-cue="manual" type="submit" class="button" :disabled="sending"><Send :size="16"/>{{ sending ? '提交中…' : post ? '发表评论' : '提交留言' }}</button>
    </div>
    <p v-if="success" role="status" class="success"><Check :size="17"/> 已提交，博主审核通过后就会显示。</p>
    <p v-else-if="error" role="alert" class="error">{{ error }}</p>
    <p v-else class="muted">内容经博主审核后公开。请勿留下私人联系方式。</p>
  </form>
</template>
