<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { ArrowLeft, ArrowUp, Check, ChevronLeft, ChevronRight, CircleAlert, Copy, FileText, LoaderCircle,
  Plus, RefreshCw, Settings2, Sparkles, Square, X } from '@lucide/vue'
import { api, entry, expired, refresh } from './state'
import { errorMessage } from '../http'
import { play } from '../feedback'
import { changesMatch, fields, limits, revise, size, type Caret, type Edit, type GeminiConfig, type Scope, type Suggestion, type Target } from './gemini'
import { rewrite, standalone, tasks, type Task } from './geminiTasks'
import { literals, changedLiterals } from './geminiDiff'
import { useGemini } from './useGemini'
import GeminiSettings from './GeminiSettings.vue'
import GeminiMetadata from './GeminiMetadata.vue'

const props=defineProps<Target & {selection:Caret}>()
const emit=defineEmits<{close:[];apply:[value:Edit|Suggestion]}>()
const dialog=ref<HTMLDialogElement>()
const form=ref<InstanceType<typeof GeminiSettings>>()
const content=ref<HTMLElement>()
const composer=ref<HTMLTextAreaElement>()
const config=ref<GeminiConfig>()
const loading=ref(true)
const setup=ref(false)
const request=new AbortController()
const source=props.modelValue
const original=props.post && fields(props.post)
const selection=source.slice(props.selection.start,props.selection.end)
const special=props.kind==='reply'||props.kind==='alt'
const main=['post','page','moment','about'].includes(props.kind)
const scope=ref<Scope>(selection.trim()?'selection':source.trim()?'body':'none')
const comment=ref(props.message || '')
const input=computed(()=>props.kind==='reply'?comment.value:props.kind==='alt'?'':scope.value==='selection'?selection:scope.value==='body'?source:'')
const count=computed(()=>size(input.value))
const options=tasks(props.kind)
const action=ref<Task>(special?options[0].key:scope.value==='none'?'draft':'polish')
const current=computed(()=>options.find(item=>item.key===action.value)!)
const style=ref('keep')
const tones:Record<string,string>={keep:'保留原风格',casual:'轻松自然',clear:'简洁明了',technical:'技术严谨',warm:'温和真诚',literary:'细腻生动'}
const language=ref('英文')
const mode=ref<'diff'|'original'|'edit'>('diff')
const picked=ref<Suggestion>()
const copied=ref(false)
let copyTimer:ReturnType<typeof setTimeout>
const comparison=computed(()=>!special && rewrite.includes(action.value) ? input.value.trim() : '')
const {turns,index,prompt,answer,finalText,reviewed,incoming,busy,error,history,historyCount,
  reference,contextTurns,progress,cancel,reset,generate}=useGemini(config,()=>({
  task:action.value,kind:props.kind,tone:style.value,
  scope:special?(props.kind==='reply'?'body':'none'):scope.value,
  source:input.value || undefined,
  image:props.kind==='alt'?props.image?.id:undefined,
  language:action.value==='translate'?language.value:undefined,
}),()=>comparison.value)
const ready=computed(()=>config.value?.configured && !config.value.problem && !config.value.paused)
const sections=computed(()=>answer.value?.sections || [])
const compareText=computed(()=>!!sections.value.length)
const skipped=computed(()=>answer.value.skipped)
const details=computed(()=>literals(comparison.value))
const warnings=computed(()=>compareText.value && finalText.value.trim()
  ?changedLiterals(details.value,finalText.value.trim()):[])
const changed=computed(()=>sections.value.filter(s=>'added' in s).length)
const allSkipped=computed(()=>changed.value===skipped.value.size)
const edited=computed(()=>answer.value?.manual!==undefined)
const usedFields=computed(()=>picked.value?Object.keys(picked.value.after).length:0)
const exhausted=computed(()=>!!config.value && config.value.usage.calls>=config.value.dailyLimit)
const missingSource=computed(()=>action.value!=='alt' && !input.value.trim() && !standalone.includes(action.value))
const needsPrompt=computed(()=>action.value==='chat' || (!input.value.trim() && action.value!=='alt'))
const canSend=computed(()=>ready.value && !expired.value && !busy.value && !exhausted.value && !missingSource.value &&
  (!needsPrompt.value || !!prompt.value.trim()) && (action.value!=='translate' || language.value.trim().length>0))
