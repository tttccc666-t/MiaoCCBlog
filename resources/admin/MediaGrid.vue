<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { Search, Images, UploadCloud, Check, Trash2, Copy, ExternalLink, X } from '@lucide/vue'
import { api, report, notify, upload, pendingUpload, humanSize, useChanges, dateText, type Picture } from './state'
import { errorMessage } from '../http'
import Pager from './Pager.vue'
import GeminiButton from './GeminiButton.vue'
const props = defineProps<{picker?:boolean}>()
const emit = defineEmits<{choose:[image:Picture]}>()
type Results = {items:Picture[]; page:number; total:number; bytes:number}
const result = ref<Results>()
const fileInput = ref<HTMLInputElement>()
const busy = ref(false)
const progress = ref('')
const error = ref('')
const query = ref('')
const applied = ref('')
const active = ref<Picture>()
const references = ref<string[]>()
const dirty = computed(()=>!!active.value && !!result.value?.items.some(item=>item.id===active.value?.id &&
  (active.value?.alt!==item.alt || active.value?.name!==item.name || active.value?.x!==item.x || active.value?.y!==item.y)))
if (!props.picker) useChanges(()=>dirty.value || !!progress.value)
function canChange() { return !dirty.value || confirm('图片信息尚未保存，确定放弃更改吗？') }
async function load(page=1,search=false) {
  if (!canChange()) return
  busy.value = true
  error.value = ''
  active.value = undefined
  if (search) applied.value = query.value.trim()
  try {
    const filters = new URLSearchParams({page:String(page), q:applied.value})
    const data = await api<Results>('images?' + filters)
    if (!data.items.length && page > 1) {
      await load(Math.max(1,Math.ceil(data.total/18)))
      return
    }
    result.value = data
  } catch (e) { error.value = errorMessage(e) }
  finally { busy.value = false }
}
async function uploadFiles(files?:FileList|null) {
  if (!files?.length || busy.value || !canChange()) return
  const items = Array.from(files)
  if (items.length > 30) { error.value='每次最多上传 30 张图片。'; return }
  active.value = undefined
  busy.value = true
  const failed:string[] = []
  for (const [i,file] of items.entries()) {
    progress.value = '上传中 ' + (i+1) + ' / ' + items.length
    try { await upload(file) }
    catch (e) { failed.push(file.name+' · '+errorMessage(e)) }
  }
  progress.value = ''
  if (fileInput.value) fileInput.value.value=''
  query.value = ''
  await load(1,true)
  if (failed.length) error.value = failed.join(' / ')
  else if (!props.picker) notify('已上传 '+items.length+' 张图片')
}
async function select(item:Picture) {
  if (props.picker) { emit('choose',item); return }
  if (!canChange()) return
  error.value=''
  references.value=undefined
  active.value={...item}
  try {
    const list = await api<string[]>('image-usage?path='+encodeURIComponent(item.path))
    if (active.value?.id===item.id) references.value=list
  } catch (e) { report(e) }
}
async function save() {
  if (!active.value || busy.value) return
  busy.value=true
  try {
    const item=await api<Picture>('image-edit',active.value)
    const row = result.value?.items.find(image=>image.id===item.id)
    if (row) Object.assign(row,item)
    active.value = {...item}
    notify('图片信息已保存')
  } catch (e) { report(e) }
  finally { busy.value=false }
}
async function remove() {
  if (!active.value || busy.value || !confirm('确定永久删除「'+active.value.name+'」吗？这会使站外引用的图片链接失效。')) return
  busy.value=true
  try {
    await api('image-delete',{id:active.value.id})
    notify('图片已删除')
    active.value=undefined
    await load(result.value?.page)
  } catch (e) { report(e) }
  finally { busy.value=false }
}
async function copyLink(path:string) {
  const link = new URL(path,location.origin).href
  try { await navigator.clipboard.writeText(link); notify('图片地址已复制') }
  catch { window.prompt('复制图片地址',link) }
}
onMounted(()=>{
  if (!props.picker && pendingUpload.value) {
    const files=pendingUpload.value
    pendingUpload.value=undefined
    uploadFiles(files)
  } else load()
})
</script>
<template>
  <div class="media-grid" :class="{picking:picker}" @dragover.prevent @drop.prevent="uploadFiles($event.dataTransfer?.files)">
    <div class="list-tools">
      <form class="post-search" @submit.prevent="load(1,true)">
        <input v-model="query" type="search" maxlength="140" placeholder="搜索名称或替代文字" aria-label="搜索图片" @search="!busy&&load(1,true)">
        <button class="icon-btn" :disabled="busy" aria-label="搜索"><Search/></button>
      </form>
      <input hidden ref="fileInput" type="file" aria-label="上传到图片库" multiple accept="image/jpeg,image/png,image/webp" @change="uploadFiles(fileInput?.files)">
      <button type="button" class="button" :disabled="busy" @click="fileInput?.click()"><UploadCloud/>{{ progress || '上传图片' }}</button>
    </div>
    <p class="muted">可拖入 JPG、PNG、WebP，单张不超过 8 MB。{{ result ? '找到 '+result.total+' 张 · 全库 '+humanSize(result.bytes) : '' }}</p>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <div v-if="!result?.items.length" class="no-items">
      <Images/><p>{{ busy ? '读取中…' : applied ? '没有找到匹配的图片' : '还没有图片' }}</p>
      <button v-if="!busy && !applied" class="subtle" type="button" @click="fileInput?.click()">从设备选择图片</button>
    </div>
    <div class="media-body" :class="{inspecting:active}" v-else>
      <div>
        <div class="media-list">
          <button v-for="item in result.items" type="button" :key="item.id" :disabled="busy" @click="select(item)" :class="{chosen:active?.id===item.id}">
            <img loading="lazy" :src="item.path" :alt="item.alt" :style="{objectPosition:item.x+'% '+item.y+'%'}">
            <strong>{{ item.name }}</strong>
            <small>{{ item.width }} × {{ item.height }} · {{ humanSize(item.bytes) }}</small>
          </button>
        </div>
        <Pager :page="result.page" :size="18" :total="result.total" :busy="busy" @go="load"/>
      </div>
      <form v-if="active" class="media-info stack" @submit.prevent="save">
        <div class="between">
          <h2>图片详情</h2>
          <button type="button" class="icon-btn" aria-label="关闭详情" @click="canChange()&&(active=undefined)"><X/></button>
        </div>
        <a target="_blank" rel="noreferrer" :href="active.path" class="media-large" aria-label="查看原图"><img :src="active.path" :alt="active.alt"><ExternalLink/></a>
        <p class="muted">{{ dateText(active.created_at) }} · {{ humanSize(active.bytes) }}</p>
        <label class="field">名称<input v-model="active.name" maxlength="140" required></label>
        <div class="field">
          <div class="between">
            <label for="image-alt">替代文字</label>
            <GeminiButton :key="active.id" kind="alt" :image="active" :disabled="busy" v-model="active.alt" label="描述图片"/>
          </div>
          <textarea id="image-alt" v-model="active.alt" rows="2" maxlength="200" placeholder="插入 Markdown 时使用"></textarea>
        </div>
        <details class="crop">
          <summary>封面取景</summary>
          <p class="muted">用于列表、文章、独立页面与自定义横幅。保留完整原图。</p>
          <div class="crop-preview">
            <img v-for="ratio in ['16/9','2.42/1']" :key="ratio" :src="active.path" alt=""
              :style="{objectPosition:active.x+'% '+active.y+'%',aspectRatio:ratio}">
          </div>
          <label>水平 {{ active.x }}%<input type="range" min="0" max="100" v-model.number="active.x"></label>
          <label>垂直 {{ active.y }}%<input type="range" min="0" max="100" v-model.number="active.y"></label>
          <button type="button" class="subtle" @click="active.x=50;active.y=active.height>active.width?21:50">恢复默认位置</button>
        </details>
        <div class="between">
          <button class="button" :disabled="busy||!dirty"><Check/>保存信息</button>
          <button type="button" class="subtle" @click="copyLink(active.path)"><Copy/> 复制地址</button>
        </div>
        <p class="muted">{{ !references?'正在检查引用…':references.length?'引用位置 · '+references.join('、'):'站内未发现引用' }}</p>
        <button type="button" class="error" :disabled="busy||!references||!!references.length" @click="remove"><Trash2/> 永久删除</button>
      </form>
    </div>
  </div>
</template>
