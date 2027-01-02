<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { play } from '../feedback'
import { X, ChevronLeft, ChevronRight, ExternalLink, ZoomIn, ZoomOut } from '@lucide/vue'

const props = defineProps<{ images: HTMLImageElement[] }>()
const current = ref(0)
const large = ref(false)
const visible = ref(false)
const dialog = ref<HTMLDialogElement>()
const image = computed(() => props.images[current.value])
function move(direction: number) {
  if (props.images.length<2) return
  void play('leaf')
  current.value = (current.value + direction + props.images.length) % props.images.length
  large.value = false
}
function zoom() {
  large.value=!large.value
  void play(large.value?'open':'tick')
}
onMounted(() => {
  props.images.forEach((element, index) => {
    const show = () => {
      current.value = index
      large.value = false
      visible.value = true
      void play('sweep')
      dialog.value?.showModal()
    }
    element.setAttribute('role','button')
    element.setAttribute('aria-label','查看大图' + (element.alt ? ' · ' + element.alt : ''))
    element.tabIndex = 0
    element.addEventListener('click',show)
    element.addEventListener('keydown', event => {
      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault()
        show()
      }
    })
  })
})
</script>
<template>
  <dialog class="lightbox" ref="dialog" @close="visible=false; play('snap')" aria-label="图片浏览" @click.self="dialog?.close()"
    @keydown.left.prevent="move(-1)" @keydown.right.prevent="move(1)">
    <div v-if="image" class="photo-controls">
      <span>{{ current + 1 }} / {{ images.length }}</span>
      <a v-if="/^(https?):/.test(image.src)" :href="image.src" target="_blank" rel="noopener noreferrer" aria-label="在新窗口查看原图"><ExternalLink/></a>
      <button @click="zoom" :aria-label="large ? '适应屏幕' : '放大图片'"><ZoomOut v-if="large"/><ZoomIn v-else/></button>
      <button @click="dialog?.close()" aria-label="关闭图片"><X/></button>
    </div>
    <div class="photo-stage" :class="{large}" @click.self="dialog?.close()">
      <img :key="current" v-if="image && visible" :src="image.src" :alt="image.alt" @click="zoom">
    </div>
    <p>{{ image?.alt }}</p>
    <template v-if="images.length>1">
      <button class="previous" @click="move(-1)" aria-label="上一张"><ChevronLeft/></button>
      <button class="next" @click="move(1)" aria-label="下一张"><ChevronRight/></button>
    </template>
  </dialog>
</template>
