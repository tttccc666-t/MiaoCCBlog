<script setup lang="ts">
import { ref, computed, nextTick, onMounted, onUnmounted, watch, defineAsyncComponent } from 'vue'
import { ExternalLink, LogOut, X, CheckCircle, AlertCircle, Menu, UserRound, Search, ChevronsLeft, ChevronsRight } from '@lucide/vue'
import { state, api, notice, canLeave, report, expired, refresh, entry, syncBookmark } from './state'
import { sections } from './navigation'
import { play } from '../feedback'
import Feedback from '../components/Feedback.vue'
import Gate from './Gate.vue'
import Account from './Account.vue'
import ManagePosts from './ManagePosts.vue'
import Editor from './Editor.vue'
import Settings from './Settings.vue'
import Links from './Links.vue'
import Messages from './Messages.vue'
import Dashboard from './Dashboard.vue'
import EntryManager from './EntryManager.vue'
import MediaManager from './MediaManager.vue'
import CommandMenu from './CommandMenu.vue'

const SeriesManager=defineAsyncComponent(()=>import('./SeriesManager.vue'))
const panels = {images: MediaManager, messages: Messages, settings: Settings, links: Links, account: Account,
  files:defineAsyncComponent(()=>import('./FileManager.vue')),
  traffic:defineAsyncComponent(()=>import('./Traffic.vue')),
  gemini:defineAsyncComponent(()=>import('./GeminiSettings.vue'))}
