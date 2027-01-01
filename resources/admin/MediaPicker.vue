<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { X } from '@lucide/vue'
import type { Picture } from './state'
import MediaGrid from './MediaGrid.vue'
const emit = defineEmits<{choose:[image:Picture];close:[]}>()
const dialog = ref<HTMLDialogElement>()
onMounted(()=>dialog.value?.showModal())
</script>
<template>
  <Teleport to="body">
    <dialog ref="dialog" class="studio-modal" aria-label="从图片库选择" @close="emit('close')" @click.self="dialog?.close()">
      <div>
        <div class="between modal-heading"><h2>选择图片</h2><button type="button" class="icon-btn" aria-label="关闭图片库" @click="dialog?.close()"><X/></button></div>
        <MediaGrid picker @choose="emit('choose',$event);dialog?.close()"/>
      </div>
    </dialog>
  </Teleport>
</template>