const replacement=computed(()=>special || !main || (rewrite.includes(action.value) && scope.value!=='none'))
const primary=computed(()=>
  props.kind==='alt'?'填入替代文字':props.kind==='reply'?'填入回复':!source&&main?'填入正文':
  replacement.value?(scope.value==='selection'?'替换选段':main?'替换全文':'填入字段'):
  action.value==='continue' && scope.value==='body'?'追加到末尾':'插入光标处')
const primaryMethod=computed(()=>replacement.value?'replace':action.value==='continue' && scope.value==='body'?'append':'insert')
const range=computed(()=>(special || scope.value==='body' || (!main && scope.value==='none'))
  ?{start:0,end:source.length}:props.selection)
const disabled=computed(()=>busy.value || props.disabled || !finalText.value.trim() ||
  (compareText.value && finalText.value.trim()===comparison.value))
const status=computed(()=>config.value?.problem?'密钥需要重新配置':config.value?.paused?'协作已暂停':'先连接 Google AI Studio')
const handoff=computed(()=>action.value==='outline'?'按大纲起草':
  action.value==='review'?'按建议润色':action.value==='chat'?'据此起草':'')
const attachment=ref(false)

const placeholder=computed(()=>answer.value?'继续追问，或告诉 Gemini 还想改哪里…':({
  chat:'想和 Gemini 讨论什么？',draft:'想写些什么？描述主题、读者和想保留的细节…',
  outline:'给出文章主题，或告诉我想从哪个角度切入…',
  reply:'补充你想回应的重点（可选）',alt:'指定要强调的画面细节（可选）',
  publish:'补充想突出的主题与关键词（可选）',
} as Partial<Record<Task,string>>)[action.value] || '补充要求（可选），例如保留第一人称，减少形容词…')

