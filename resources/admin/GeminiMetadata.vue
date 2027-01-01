<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Check } from '@lucide/vue'
import type { PublishFields, Metadata, Suggestion } from './gemini'

const props=defineProps<{original:PublishFields;result:Metadata}>()
const emit=defineEmits<{change:[value:Suggestion]}>()
const title=ref(props.original.title || props.result.titles[0])
const summary=ref(!props.original.summary)
const category=ref(!props.original.category||props.original.category==='未分类')
const slug=ref(!props.original.slug)
const available=computed(()=>props.result.tags.filter(t=>!props.original.tags.includes(t)))
const tags=ref(available.value.slice(0,Math.max(0,15-props.original.tags.length)))
const picked=computed<Suggestion>(()=>{
  const before:Partial<PublishFields>={},after:Partial<PublishFields>={}
  if (title.value && title.value!==props.original.title) {
    before.title=props.original.title
    after.title=title.value
  }
  if (tags.value.length) {
    before.tags=props.original.tags
    after.tags=[...props.original.tags,...tags.value]
  }
  for (const [key,enabled] of [['summary',summary],['category',category],['slug',slug]] as const) {
    if (enabled.value && props.original[key]!==props.result[key]) {
      before[key]=props.original[key]
      after[key]=props.result[key]
    }
  }
  return {before,after}
})
watch(picked,value=>emit('change',value),{immediate:true})
</script>
<template>
  <div class="gemini-metadata">
    <fieldset>
      <legend>文章标题</legend>
      <label><input type="radio" name="gemini-title" v-model="title" :value="original.title">保留原标题{{ original.title?' · '+original.title:'' }}</label>
      <label v-for="item in result.titles.filter(t=>t!==original.title)" :key="item">
        <input type="radio" name="gemini-title" v-model="title" :value="item">{{ item }}
      </label>
    </fieldset>
    <label><input v-model="summary" type="checkbox"><span><strong>摘要</strong>{{ result.summary }}</span></label>
    <label><input v-model="category" type="checkbox"><span><strong>分类</strong>{{ result.category }}</span></label>
    <fieldset>
      <legend>添加标签</legend>
      <div class="gemini-tags">
        <label v-for="item in available" :key="item">
          <input type="checkbox" v-model="tags" :value="item" :disabled="!tags.includes(item) && tags.length+original.tags.length>=15">
          <Check v-if="tags.includes(item)"/>{{ item }}
        </label>
        <span v-if="!available.length" class="muted">建议的标签都已添加。</span>
      </div>
      <p v-if="original.tags.length" class="muted">保留已有标签 · {{ original.tags.join('、') }}</p>
    </fieldset>
    <label><input v-model="slug" type="checkbox">
      <span><strong>文章地址</strong>/post/{{ result.slug }}
        <small class="muted" v-if="original.slug">勾选后会更改现有地址 /post/{{ original.slug }}</small>
      </span>
    </label>
  </div>
</template>
