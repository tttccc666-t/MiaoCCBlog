<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { MessagesSquare, RefreshCw } from '@lucide/vue'
import { api, dateText, notify, report, state, useChanges } from './state'
import Pager from './Pager.vue'
import GeminiButton from './GeminiButton.vue'

const filters = {pending:'待审核',approved:'已公开',hidden:'已隐藏',all:'全部'}
type Status = Exclude<keyof typeof filters,'all'>
interface Message {
  id:number; name:string; url:string; message:string; title:string|null; status:Status;
  post_id:number|null; created_at:number; reply:string
}
const filter = ref<keyof typeof filters>('pending')
const result = ref<{items:Message[],total:number,page:number,pending:number}>()
const editing = ref<Message>()
const reply = ref('')
const busy = ref(false)
const dirty = () => !!editing.value && editing.value.reply !== reply.value
useChanges(dirty)
function cancel() {
  if (dirty() && !confirm('回复尚未保存，确定放弃吗？')) return false
  editing.value = undefined
  return true
}
function edit(item: Message) {
  if (!cancel()) return
  editing.value = item
  reply.value = item.reply
}
async function load(page = 1, status = filter.value) {
  if (!cancel()) return
  busy.value = true
  try {
    const data = await api<NonNullable<typeof result.value>>('messages?state='+status+'&page='+page)
    if (page > 1 && !data.items.length) {
      await load(Math.max(1,Math.ceil(data.total/15)),status)
      return
    }
    state.pending = data.pending
    result.value = data
    filter.value = status
  } catch (e) { report(e) }
  finally { busy.value = false }
}
async function moderate(item: Message, action: Status|'reply'|'delete') {
  if (busy.value) return
  if (action !== 'reply' && !cancel()) return
  if (action === 'delete' && !confirm('永久删除这条留言和回复吗？')) return
  busy.value = true
  try {
    await api('moderate', {id:item.id, action, reply:reply.value})
    editing.value = undefined
    notify(action === 'delete' ? '已删除' : action === 'reply' ?
      (item.status==='approved'?'回复已更新':'回复已保存，公开留言后可见') : '留言状态已更新')
    await load(result.value?.page)
  } catch (e) { report(e) }
  finally { busy.value = false }
}
onMounted(() => load())
</script>

<template>
  <header class="desk-top"><h1>评论与留言</h1>
    <button class="button ghost" :disabled="busy" @click="load(result?.page)"><RefreshCw/>刷新</button>
  </header>
  <div class="desk-body">
    <section class="panel">
      <div class="list-tools">
        <div class="filters">
          <button v-for="(title,key) in filters" :key="key" :disabled="busy" :aria-pressed="filter===key" @click="load(1,key)">
            {{ title }} <small v-if="key==='pending'">{{ state.pending }}</small>
          </button>
        </div>
        <small class="muted">通过审核后才会公开显示</small>
      </div>
      <div v-if="!result?.items.length" class="no-items"><MessagesSquare/><p>{{ busy ? '加载中…' : '这里还没有留言' }}</p></div>
      <template v-else>
        <article class="mod-item" v-for="item in result.items" :key="item.id">
          <div class="item-heading">
            <span class="status" :class="item.status">{{ filters[item.status] }}</span>
            <strong>{{ item.name }}</strong>
            <a v-if="item.url" class="subtle" :href="item.url" target="_blank" rel="noopener noreferrer nofollow">{{ item.url }}</a>
          </div>
          <div class="row-meta">
            <time>{{ dateText(item.created_at) }}</time>
            <span>{{ item.post_id?'评论于《'+item.title+'》':'来自留言板' }}</span>
          </div>
          <p>{{ item.message }}</p>
          <form v-if="editing?.id===item.id" class="reply-form stack" @submit.prevent="moderate(item,'reply')">
            <textarea v-model="reply" aria-label="回复内容" rows="3" maxlength="3000" placeholder="写下回复，清空后保存可移除回复"></textarea>
            <div class="actions"><button :disabled="busy" class="button">保存回复</button>
              <button type="button" class="button ghost" @click="cancel">取消</button>
              <GeminiButton kind="reply" :message="item.message" v-model="reply" label="拟回复" :disabled="busy"/>
            </div>
          </form>
          <p v-else-if="item.reply" class="reply-text"><strong>我的回复</strong>　{{ item.reply }}</p>
          <div v-if="editing?.id!==item.id" class="row-actions">
            <button v-if="item.status!=='approved'" @click="moderate(item,'approved')">审核通过</button>
            <button v-if="item.status!=='hidden'" @click="moderate(item,'hidden')">隐藏</button>
            <button @click="edit(item)">{{ item.reply ? '编辑回复' : '回复' }}</button>
            <button class="error" @click="moderate(item,'delete')">删除</button>
          </div>
        </article>
        <Pager :page="result.page" :total="result.total" :busy="busy" @go="load"/>
      </template>
    </section>
  </div>
</template>