const ready = computed(() => state.authenticated && !state.mustChange)
const route = ref(location.hash.slice(1) || 'overview')
// Only actual navigation starts a new editor. Assigning a saved ID with
// replaceState must keep the textarea, selection and undo history alive.
const entryRoute=ref(route.value)
const editor = computed(() => route.value.match(/^(new|edit\/(\d+))(?:\/recover\/([a-f0-9]{32})|\/series\/([1-9]\d*))?$/))
const current = computed(() => sections.find(tab=>tab.key===(editor.value?'posts':route.value.split('/')[0])) || sections[0])
const target = computed(()=>route.value.split('/')[1])
const smallScreen=matchMedia('(max-width:1100px)')
const mobile=ref(smallScreen.matches)
const drawer=ref(false)
const compressed=ref(false)
try { compressed.value=localStorage.getItem('miaocc-rail')==='compact' } catch { /* full sidebar */ }
const compact=computed(()=>!mobile.value && compressed.value)
const shortcut=/Mac|iPhone|iPad/.test(navigator.platform)?'⌘ K':'Ctrl K'
const menu=ref<HTMLButtonElement>()
const sidebar=ref<HTMLElement>()
const feedback=ref<InstanceType<typeof Feedback>>()
const commands=ref<InstanceType<typeof CommandMenu>>()
const main=ref<HTMLElement>()
watch(()=>state.bookmark,syncBookmark,{immediate:true})
watch([ready,current,editor],()=>{
  const title=ready.value ? (editor.value ? (editor.value[2]?'编辑文章':'写文章'):current.value.name):'管理中心'
  document.title=title+' · '+state.siteName
},{immediate:true})
watch(drawer, async open=>{
  await nextTick()
  if (open) sidebar.value?.querySelector<HTMLElement>('[aria-current]')?.focus()
  else if (mobile.value && !document.querySelector('dialog[open]')) menu.value?.focus()
})
function collapse() {
  if (mobile.value) drawer.value=false
  else {
    compressed.value=!compressed.value
    try {localStorage.setItem('miaocc-rail',compressed.value?'compact':'full')} catch { /* current tab */ }
  }
  void play('snap')
}
function resize() {
  mobile.value=smallScreen.matches
  drawer.value=false
}
function openSearch() {
  drawer.value=false
  commands.value?.open()
}
function navigate() {
  drawer.value = false
  const next = location.hash.slice(1) || 'overview'
  if (next === route.value) return
  if (!canLeave()) {
    history.replaceState(null, '', '#' + route.value)
    return
  }
  route.value = next
  entryRoute.value=next
  window.scrollTo(0,0)
  void play('tap')
  nextTick(()=>main.value?.focus({preventScroll:true}))
}
function recovered() {
  route.value = route.value.replace(/\/recover\/[a-f0-9]{32}$/,'')
  history.replaceState(null, '', '#' + route.value)
}
function created(id:number,base='edit') {
  route.value = base+'/' + id
  history.replaceState(null, '', '#' + route.value)
}
async function logout() {
  if (!canLeave()) return
  try {
    await api('logout', {})
    state.authenticated = false
    await nextTick()
    location.replace(entry)
  } catch (e) { report(e) }
}
function keyboard(e:KeyboardEvent) {
  if (!ready.value || e.isComposing || document.querySelector('dialog[open]')) return
  if (e.key.toLowerCase()==='k' && (e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey) {
    e.preventDefault()
    openSearch()
  } else if (drawer.value) {
    if (e.key==='Escape') drawer.value=false
    if (e.key!=='Tab') return
    const targets=sidebar.value?.querySelectorAll<HTMLElement>('a[href],button')
    if (!targets?.length) return
    const first=targets[0],last=targets[targets.length-1]
    if (e.shiftKey && document.activeElement===first) {e.preventDefault();last.focus()}
    else if (!e.shiftKey && document.activeElement===last) {e.preventDefault();first.focus()}
  }
}
onMounted(() => {
  window.addEventListener('hashchange',navigate)
  window.addEventListener('keydown',keyboard)
  smallScreen.addEventListener('change',resize)
})
onUnmounted(() => {
  window.removeEventListener('hashchange',navigate)
  window.removeEventListener('keydown',keyboard)
  smallScreen.removeEventListener('change',resize)
})
</script>
<template>
  <Gate v-if="!ready" @logout="logout"/>
  <div class="workspace" v-else :class="{compact}">
    <div class="small-top" :inert="drawer">
      <button class="icon-btn" ref="menu" @click="drawer = true" aria-label="管理菜单" :aria-expanded="drawer" aria-controls="studio-nav"><Menu/></button>
      <strong>{{ state.siteName }}</strong>
      <button class="icon-btn" aria-label="搜索管理中心" aria-haspopup="dialog" @click="openSearch"><Search/></button>
    </div>
    <div v-if="drawer" class="veil" @click="drawer=false"></div>
    <aside aria-label="管理侧栏" id="studio-nav" ref="sidebar" class="sidebar" :class="{open:drawer}" :inert="mobile&&!drawer">
      <div class="rail-top">
        <a class="studio-logo" href="#overview" @click="drawer=false" :aria-label="state.siteName">
          <img :src="state.logo" alt="" width="46" height="46">
          <span>{{ state.siteName }}</span>
        </a>
        <button class="icon-btn fold" :aria-label="mobile?'关闭菜单':compact?'展开侧栏':'收起侧栏'" @click="collapse">
          <X v-if="mobile"/><ChevronsRight v-else-if="compact"/><ChevronsLeft v-else/>
        </button>
      </div>
      <button type="button" class="rail-search" :aria-label="'搜索 '+shortcut+' · 管理中心'" :title="'搜索管理中心 · '+shortcut" aria-haspopup="dialog" @click="openSearch">
        <Search/><span>搜索</span><kbd>{{ shortcut }}</kbd>
      </button>
      <nav @click="drawer=false" aria-label="管理中心">
        <template v-for="tab in sections" :key="tab.key">
          <p v-if="'group' in tab">{{ tab.group }}</p>
          <a :href="'#'+tab.key" :aria-current="current.key === tab.key?'page':undefined" :aria-label="tab.key==='messages' && state.pending?tab.name+' '+state.pending+' 条待审核':tab.name" :title="compact?tab.name:undefined">
            <component :is="tab.icon"/><span>{{ tab.name }}</span>
            <span v-if="tab.key==='messages' && state.pending" class="counter">{{ state.pending }}</span>
          </a>
        </template>
      </nav>
      <div class="side-bottom" @click="drawer=false">
        <a href="/" target="_blank" rel="noreferrer" aria-label="查看站点" title="查看站点"><ExternalLink/><span>查看站点</span></a>
        <hr>
        <a href="#account" :title="state.config.author" :aria-label="state.config.author"><UserRound/><span>{{ state.config.author }}</span></a>
        <button @click="logout" title="退出登录" aria-label="退出登录"><LogOut/><span>退出登录</span></button>
      </div>
    </aside>
    <main class="desk" tabindex="-1" ref="main" :inert="drawer">
      <section class="session-warning" role="alert" v-if="expired">
        登录已过期或发生变化。请在<a :href="entry" target="_blank" rel="noreferrer">新窗口登录</a>，然后
        <button @click="refresh().catch(report)">恢复当前会话</button>。
      </section>
      <Editor v-if="editor" @created="created" @recovered="recovered" :id="Number(editor[2]) || undefined" :recover="editor[3]" :initial-series="Number(editor[4]) || undefined"/>
      <ManagePosts v-else-if="current.key==='posts'" :initial-filter="target"/>
      <SeriesManager v-else-if="current.key==='series'" :key="route" :target="target" @created="created($event,'series')"/>
      <EntryManager v-else-if="current.key==='moments' || current.key==='pages'" :key="entryRoute" :kind="current.key==='moments'?'moment':'page'" :target="target"
        :recover="route.match(/\/recover\/([a-f0-9]{32})$/)?.[1]" @recovered="recovered" @created="created($event,current.key)"/>
      <Dashboard v-else-if="current.key==='overview'" @sound="feedback?.open()"/>
      <component v-else :is="panels[current.key]" :key="route"/>
    </main>
    <CommandMenu ref="commands" @sound="feedback?.open()"/>
    <Feedback ref="feedback" hidden-button/>
  </div>
  <div v-if="notice.text" role="status" class="toast" :class="{failure:notice.error}">
    <AlertCircle v-if="notice.error"/><CheckCircle v-else/>{{ notice.text }}
    <button class="icon-btn" aria-label="关闭提示" @click="notice.text=''"><X/></button>
  </div>
</template>
