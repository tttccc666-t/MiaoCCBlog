<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue'
withDefaults(defineProps<{page:number,total:number,busy:boolean,size?:number}>(),{size:15})
defineEmits<{go:[page:number]}>()
</script>
<template>
  <nav v-if="total>size" class="pager">
    <button type="button" class="icon-btn" aria-label="上一页" :disabled="busy||page<=1" @click="$emit('go',page-1)"><ChevronLeft/></button>
    {{ page }} / {{ Math.ceil(total / size) }}
    <button type="button" class="icon-btn" aria-label="下一页" :disabled="busy||page>=Math.ceil(total/size)" @click="$emit('go',page+1)"><ChevronRight/></button>
  </nav>
</template>
