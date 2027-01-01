<script setup lang="ts">
import { onMounted, onBeforeUnmount, ref } from 'vue'
import { Check, Heart, Link2 } from '@lucide/vue'
import { errorMessage, request } from '../http'
const props = defineProps<{post: number}>()
type Likes = {count: number; liked: boolean}
const likes = ref<Likes>({count:0, liked:false})
const busy = ref(false)
const copied = ref(false)
const error = ref('')
const progress = ref(0)
async function like(toggle = true) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    likes.value = toggle ? await request<Likes>('/api/likes', {post:props.post}) : await request<Likes>('/api/likes?post=' + props.post)
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    busy.value = false
  }
}
async function share() {
  const link = document.querySelector<HTMLLinkElement>('link[rel=canonical]')?.href || location.href
  try {
    await navigator.clipboard.writeText(link)
    copied.value = true
    setTimeout(() => copied.value = false, 2400)
  } catch { window.prompt('复制此文章链接', link) }
}
function read() {
  const end = document.getElementById('article-body')?.getBoundingClientRect().bottom || 0
  progress.value = Math.min(1, scrollY / Math.max(1, scrollY + end - innerHeight))
}
onMounted(() => {
  like(false)
  window.addEventListener('scroll', read, {passive:true})
  read()
})
onBeforeUnmount(() => window.removeEventListener('scroll',read))
</script>
<template>
  <button :aria-pressed="likes.liked" :disabled="busy" :title="likes.liked ? '取消喜欢' : '喜欢'" @click="like()">
    <Heart :fill="likes.liked ? 'currentColor' : 'none'"/>喜欢 {{ likes.count }}
  </button>
  <button @click="share"><Check v-if="copied"/><Link2 v-else/>{{ copied ? '已复制' : '复制链接' }}</button>
  <span v-if="error" role="alert" class="error">{{ error }}</span>
  <Teleport to="body"><div class="progress-line" aria-hidden="true" :style="{transform:'scaleX('+progress+')'}"/></Teleport>
</template>
