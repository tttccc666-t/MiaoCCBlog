<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { ArrowUpRight, Check, CircleAlert, KeyRound, LoaderCircle, Plug, RefreshCw, SlidersHorizontal, Trash2, LockKeyhole } from '@lucide/vue'
import { api, notify, useChanges } from './state'
import { errorMessage } from '../http'
import type { GeminiConfig, Result, Usage } from './gemini'

const props=defineProps<{initial?:GeminiConfig; embedded?:boolean}>()
const emit=defineEmits<{saved:[config:GeminiConfig];usage:[usage:Usage]}>()
const config=ref<GeminiConfig>()
const key=ref('')
const model=ref('')
const voice=ref('')
const daily=ref(50)
const paused=ref(false)
const choices=ref<string[]>([])
const pick=ref('')
const error=ref('')
const success=ref('')
const busy=ref('')
const abort=new AbortController()
const dirty=computed(()=>!!config.value && (!!key.value || model.value!==config.value.model ||
  voice.value!==config.value.voice || daily.value!==config.value.dailyLimit || paused.value!==config.value.paused))
const canTest=computed(()=>!!key.value.trim() || (!!config.value?.configured && !config.value.problem))
const stateLabel=computed(()=>config.value?.problem?'需重新配置':!config.value?.configured?'未配置':config.value.paused?'已暂停':'已配置')

useChanges(()=>dirty.value || busy.value==='save')
defineExpose({canClose:()=>!['save','remove'].includes(busy.value) && (!dirty.value || confirm('设置尚未保存，确定放弃本次修改吗？'))})
function reset(value:GeminiConfig) {
  config.value={...value}
  key.value=''
  model.value=value.model
  voice.value=value.voice
  daily.value=value.dailyLimit
  paused.value=value.paused
}
function credentials() {
  return {revision:config.value?.revision,key:key.value.trim() || undefined}
}
function clearMessage() {
  error.value=success.value=''
}
function keyChanged() {
  clearMessage()
  choices.value=[]
  pick.value=''
}
function setUsage(value:Usage) {
  if (config.value) config.value.usage=value
  emit('usage',value)
}
async function execute(action:'load'|'models'|'test'|'save'|'remove') {
  if (busy.value) return
  if (action==='remove' && !confirm('移除本站保存的 API 密钥并停用协作？未保存的设置会丢失。Google AI Studio 中的密钥仍有效。')) return
  clearMessage()
  busy.value=action
  const {signal}=abort
  try {
    if (action==='load') {
      reset(props.initial || await api<GeminiConfig>('gemini',undefined,signal))
    } else if (action==='models') {
      const data=await api<{models:string[]}>('gemini-models',credentials(),signal)
      choices.value=data.models
      pick.value=choices.value.includes(model.value)?model.value:''
      success.value='已获取 '+choices.value.length+' 个候选模型，请测试所选模型的访问权限。'
    } else if (action==='test') {
      const response=await api<Result>('gemini-test',{...credentials(),model:model.value.trim()},signal)
      setUsage(response.usage)
      success.value=response.model+' 已返回测试回复。'+(dirty.value?'记得保存设置。':'')
    } else {
      const saved=await api<GeminiConfig>('gemini-save',action==='remove'
        ? {revision:config.value?.revision,remove:true}
        : {...credentials(),model:model.value.trim(),voice:voice.value,dailyLimit:daily.value,paused:paused.value},signal)
      reset(saved)
      choices.value=[]
      pick.value=''
      emit('saved',saved)
      success.value=action==='save'?'Gemini 设置已保存':'本站已移除密钥'
      if (!props.embedded) notify(success.value)
    }
  } catch(e) {
    if (!signal.aborted) error.value=errorMessage(e)
    if (action==='test' && !signal.aborted) {
      // A failed probe may have consumed one local call. Keep unsaved preferences intact.
      try { setUsage((await api<GeminiConfig>('gemini',undefined,signal)).usage) }
      catch { /* keep the test error visible */ }
    }
  } finally { busy.value='' }
}
onMounted(()=>execute('load'))
onBeforeUnmount(()=>{abort.abort();key.value=''})
</script>

