<script setup lang="ts">
import { nextTick, ref } from 'vue'
import { ArrowDown, ArrowUp, Plus, Trash2, Upload, Images } from '@lucide/vue'
import { state, api, notify, report, upload, useChanges, type ProfileLink } from './state'

import MediaPicker from './MediaPicker.vue'
const selected = ref<ProfileLink>()
let sequence = 0
const row = (item:ProfileLink) => ({...item, id:++sequence})
const links = ref(state.links.map(row))
const original = ref(JSON.stringify(state.links))
const snapshot = ref(JSON.stringify(links.value))
const busy = ref(false)
const list = ref<HTMLElement>()
useChanges(() => busy.value || JSON.stringify(links.value)!==snapshot.value)
async function add() {
  if (links.value.length>=32) return
  links.value.push(row({name:'',url:'',icon:'globe'}))
  await nextTick()
  list.value?.querySelector<HTMLInputElement>('.link-row:last-child .link-name')?.focus()
}
function move(index:number, offset:number) {
  const [item] = links.value.splice(index,1)
  links.value.splice(index+offset,0,item)
}
function pickIcon(id:number) {
  document.getElementById('custom-' + id)?.click()
}
async function icon(item: ProfileLink, event: Event) {
  const picker = event.target as HTMLInputElement
  const file = picker.files?.[0]
  if (!file || busy.value) return
  busy.value = true
  try { item.icon = await upload(file) }
  catch (e) { report(e) }
  finally { busy.value = false; picker.value = '' }
}
async function save() {
  if (busy.value) return
  busy.value = true
  try {
    state.links = await api<ProfileLink[]>('links',{
      links:links.value.map(({name,url,icon})=>({name,url,icon})),original:JSON.parse(original.value),
    })
    original.value = JSON.stringify(state.links)
    links.value = state.links.map(row)
    snapshot.value = JSON.stringify(links.value)
    notify('个人链接已保存')
  } catch (e) { report(e) }
  finally { busy.value = false }
}
</script>
<template>
  <form @submit.prevent="save">
    <header class="desk-top"><h1>个人链接</h1>
      <div class="actions"><button type="button" class="button ghost" @click="add" :disabled="busy||links.length>=32"><Plus/>添加链接</button>
        <button class="button" :disabled="busy">保存链接</button></div>
    </header>
    <fieldset class="desk-body" :disabled="busy">
      <div class="panel stack">
        <p class="muted">首页直接显示前三个链接，其余收进「更多」。关于页会列出全部链接。支持网址和 mailto 邮箱链接。</p>
        <div ref="list">
          <p v-if="!links.length" class="no-items">还没有个人链接</p>
          <article class="link-row" v-for="(item,index) in links" :key="item.id">
            <div class="icon-preview">
              <img v-if="item.icon.startsWith('/')" class="glyph" :src="item.icon" alt="">
              <svg v-else class="glyph" :class="'brand-'+item.icon" aria-hidden="true"><use :href="'/build/icons.svg#'+item.icon"/></svg>
            </div>
            <label class="field">名称<input class="link-name" v-model.trim="item.name" placeholder="显示名称" maxlength="32" required></label>
            <label class="field address">链接地址<input v-model.trim="item.url" placeholder="https://" type="url" maxlength="1000" required></label>
            <label class="field">图标<select v-model="item.icon">
              <option v-if="item.icon.startsWith('/')" :value="item.icon">自定义图标</option>
              <option v-for="(label,key) in state.icons" :key="key" :value="key">{{ label }}</option>
            </select></label>
            <div class="link-buttons">
              <input type="file" hidden accept="image/png,image/jpeg,image/webp" @change="icon(item,$event)" :id="'custom-'+item.id">
              <button type="button" class="icon-btn" title="上传自定义图标" @click="pickIcon(item.id)"><Upload/></button>
              <button type="button" class="icon-btn" title="从图片库选择图标" @click="selected=item"><Images/></button>
              <button type="button" class="icon-btn" title="上移" :disabled="index===0" @click="move(index,-1)"><ArrowUp/></button>
              <button type="button" class="icon-btn" title="下移" :disabled="index===links.length-1" @click="move(index,1)"><ArrowDown/></button>
              <button type="button" class="icon-btn error" title="移除链接" @click="links.splice(index,1)"><Trash2/></button>
            </div>
          </article>
        </div>
      </div>
    </fieldset>
  </form>
  <MediaPicker v-if="selected" @choose="selected && (selected.icon=$event.path)" @close="selected=undefined"/>
</template>
