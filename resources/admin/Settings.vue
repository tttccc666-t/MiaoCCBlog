<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api, state, useChanges, report, notify, localDate, dateText, type Settings } from './state'
import ImageField from './ImageField.vue'
import GeminiButton from './GeminiButton.vue'

const config = ref({...state.config})
onMounted(()=>{
  if (location.hash==='#settings/traffic') document.getElementById('visit-settings')?.scrollIntoView({block:'center'})
})
const tagline = ref<HTMLInputElement>()
const description = ref<HTMLTextAreaElement>()
const about = ref<HTMLTextAreaElement>()
const notice = ref<HTMLTextAreaElement>()
const until = ref(config.value.noticeUntil ? dateText(config.value.noticeUntil).replace(' ','T') : '')
const snapshot = ref(JSON.stringify(config.value))
const busy = ref(false)
const uploads = ref(0)
function count(active:boolean) { uploads.value += active ? 1 : -1 }
useChanges(() => uploads.value > 0 || until.value !== (config.value.noticeUntil ? dateText(config.value.noticeUntil).replace(' ','T') : '') || JSON.stringify(config.value) !== snapshot.value)
async function save() {
  if (busy.value || uploads.value) return
  busy.value = true
  try {
    const next = await api<Settings>('settings',{...config.value, noticeUntil:localDate(until.value),original:JSON.parse(snapshot.value)})
    config.value = {...next}
    until.value = next.noticeUntil ? dateText(next.noticeUntil).replace(' ','T') : ''
    snapshot.value = JSON.stringify(next)
    state.config = next
    state.siteName = next.name
    state.logo = next.logo || state.art.logo
    document.title = '管理中心 · ' + next.name
    notify('站点设置已保存')
  } catch (e) { report(e) }
  finally { busy.value = false }
}
</script>
<template>
  <form @submit.prevent="save">
    <header class="desk-top"><h1>站点设置</h1><button class="button" :disabled="busy||!!uploads">保存设置</button></header>
    <fieldset :disabled="busy" class="desk-body settings-grid">
      <div class="stack">
        <section class="panel stack">
          <h2>基本信息</h2>
          <div class="field-pair">
            <label class="field">站点名称<input v-model="config.name" maxlength="24" required></label>
            <label class="field">显示名称<input v-model="config.author" maxlength="32" required></label>
          </div>
          <div class="field">
            <div class="between"><label for="tagline">首页签名</label><GeminiButton kind="tagline" :editor="tagline" v-model="config.tagline" :disabled="busy"/></div>
            <input id="tagline" ref="tagline" v-model="config.tagline" maxlength="80">
          </div>
          <div class="field">
            <div class="between"><label for="description">站点描述</label><GeminiButton kind="description" :editor="description" v-model="config.description" :disabled="busy"/></div>
            <textarea id="description" ref="description" v-model="config.description" maxlength="200" rows="3" placeholder="用于搜索结果和分享卡片"></textarea>
          </div>
          <div class="field">
            <div class="between"><label for="about">关于我 · Markdown</label><GeminiButton kind="about" :editor="about" v-model="config.about" :disabled="busy"/></div>
            <textarea id="about" ref="about" v-model="config.about" maxlength="20000" rows="8"></textarea>
          </div>
          <label class="field">页脚附言<input v-model="config.footer" maxlength="120" placeholder="在版权信息之后显示"></label>
        </section>
        <section class="panel stack">
          <h2>首页公告</h2>
          <div class="field">
            <div class="between"><label for="notice">公告内容</label><GeminiButton kind="notice" :editor="notice" v-model="config.notice" :disabled="busy"/></div>
            <textarea id="notice" ref="notice" v-model="config.notice" maxlength="180" rows="2" placeholder="留空关闭公告"></textarea>
          </div>
          <label class="field">详情链接（可选）<input v-model.trim="config.noticeLink" type="url" placeholder="https://" maxlength="1000"></label>
          <label class="field">截止时间（北京时间）<input v-model="until" type="datetime-local"><small>留空则长期展示。读者可以关闭公告，内容更新后会再次显示。</small></label>
        </section>
        <section class="panel stack">
          <h2>首页内容</h2>
          <label class="field">每页动态数<input v-model.number="config.perPage" type="number" min="1" max="30" required></label>
          <label class="toggle">在文章间显示说说<input type="checkbox" role="switch" v-model="config.homeMoments"></label>
          <label class="toggle">展示独立页面和链接卡片<input type="checkbox" role="switch" v-model="config.homePages"></label>
          <label class="toggle">展示专栏<input type="checkbox" role="switch" v-model="config.homeSeries"></label>
          <label class="toggle">展示公开文件分享<input type="checkbox" role="switch" v-model="config.homeFiles"></label>
          <p class="muted">仅展示已公开的内容，空栏目自动隐藏。按导航顺序展示前四个页面，首个页面可展示前三张链接卡片。关闭展示不会撤下原内容。</p>
        </section>
        <section class="panel stack">
          <h2>阅读与互动</h2>
          <label class="toggle">启用文章评论<input type="checkbox" role="switch" v-model="config.comments"></label>
          <label class="toggle">启用留言板<input type="checkbox" role="switch" v-model="config.guestbook"></label>
        </section>
        <section class="panel stack" id="visit-settings">
          <h2>访问统计</h2>
          <label class="toggle">统计页面浏览量<input type="checkbox" role="switch" v-model="config.analytics"></label>
          <p class="muted">按日期、页面和内容编号汇总浏览次数。关闭后停止所有访问统计并保留历史汇总。</p>
          <label class="toggle">统计独立 IP 与属地<input type="checkbox" role="switch" v-model="config.audience" :disabled="!config.analytics"></label>
          <p class="muted">需开启浏览量统计。通过站点密钥生成去重标识，统计约略属地、时段、访问渠道和设备，保留最近 90 天。统计表不保存原始 IP。访客可开启 DNT 或 GPC 退出。</p>
          <a class="subtle" href="#traffic">查看访问分析与本地属地库</a>
        </section>
      </div>
      <section class="panel stack">
        <h2>外观</h2>
        <div class="field">强调色
          <div class="accent-picker">
            <button type="button" v-for="(name, color) in {mint:'初音青', sakura:'樱花粉', violet:'星云紫'}" :key="color"
              :aria-pressed="config.accent===color" :class="color" @click="config.accent=color">{{ name }}</button>
          </div>
        </div>
        <p class="muted">支持 JPG、PNG 和 WebP，单张不超过 8 MB。横幅建议使用横向插画，主体靠右。</p>
        <ImageField v-model="config.logo" label="站点图标" :original="state.art.logo" square @working="count"/>
        <ImageField v-model="config.banner" label="日间横幅" :original="state.art.banner" @working="count"/>
        <ImageField v-model="config.nightBanner" label="夜间横幅" :original="state.art.nightBanner" @working="count"/>
      </section>
    </fieldset>
  </form>
</template>
