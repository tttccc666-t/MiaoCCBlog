<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { LayoutDashboard, Send, PanelsTopLeft, Images, FileText, Link2, Settings2, MessagesSquare, ShieldCheck, ExternalLink, LogOut, X, CheckCircle, AlertCircle, Menu } from '@lucide/vue'
import { state, api, notice, canLeave, report, expired, refresh, entry } from './state'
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

const tabs = [
  {key:'overview', name:'站点总览', icon: LayoutDashboard, panel: Dashboard},
  {key:'posts', name:'文章管理', icon: FileText, panel: ManagePosts},
  {key:'moments', name:'说说管理', icon: Send, panel: EntryManager, kind:'moment' as const},
  {key:'pages', name:'独立页面', icon: PanelsTopLeft, panel: EntryManager, kind:'page' as const},
  {key:'images', name:'图片库', icon: Images, panel: MediaManager},
  {key:'messages', name:'评论与留言', icon: MessagesSquare, panel: Messages},
  {key:'settings', name:'站点设置', icon: Settings2, panel: Settings},
  {key:'links', name:'个人链接', icon: Link2, panel: Links},
  {key:'account', name:'账户安全', icon: ShieldCheck, panel: Account},
]
const drawer = ref(false)
const route = ref(location.hash.slice(1) || 'overview')
const editor = computed(() => route.value.match(/^(new|edit\/(\d+))(?:\/recover\/([a-f0-9]{32}))?$/))
const current = computed(() => tabs.find(tab => (editor.value?'posts':route.value) === tab.key) || tabs[0])
const ready = computed(() => state.authenticated && !state.mustChange)
function navigate() {
  drawer.value = false
  const next = location.hash.slice(1) || 'overview'
  if (next === route.value) return
  if (!canLeave()) {
    history.replaceState(null, '', '#' + route.value)
    return
  }
  route.value = next
  window.scrollTo(0,0)
}
function recovered() {
  if (!editor.value) return
  route.value = editor.value[1]
  history.replaceState(null, '', '#' + route.value)
}
function created(id:number) {
  route.value = 'edit/' + id
  history.replaceState(null, '', '#' + route.value)
}
async function logout() {
  if (!canLeave()) return
  try {
    await api('logout', {})
    state.authenticated = false
    location.replace(entry)
  } catch (e) { report(e) }
}
function close(event: KeyboardEvent) {
  if (event.key === 'Escape') drawer.value = false
}
onMounted(() => {
  window.addEventListener('hashchange',navigate)
  window.addEventListener('keydown',close)
})
onUnmounted(() => {
  window.removeEventListener('hashchange',navigate)
  window.removeEventListener('keydown',close)
})
</script>
<template>
  <Gate v-if="!ready" @logout="logout"/>
  <div class="workspace" v-else>
    <div class="small-top">
      <button class="icon-btn" @click="drawer = true" aria-label="管理菜单" :aria-expanded="drawer"><Menu/></button>
      <strong>{{ state.siteName }}</strong>
      <a class="icon-btn" href="/" target="_blank" rel="noreferrer" aria-label="查看站点"><ExternalLink/></a>
    </div>
    <button v-if="drawer" class="veil" aria-label="关闭菜单" @click="drawer = false"></button>
    <aside aria-label="管理侧栏" class="sidebar" :class="{open:drawer}">
      <a class="studio-logo" href="#overview" @click="drawer = false">
        <img :src="state.logo" alt="" width="54">
        <span>{{ state.siteName }}<small>by {{ state.config.author }}</small></span>
      </a>
      <nav @click="drawer = false">
        <a v-for="tab in tabs" :key="tab.key" :href="'#' + tab.key" :aria-current="current.key === tab.key ? 'page':undefined">
          <component :is="tab.icon"/>{{ tab.name }}
          <span v-if="tab.key==='messages' && state.pending" class="counter">{{ state.pending }}</span>
        </a>
      </nav>
      <div class="side-bottom">
        <a href="/" target="_blank" rel="noreferrer"><ExternalLink/>查看站点</a>
        <button @click="logout"><LogOut/>退出登录</button>
      </div>
    </aside>
    <main class="desk">
      <section class="session-warning" role="alert" v-if="expired">
        登录已过期或发生变化。请在<a :href="entry" target="_blank" rel="noreferrer">新窗口登录</a>，然后
        <button @click="refresh().catch(report)">恢复当前会话</button>。
      </section>
      <Editor v-if="editor" @created="created" @recovered="recovered" :id="Number(editor[2]) || undefined" :recover="editor[3]"/>
      <EntryManager v-else-if="current.kind" :key="current.key" :kind="current.kind"/>
      <component :is="current.panel" v-else/>
    </main>
  </div>
  <div v-if="notice.text" role="status" class="toast" :class="{failure:notice.error}">
    <AlertCircle v-if="notice.error"/><CheckCircle v-else/>{{ notice.text }}
    <button class="icon-btn" aria-label="关闭提示" @click="notice.text=''"><X/></button>
  </div>
</template>
