<script setup lang="ts">
import { ref } from 'vue'
import MediaPicker from './MediaPicker.vue'
import { ImagePlus, LoaderCircle } from '@lucide/vue'
import { report, upload } from './state'
const model = defineModel<string>({required:true})
const props = defineProps<{label:string, original?:string, square?:boolean, disabled?:boolean}>()
const emit = defineEmits<{working:[active:boolean]}>()
const picker = ref<HTMLInputElement>()
const choose = ref(false)
const working = ref(false)
async function send(file?:File) {
  if (!file || props.disabled || working.value) return
  working.value = true
  emit('working',true)
  try { model.value = await upload(file) }
  catch (e) { report(e) }
  finally {
    working.value = false
    emit('working',false)
    if (picker.value) picker.value.value = ''
  }
}
</script>
<template>
  <div class="image-field" :class="{square}">
    <div class="between">
      <strong>{{ label }}</strong>
      <div class="actions">
      <button type="button" class="subtle" @click="choose=true" :disabled="disabled||working" :aria-label="'从图片库选择 · '+label">图片库</button>
      <button v-if="model" class="subtle" type="button" @click="model=''" :disabled="working||disabled">{{ original?'恢复默认':'移除' }}</button>
      </div>
    </div>
    <MediaPicker v-if="choose" @choose="model=$event.path" @close="choose=false"/>
    <input type="file" ref="picker" hidden :aria-label="label" accept="image/jpeg,image/png,image/webp" @change="send(picker?.files?.[0])">
    <button type="button" class="img-slot" :aria-label="(working?'上传中':model||original?'更换':'上传图片')+' · '+label" :disabled="working||disabled" @click="picker?.click()" @dragover.prevent @drop.prevent="send($event.dataTransfer?.files[0])">
      <img v-if="model||original" :src="model||original" alt="">
      <span v-if="working"><LoaderCircle class="spin"/>上传中</span>
      <span v-else><ImagePlus/>{{ model||original?'更换':'上传图片' }}</span>
    </button>
  </div>
</template>