async function load() {
  loading.value=true
  error.value=''
  try {
    if (expired.value && !await refresh()) return
    config.value=await api<GeminiConfig>('gemini',undefined,request.signal)
    setup.value=!ready.value
  } catch(e) { error.value=errorMessage(e) }
  finally { loading.value=false }
}
async function resume() {
  try {
    if (!await refresh()) return
    if (!config.value) await load()
    else error.value=''
  } catch(e) { error.value=errorMessage(e) }
}
function saved(value:GeminiConfig) {
  config.value=value
  if (ready.value) {
    setup.value=false
    error.value=''
  }
}
function settings() {
  if (setup.value && form.value && !form.value.canClose()) return
  setup.value=!setup.value
  error.value=''
}
function close() {
  if (form.value && !form.value.canClose()) return
  cancel()
  dialog.value?.close()
  emit('close')
}
function changeTask(next:Task) {
  if (action.value===next || busy.value) return
  action.value=next
}
async function carryOver() {
  const from=action.value
  const name=current.value.name
  const material=finalText.value.trim()
  if (!material || busy.value) return
  if (size(material)>30000) {
    error.value='内容超过 3 万字，请缩短后再继续。'
    return
  }
  changeTask(from==='review'?'polish':'draft')
  await nextTick()
  reference.value={prompt:name,answer:material}
  history.value=true
  prompt.value=from==='review'?'请结合上面的审稿意见修改原稿，保留原意和语气。':
    from==='outline'?'请根据上面的大纲写一篇完整的初稿。':'请根据刚才的讨论起草一份正文。'
  composer.value?.focus()
}
function chooseScope(value:Scope) {
  if (scope.value===value) return
  scope.value=value
  if (value==='none' && !standalone.includes(action.value)) action.value='chat'
}
function startOver() {
  reset()
  prompt.value=''
  attachment.value=false
  nextTick(()=>composer.value?.focus())
}
function chooseMode(value:typeof mode.value) {
  mode.value=value
}
function toggle(i:number) {
  if (skipped.value.has(i)) skipped.value.delete(i)
  else skipped.value.add(i)
}
function toggleAll() {
  answer.value.skipped=allSkipped.value ? new Set() : new Set(sections.value.flatMap((s,i)=>'added' in s?[i]:[]))
}
async function copy() {
  try {
    await navigator.clipboard.writeText(finalText.value)
    copied.value=true
    clearTimeout(copyTimer)
    copyTimer=setTimeout(()=>{copied.value=false},1800)
  } catch {error.value='无法读取剪贴板权限，请选中结果手动复制。'}
}
function apply(method:'replace'|'append'|'insert') {
  if (disabled.value) return
  if (props.modelValue!==source) {
    error.value='原文已改变，请复制建议并重新打开协作。'
    return
  }
  const target=method==='insert'?props.selection:range.value
  const suggestion=finalText.value.trim()
  const singleLine=props.kind==='alt' || props.kind==='tagline'
  const change=revise(source,target,singleLine?suggestion.replace(/\n+/g,' '):suggestion,method)
  if (change.after.length>limits[props.kind]) {
    error.value='填入后超过此处 '+limits[props.kind].toLocaleString('zh-CN')+' 字的限制，请精简建议后再试。'
    chooseMode('edit')
    return
  }
  emit('apply',change)
}
function applyMetadata() {
  if (!props.post || !picked.value || !usedFields.value || busy.value || props.disabled) return
  if (props.modelValue!==source || !changesMatch(props.post,picked.value.before)) {
    error.value='文章已有改动，请重新生成发布建议。'
    return
  }
  emit('apply',picked.value)
}
function sendKey(e:KeyboardEvent) {
  if (!e.isComposing && e.key==='Enter' && (e.ctrlKey||e.metaKey) && canSend.value) {
    e.preventDefault()
    void generate()
  }
}
watch([scope,action],()=>{reset();attachment.value=false;if (content.value) content.value.scrollTop=0})
watch(busy,value=>{if (value) attachment.value=false})
watch(answer,value=>{
  copied.value=false
  picked.value=undefined
  mode.value=compareText.value && !edited.value?'diff':'edit'
  if (value) void play('shimmer')
  nextTick(()=>{if (content.value) content.value.scrollTop=action.value==='chat'?content.value.scrollHeight:0})
})
onMounted(()=>{
  dialog.value?.showModal()
  void load()
})
onBeforeUnmount(()=>{request.abort();clearTimeout(copyTimer);dialog.value?.close()})
</script>