<template>
  <form class="gemini-setup" :class="{embedded}" @submit.prevent="execute('save')" @input="clearMessage" autocomplete="off">
    <header v-if="!embedded" class="desk-top">
      <h1>Gemini 设置</h1>
      <button class="button" type="submit" :disabled="!dirty||!!busy">{{ busy==='save'?'保存中…':'保存设置' }}</button>
    </header>
    <div v-if="!config" class="no-items">
      <template v-if="busy"><LoaderCircle class="spin"/>正在读取设置…</template>
      <template v-else><p class="error" role="alert">{{ error }}</p><button type="button" class="button ghost" @click="execute('load')">重新加载</button></template>
    </div>
    <fieldset v-else class="desk-body settings-grid" :disabled="!!busy">
      <div class="stack">
        <section class="panel stack">
          <div class="between">
            <h2><KeyRound/>Google AI Studio</h2>
            <span class="status" :class="{approved:config.configured&&!config.paused&&!config.problem}">{{ stateLabel }}</span>
          </div>
          <div class="field">
            <div class="between">
              <label for="gemini-api-key">API 密钥</label>
              <a class="subtle" href="https://aistudio.google.com/api-keys" target="_blank" rel="noopener noreferrer">获取密钥 <ArrowUpRight/></a>
            </div>
            <input id="gemini-api-key" type="password" v-model="key" maxlength="512" autocomplete="new-password" spellcheck="false"
              :required="!config.configured" autocapitalize="none" :placeholder="config.configured?'留空保留已保存的密钥':'粘贴 Google AI Studio 中的密钥'" @input="keyChanged">
            <small v-if="config.problem" role="alert" class="error">{{ config.problem }}</small>
            <small v-else>密钥由服务器加密保存，保存后无法在这里查看。</small>
          </div>
          <div class="field">
            <label for="gemini-model">模型 ID</label>
            <div class="gemini-model">
              <input id="gemini-model" required v-model="model" autocomplete="off" spellcheck="false" autocapitalize="none" maxlength="110"
                placeholder="gemini-3.1-flash-lite" @input="pick=''">
              <button type="button" class="button ghost" :disabled="!canTest" @click="execute('models')">
                <RefreshCw :class="{spin:busy==='models'}"/>获取模型
              </button>
            </div>
            <select v-if="choices.length" aria-label="选择 Gemini 模型" v-model="pick" @change="model=pick">
              <option disabled value="">从列表选择模型</option>
              <option v-for="name in choices" :key="name" :value="name">{{ name }}</option>
            </select>
            <small>可手动填写模型 ID，或用当前密钥获取支持文本生成的模型。</small>
          </div>
          <div class="between gemini-probe">
            <button type="button" class="button ghost" :disabled="!canTest||!model.trim()" @click="execute('test')">
              <LoaderCircle v-if="busy==='test'" class="spin"/><Plug v-else/>{{ busy==='test'?'测试中…':'测试连接' }}
            </button>
            <button type="button" v-if="config.configured" class="error" @click="execute('remove')"><Trash2/> 移除密钥</button>
          </div>
          <p class="muted">测试会发送一条固定短句，计入调用次数。不会发送博客内容。</p>
        </section>
        <section class="panel stack">
          <h2><SlidersHorizontal/>协作偏好</h2>
          <div class="field">
            <label for="gemini-voice">写作偏好</label>
            <textarea id="gemini-voice" aria-describedby="gemini-voice-help" v-model="voice" rows="4" maxlength="1200" placeholder="例如，保留我的口头禅。写技术文章时先给结论，再用一个小例子解释。"></textarea>
            <small id="gemini-voice-help">会随每次协作发送给 Gemini。留空时尽量保留原文风格。</small>
          </div>
          <label class="toggle">暂停协作<input v-model="paused" type="checkbox" role="switch"></label>
        </section>
      </div>
      <div class="stack">
        <section class="panel stack gemini-budget">
          <div class="between"><h2>今日调用</h2><a class="subtle" target="_blank" rel="noopener noreferrer" href="https://aistudio.google.com/usage">查看用量 <ArrowUpRight/></a></div>
          <div>
            <div class="gemini-count"><strong>{{ config.usage.calls }}</strong> / {{ config.dailyLimit }} 次</div>
            <progress :max="config.dailyLimit" :value="config.usage.calls" aria-label="今日已用次数"></progress>
            <p class="muted">已完成 {{ config.usage.completed }} 次 · {{ config.usage.tokens.toLocaleString('zh-CN') }} tokens</p>
          </div>
          <div class="field">
            <label for="gemini-limit">每日调用上限</label>
            <input type="number" id="gemini-limit" aria-describedby="gemini-limit-help" v-model.number="daily" min="1" max="1000" step="1" required>
            <small id="gemini-limit-help">北京时间零点重置。失败或中止也占用次数。实际费用以 Google 账单为准。</small>
          </div>
        </section>
        <section class="panel stack gemini-privacy">
          <h2><LockKeyhole/>内容与隐私</h2>
          <p>只有你主动发送时才会调用 Gemini。写作时可选仅发送选段、全文，或不附正文。</p>
          <p>对话只在当前编辑页保留。请勿提交密码、私人留言或其他敏感信息。</p>
          <a class="subtle" href="https://ai.google.dev/gemini-api/terms" target="_blank" rel="noopener noreferrer">Google 的数据使用条款 <ArrowUpRight/></a>
        </section>
      </div>
    </fieldset>
    <footer v-if="config && (embedded||error||success)" class="gemini-feedback">
      <p v-if="error" class="error" role="alert"><CircleAlert/>{{ error }}</p>
      <p v-else-if="success" class="success" role="status"><Check/>{{ success }}</p>
      <button v-if="embedded" class="button" type="submit" :disabled="!dirty||!!busy">{{ busy==='save'?'保存中…':'保存设置' }}</button>
    </footer>
  </form>
</template>
