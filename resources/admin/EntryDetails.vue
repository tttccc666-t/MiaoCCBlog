<script setup lang="ts">
import { nextTick, ref } from 'vue'
import { ArrowDown, ArrowUp, ChevronDown, Copy, Link2, Plus, Trash2, X } from '@lucide/vue'
import type { Entry, LinkCard } from './entries'
import { notify, useChanges } from './state'
import ImageField from './ImageField.vue'

const entry=defineModel<Entry>({required:true})
defineProps<{busy:boolean}>()
const emit=defineEmits<{working:[active:boolean]}>()
const pages=entry.value.kind==='page'
const active=ref<LinkCard>()
const batch=ref<HTMLDialogElement>()
const lines=ref('')
const error=ref('')
const cards=ref<HTMLElement>()
const cover=ref<HTMLElement>()
async function locate(field:string,n:number) {
  if (field==='card') active.value=entry.value.cards[n-1]
  await nextTick()
  const target=field==='card'
    ? cards.value?.querySelector<HTMLInputElement>(active.value?.title.trim()?'.entry-card input[type=url]':'.entry-card input[aria-label="名称"]')
    : cover.value?.querySelector('button')
  target?.focus()
  target?.scrollIntoView({block:'center'})
}
defineExpose({locate})
const ids=new WeakMap<LinkCard,number>()
let seq=0
function key(card:LinkCard) {
  if (!ids.has(card)) ids.set(card,++seq)
  return ids.get(card)
}
function add(copy?:LinkCard) {
  const rows=entry.value.cards
  const index=copy?rows.indexOf(copy)+1:rows.length
  if (rows.length>=80) return
  rows.splice(index,0,copy?{...copy}:{title:'',url:'',description:'',image:''})
  active.value=rows[index]
  nextTick(()=>cards.value?.querySelector<HTMLInputElement>('.entry-card input[aria-label="名称"]')?.focus())
}
function remove(card:LinkCard) {
  if (Object.values(card).some(Boolean) && !confirm('从当前页面移除这张链接卡片吗？')) return
  if (active.value===card) active.value=undefined
  entry.value.cards.splice(entry.value.cards.indexOf(card),1)
}
function move(index:number,offset:number) {
  const cards=entry.value.cards
  const [item]=cards.splice(index,1)
  cards.splice(index+offset,0,item)
}
function importRows() {
  const rows:LinkCard[]=[]
  const existing=new Set(entry.value.cards.map(item=>item.url))
  let skipped=0
  for (const [i,line] of lines.value.split(/\r?\n/).entries()) {
    if (!line.trim()) continue
    const parts=line.split(/\t|\|/).map(col=>col.trim())
    const [title,url,description='']=parts.length===1?['',parts[0]]:parts
    try {
      const link=new URL(url)
      if (parts.length>3 || !/^https?:\/\/[^\s\\]+$/i.test(url) || link.username || link.password ||
          title.length>60 || url.length>1000 || description.length>150 || /访问码[：:]/.test(line)) throw new Error()
      if (existing.has(url)) {skipped++;continue}
      rows.push({title:title||link.hostname.slice(0,60),url,description,image:''})
      existing.add(url)
    } catch {error.value='第 '+(i+1)+' 行无法导入。请检查网址、名称和简介长度，不要包含访问码。';return}
  }
  if (rows.length+entry.value.cards.length>80) {error.value='每页最多 80 张卡片，请减少要导入的行数。';return}
  if (!rows.length) {error.value=skipped?'链接都已经存在。':'请先粘贴网址。';return}
  entry.value.cards.push(...rows)
  batch.value?.close()
  notify('已加入 '+rows.length+' 张卡片'+(skipped?'，跳过 '+skipped+' 个重复网址':''))
}
useChanges(()=>!!batch.value?.open && !!lines.value)
</script>
<template>
  <div class="entry-details" :class="{'moment-options':!pages}">
    <section ref="cover" class="panel stack entry-cover">
      <ImageField v-model="entry.cover" :label="pages?'页面横幅':'说说配图'" @working="emit('working',$event)"/>
      <label v-if="pages" class="field">导航顺序<input v-model.number="entry.position" type="number" min="0" max="999"><small>数值越小越靠前。首页首个页面会展示前三张链接卡片。</small></label>
      <p v-else class="muted">配图会出现在说说正文下方。要在段落间配图，可直接把图片粘贴或拖到正文中。</p>
    </section>
    <section class="panel" v-if="pages" ref="cards">
      <div class="between add-cards">
        <h2><Link2/>链接卡片 <small>{{ entry.cards.length }}/80</small></h2>
        <div class="actions">
          <button class="subtle" :disabled="busy||entry.cards.length>=80" @click="batch?.showModal()">批量添加</button>
          <button class="button ghost" :disabled="busy||entry.cards.length>=80" @click="add()"><Plus/>添加卡片</button>
        </div>
      </div>
      <p v-if="!entry.cards.length" class="muted">在正文下方展示项目、友链或常用网站。可一次粘贴多行链接。</p>
      <div class="entry-card-row" v-for="(card,i) in entry.cards" :key="key(card)">
        <div class="between">
          <button class="edit-card" :aria-expanded="active===card" :disabled="busy" @click="active=active===card?undefined:card">
            <ChevronDown/><img v-if="card.image" alt="" :src="card.image"><span>{{ card.title || '未命名卡片' }}<small>{{ card.url || '请填写网址' }}</small></span>
          </button>
          <div class="actions">
            <button class="icon-btn" aria-label="上移" title="上移" @click="move(i,-1)" :disabled="busy||i===0"><ArrowUp/></button>
            <button class="icon-btn" aria-label="下移" title="下移" @click="move(i,1)" :disabled="busy||i===entry.cards.length-1"><ArrowDown/></button>
            <button class="icon-btn" aria-label="复制卡片" title="复制卡片" @click="add(card)" :disabled="busy||entry.cards.length>=80"><Copy/></button>
            <button class="icon-btn error" aria-label="移除卡片" title="移除卡片" @click="remove(card)" :disabled="busy"><Trash2/></button>
          </div>
        </div>
        <div v-if="active===card" class="entry-card">
          <ImageField label="卡片图标" square v-model="card.image" @working="emit('working',$event)"/>
          <div class="stack">
            <label class="field">名称<input aria-label="名称" v-model="card.title" maxlength="60" required></label>
            <label class="field">网址<input v-model.trim="card.url" maxlength="1000" type="url" placeholder="https://" required></label>
            <label class="field">简介<input v-model="card.description" maxlength="150"></label>
          </div>
        </div>
      </div>
    </section>
    <Teleport to="body">
      <dialog class="studio-modal entry-batch" ref="batch" aria-labelledby="batch-title" @close="lines=error=''">
        <div>
          <div class="between modal-heading"><h2 id="batch-title">批量添加卡片</h2>
            <button class="icon-btn" aria-label="关闭批量添加" @click="batch?.close()"><X/></button>
          </div>
          <div class="stack">
            <p class="muted">每行一个网址，也可从表格粘贴「名称、网址、简介」三列，用制表符或竖线分隔。自动跳过重复网址。</p>
            <textarea rows="8" v-model="lines" aria-label="卡片列表" maxlength="100000" placeholder="项目名称 | https://example.org | 简介" autofocus></textarea>
            <p v-if="error" role="alert" class="error">{{ error }}</p>
            <button class="button" :disabled="!lines.trim()" @click="importRows">加入页面</button>
          </div>
        </div>
      </dialog>
    </Teleport>
  </div>
</template>
