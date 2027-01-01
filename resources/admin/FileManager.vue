<script setup lang="ts">
import { ref } from 'vue'
import { Plus, ExternalLink } from '@lucide/vue'
import type { FileLink } from '../filetrans'
import FileList from './FileList.vue'
import FileDialog from './FileDialog.vue'

const list=ref<InstanceType<typeof FileList>>()
const editing=ref<FileLink>()
const open=ref(false)
const available=ref(false)
function edit(file?:FileLink) {editing.value=file;open.value=true}
</script>
<template>
  <header class="desk-top">
    <h1>文件分享</h1>
    <button class="button" @click="edit()"><Plus/>添加链接</button>
  </header>
  <div class="desk-body stack">
    <section class="panel stack">
      <div class="between">
        <h2>FileTrans</h2>
        <a href="https://filetrans.dev/" class="subtle" target="_blank" rel="noreferrer">管理文件 <ExternalLink/></a>
      </div>
      <p class="muted">保存的链接可在写作时复用。<template v-if="available">访客可从「更多」进入
        <a href="/files" class="subtle" target="_blank" rel="noreferrer">文件分享页</a>。</template><template v-else>公开第一条后，访客可从「更多」进入文件分享页。</template>原文件和访问码由 FileTrans 管理。</p>
      <FileList ref="list" @choose="edit" @add="edit()" @available="available=$event"/>
    </section>
    <FileDialog v-if="open" :item="editing" @close="open=false" @saved="list?.reload()"/>
  </div>
</template>
