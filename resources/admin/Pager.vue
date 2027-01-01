<script setup lang="ts">
import { ChevronLeft, ChevronRight } from '@lucide/vue'
defineProps<{page:number,total:number,busy:boolean}>()
defineEmits<{go:[page:number]}>()
</script>
<template>
  <nav v-if="total>15" class="pager">
    <button class="icon-btn" aria-label="上一页" :disabled="busy||page<=1" @click="$emit('go',page-1)"><ChevronLeft/></button>
    {{ page }} / {{ Math.ceil(total / 15) }}
    <button class="icon-btn" aria-label="下一页" :disabled="busy||page>=Math.ceil(total/15)" @click="$emit('go',page+1)"><ChevronRight/></button>
  </nav>
</template>