<template>
  <dialog ref="dialog" class="gemini-dialog" aria-labelledby="gemini-heading" @cancel.prevent="close">
    <div class="gemini-frame">
      <header class="gemini-heading between">
        <h2 id="gemini-heading"><Sparkles/>{{ setup?'Gemini 设置':'Gemini 协作' }}</h2>
        <span v-if="!setup && config" class="gemini-model-name" :title="config.model">{{ config.model }}</span>
        <div class="actions">
          <button v-if="!setup && turns.length" type="button" class="icon-btn" :disabled="busy" title="新对话" aria-label="新对话" @click="startOver"><Plus/></button>
          <button v-if="ready" type="button" class="icon-btn" :disabled="busy" :title="setup?'返回协作':'Gemini 设置'" :aria-label="setup?'返回协作':'Gemini 设置'" @click="settings"><ArrowLeft v-if="setup"/><Settings2 v-else/></button>
          <button type="button" class="icon-btn" aria-label="关闭协作" title="关闭协作" @click="close"><X/></button>
        </div>
      </header>
      <section v-if="expired" class="session-warning" role="alert">
        请在<a :href="entry" target="_blank" rel="noreferrer">新窗口登录</a>，然后
        <button type="button" @click="resume">恢复当前会话</button>。
      </section>
      <div v-if="loading" class="no-items"><LoaderCircle class="spin"/>正在读取设置…</div>
      <div v-else-if="!config" class="no-items"><p class="error" role="alert">{{ error }}</p><button class="button ghost" @click="load">重新加载</button></div>
      <section v-else-if="setup" class="gemini-preferences">
        <p v-if="!ready" class="gemini-onboard">{{ status }}。设置好就可以在这里继续写作。</p>
        <GeminiSettings embedded :initial="config" @saved="saved" @usage="config.usage=$event" ref="form"/>
      </section>
      <div v-else class="gemini-work" :class="{single:special}">
        <nav class="gemini-rail" v-if="!special" aria-label="协作任务">
          <button v-for="task in options" :key="task.key" type="button" :aria-pressed="action===task.key" :disabled="busy"
            @click="changeTask(task.key)"><component :is="task.icon"/>{{ task.name }}</button>
        </nav>
        <section class="gemini-paper">
          <div class="gemini-selectors">
            <select v-if="!special" class="gemini-task-picker" aria-label="协作任务" :value="action" :disabled="busy"
              @change="changeTask(($event.target as HTMLSelectElement).value as Task)">
              <option v-for="task in options" :key="task.key" :value="task.key">{{ task.name }}</option>
            </select>
            <label v-if="!special" class="gemini-scope"><FileText/>
              <select aria-label="发送范围" :value="scope" :disabled="busy" @change="chooseScope(($event.target as HTMLSelectElement).value as Scope)">
                <option v-if="selection.trim()" value="selection">仅选段 · {{ size(selection) }} 字</option>
                <option v-if="source.trim()" value="body">全文 · {{ size(source) }} 字</option>
                <option value="none">不附正文</option>
              </select>
            </label>
            <strong v-else>{{ current.name }}</strong>
            <select v-if="action!=='alt'" aria-label="写作语气" v-model="style" :disabled="busy">
              <option v-for="(title,name) in tones" :key="name" :value="name">{{ title }}</option>
            </select>
            <input v-if="action==='translate'" aria-label="目标语言" v-model="language" :disabled="busy" maxlength="40" placeholder="目标语言" list="gemini-language">
            <datalist id="gemini-language"><option v-for="lang in ['英文','简体中文','繁体中文','日文','韩文','法文','德文']" :key="lang" :value="lang"/></datalist>
          </div>

          <div class="gemini-content" tabindex="0" ref="content" aria-label="协作内容" role="region">
            <div v-if="busy" class="gemini-progress" ref="progress">
              <p role="status"><LoaderCircle class="spin"/>{{ incoming?'正在生成…':'正在等待 Gemini…' }}</p>
              <div class="gemini-text">{{ incoming }}</div>
            </div>
            <template v-else-if="!answer">
              <h3 v-if="!special">{{ current.name }}</h3>
              <p class="gemini-hint">{{ current.hint }}</p>
              <details class="gemini-reference" v-if="reference && history">
                <summary>已附上{{ reference.prompt }}结果 · {{ size(reference.answer) }} 字</summary>
                <div class="gemini-text">{{ reference.answer }}</div>
              </details>
              <label v-if="kind==='reply'" class="field">将发送的留言
                <textarea rows="5" v-model="comment" maxlength="3000"></textarea>
              </label>
              <img v-else-if="kind==='alt'&&image" class="gemini-picture" :src="image.path" alt="待描述图片">
              <div v-else-if="input" class="gemini-source">
                <strong>{{ scope==='selection'?'选中的原文':'原文' }}</strong>
                <div class="gemini-text">{{ input }}</div>
              </div>
              <p v-else-if="missingSource" class="gemini-hint">选择一段原文，或切换到「起草」或「自由对话」。</p>
              <div v-else-if="!reference" class="gemini-inspiration">
                <button v-if="original?.title" type="button" @click="prompt='请以《'+original.title+'》为题';composer?.focus()">以文章标题为主题<ChevronRight/></button>
                <button v-for="example in ['帮我整理这篇博客的思路','从读者的角度问我三个问题','给我三个不同的开头']" :key="example"
                  type="button" @click="prompt=example; composer?.focus()">{{ example }}<ChevronRight/></button>
              </div>
            </template>
            <template v-else>
              <div class="gemini-result-head between">
                <div class="segmented" v-if="compareText">
                  <button type="button" :aria-pressed="mode==='diff'" @click="chooseMode('diff')">改动对照</button>
                  <button type="button" :aria-pressed="mode==='original'" @click="chooseMode('original')">原文</button>
                  <button type="button" :aria-pressed="mode==='edit'" @click="chooseMode('edit')">编辑结果</button>
                </div>
                <strong v-else>{{ current.name }}{{ action==='publish'?'':'结果' }}</strong>
                <div class="gemini-version" v-if="turns.length>1">
                  <button type="button" :disabled="index<=0" class="icon-btn" aria-label="上一版" @click="index--"><ChevronLeft/></button>
                  {{ index+1 }} / {{ turns.length }}
                  <button type="button" :disabled="index>=turns.length-1" class="icon-btn" aria-label="下一版" @click="index++"><ChevronRight/></button>
                </div>
              </div>
              <div v-if="action==='chat' && index>0" class="gemini-conversation">
                <article v-for="(turn,i) in turns.slice(0,index)" :key="i">
                  <p class="gemini-question">{{ turn.prompt }}</p><div class="gemini-text">{{ reviewed(turn) }}</div>
                </article>
              </div>
              <p v-if="answer.prompt" class="gemini-question">{{ answer.prompt }}</p>
              <details v-if="warnings.length" class="gemini-check">
                <summary>请核对{{ warnings.map(item=>item.kind).join('、') }}的变化</summary>
                <p>每类列出第一处不同，完整修改请看对照。</p>
                <p v-for="item in warnings" :key="item.kind"><strong>{{ item.kind }}</strong>
                  <del>{{ item.before ?? '无' }}</del> → <ins>{{ item.after ?? '无' }}</ins></p>
              </details>
              <GeminiMetadata v-if="answer.metadata && original" :key="index" :original="original" :result="answer.metadata" @change="picked=$event"/>
              <template v-else-if="mode==='diff'">
                <p class="muted" v-if="edited">以下展示最初建议，填入时将使用你编辑后的文字。
                  <button class="subtle" type="button" @click="answer.manual=undefined">还原建议</button>
                </p>
                <div class="gemini-review-line" v-else-if="changed">
                  <p class="muted">已采用 {{ changed-skipped.size }}/{{ changed }} 处改动，点击高亮处切换。</p>
                  <button type="button" class="subtle" @click="toggleAll">{{ allSkipped?'全部采用':'全部保留原文' }}</button>
                </div>
                <p class="muted" v-else>这一版和原文相同。</p>
                <div class="gemini-text gemini-diff"><template v-for="(section,i) in sections" :key="i"><template v-if="'common' in section">{{ section.common }}</template><button
                  v-else type="button" :disabled="edited" :aria-pressed="!skipped.has(i)" :class="{skipped:skipped.has(i)}"
                  :title="skipped.has(i)?'采用此处修改':'保留此处原文'" @click="toggle(i)"
                  :aria-label="(skipped.has(i)?'采用建议':'保留原文')+' '+(section.removed||'空白')+' → '+(section.added||'空白')"><del v-if="section.removed">{{ section.removed }}</del><ins v-if="section.added">{{ section.added }}</ins></button></template></div>
                <div class="gemini-applied" v-if="changed"><strong>修改后</strong><div class="gemini-text">{{ finalText }}</div></div>
              </template>
              <div v-else-if="mode==='original'" class="gemini-text">{{ input }}</div>
              <textarea v-else class="gemini-text gemini-edit" aria-label="编辑生成结果" v-model="finalText" rows="8"></textarea>
            </template>
          </div>

          <div v-if="answer && !busy" class="gemini-accept">
            <button type="button" title="重新生成" aria-label="重新生成" class="icon-btn" :disabled="exhausted||expired" @click="generate(true)"><RefreshCw/></button>
            <button type="button" v-if="!answer.metadata" class="icon-btn" :aria-label="copied?'已复制':'复制结果'" title="复制结果" @click="copy"><Check v-if="copied"/><Copy v-else/></button>
            <small>{{ answer.tokens?answer.tokens.toLocaleString('zh-CN')+' tokens':'' }}</small>
            <template v-if="answer.metadata">
              <button type="button" class="button" :disabled="!usedFields || props.disabled" @click="applyMetadata">填入所选 {{ usedFields }} 项</button>
            </template>
            <template v-else>
              <button type="button" v-if="handoff" class="subtle" :disabled="disabled" @click="carryOver">{{ handoff }}</button>
              <button type="button" v-if="main && source && primaryMethod!=='append'" class="subtle" :disabled="disabled" @click="apply('append')">追加到末尾</button>
              <button type="button" class="button" :disabled="disabled" @click="apply(primaryMethod)"><Check/>{{ primary }}</button>
            </template>
          </div>
          <div class="gemini-compose">
            <p v-if="error || exhausted" class="error" role="alert"><CircleAlert/>{{ error || '已达到本站每日上限，请在设置中查看用量。' }}
              <button v-if="!expired" type="button" class="subtle" :disabled="busy" @click="load">刷新设置</button>
            </p>
            <div v-if="attachment" class="gemini-payload">
              <div class="between">
                <strong>发给 Google 的内容</strong>
                <button type="button" class="icon-btn" aria-label="关闭发送预览" @click="attachment=false"><X/></button>
              </div>
              <p>任务 · {{ current.name }}{{ action==='translate'?'为'+language:'' }}{{ kind==='alt'?'':' · '+tones[style] }}</p>
              <p v-if="config.voice">写作偏好 · {{ config.voice }}</p>
              <p v-if="input">参考文本 · {{ input }}</p>
              <img v-if="kind==='alt'&&image" :src="image.path" alt="所选图片，将发送缩略图">
              <div v-for="(turn,i) in contextTurns" :key="i">
                <p>上文 · {{ turn.prompt }}</p><p>{{ turn.answer }}</p>
              </div>
              <p v-if="prompt.trim()">本轮要求 · {{ prompt }}</p>
            </div>
            <div class="gemini-prompt">
              <textarea ref="composer" aria-label="写作要求" v-model="prompt" :placeholder="placeholder" rows="2" maxlength="3000"
                :disabled="busy" @keydown="sendKey"></textarea>
              <button type="button" v-if="busy" class="gemini-send" aria-label="停止生成" title="停止生成" @click="cancel"><Square/></button>
              <button type="button" v-else class="gemini-send" aria-label="发送给 Gemini" title="发送给 Gemini · Ctrl 或 ⌘ + Enter" :disabled="!canSend" @click="generate()"><ArrowUp/></button>
            </div>
            <div class="gemini-disclosure">
              <label v-if="historyCount"><input type="checkbox" v-model="history" :disabled="busy">附带最近 {{ historyCount }} 轮对话</label>
              <span v-else>{{ kind==='alt'?'将发送图片缩略图':kind==='reply'?'不附昵称和网址字段':count?'将发送 '+count+' 字原文':'不附正文' }}{{ config.voice?' · 含写作偏好':'' }}</span>
              <button type="button" :disabled="busy" :aria-expanded="attachment" @click="attachment=!attachment">{{ attachment?'收起预览':'查看发送内容' }}</button>
              <span>发送至 Google · 关闭即清空对话</span>
            </div>
          </div>
        </section>
      </div>
    </div>
  </dialog>
</template>
