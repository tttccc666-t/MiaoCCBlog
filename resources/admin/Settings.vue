<script setup lang="ts">
import { ref } from 'vue'
import { api, state, useChanges, report, notify, type Settings } from './state'
import ImageField from './ImageField.vue'

const config = ref({...state.config})
const snapshot = ref(JSON.stringify(config.value))
const busy = ref(false)
const uploads = ref(0)
function count(active:boolean) { uploads.value += active ? 1 : -1 }
useChanges(() => uploads.value > 0 || JSON.stringify(config.value) !== snapshot.value)
async function save() {
  if (busy.value || uploads.value) return
  busy.value = true
  try {
    const next = await api<Settings>('settings',config.value)
    config.value = {...next}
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
          <label class="field">首页签名<input v-model="config.tagline" maxlength="80"></label>
          <label class="field">站点描述<textarea v-model="config.description" maxlength="200" rows="3" placeholder="用于搜索结果和分享卡片"></textarea></label>
          <label class="field">关于我 · Markdown<textarea v-model="config.about" maxlength="20000" rows="8"></textarea></label>
          <label class="field">页脚附言<input v-model="config.footer" maxlength="120" placeholder="在版权信息之后显示"></label>
        </section>
        <section class="panel stack">
          <h2>阅读与互动</h2>
          <label class="field">每页文章数<input v-model.number="config.perPage" type="number" min="1" max="30" required></label>
          <label class="toggle">启用文章评论<input type="checkbox" role="switch" v-model="config.comments"></label>
          <label class="toggle">启用留言板<input type="checkbox" role="switch" v-model="config.guestbook"></label>
        </section>
      </div>
      <section class="panel stack">
        <h2>外观</h2>
        <p class="muted">支持 JPG、PNG 和 WebP，单张不超过 8 MB。横幅建议使用横向插画，主体靠右。</p>
        <ImageField v-model="config.logo" label="站点图标" :original="state.art.logo" square @working="count"/>
        <ImageField v-model="config.banner" label="日间横幅" :original="state.art.banner" @working="count"/>
        <ImageField v-model="config.nightBanner" label="夜间横幅" :original="state.art.nightBanner" @working="count"/>
      </section>
    </fieldset>
  </form>
</template>
