<script setup lang="ts">
import {computed,nextTick,ref,watch} from 'vue'
import {X} from '@lucide/vue'
import {allAreas,frequencies,percent,type Frequency,type Report} from './traffic'
import {formatCount as fmt} from './visits'

const props=defineProps<{data:Report}>()
const dialog=ref<HTMLDialogElement>()
const current=ref<Frequency>()
const measure=ref<'hits'|'days'>('hits')
const rows=computed(()=>current.value?frequencies(props.data,current.value,measure.value):[])
const multi=computed(()=>current.value?current.value.ips-current.value[measure.value][0]:0)
async function open(area?:Frequency) {
  current.value=area??allAreas(props.data)
  measure.value='hits'
  await nextTick()
  dialog.value?.showModal()
}
watch(()=>props.data,()=>dialog.value?.close())
defineExpose({open})
</script>

<template>
  <Teleport to="body">
    <dialog class="studio-modal frequency-dialog" ref="dialog" aria-label="访问频次" @click.self="dialog?.close()" @close="current=undefined">
      <div v-if="current">
        <div class="between modal-heading">
          <h2>访问频次</h2>
          <button class="icon-btn" aria-label="关闭访问频次" @click="dialog?.close()"><X/></button>
        </div>
        <div class="frequency-intro">
          <h3>{{ current.name }}</h3>
          <span>{{ data.from }}<template v-if="data.from!==data.to"> — {{ data.to }}</template></span>
        </div>
        <dl class="frequency-summary">
          <div><dt>独立 IP</dt><dd>{{ fmt(current.ips) }}</dd></div>
          <div><dt>浏览量</dt><dd>{{ fmt(current.views) }}</dd></div>
          <div><dt>每 IP 浏览量</dt><dd>{{ (current.views/current.ips).toFixed(2) }}</dd></div>
        </dl>
        <div class="segmented" role="group" aria-label="频次分组">
          <button :aria-pressed="measure==='hits'" @click="measure='hits'">浏览次数</button>
          <button :aria-pressed="measure==='days'" @click="measure='days'">到访天数</button>
        </div>
        <p class="frequency-note" aria-live="polite">
          <template v-if="measure==='days' && data.range===1">所选区间只有一天。可选择多天查看跨日回访。</template>
          <template v-else>有 <strong>{{ fmt(multi) }}</strong> 个 IP {{ measure==='hits'?'浏览了至少两次':'在至少两天到访' }}，占 <strong>{{ percent(multi,current.ips) }}</strong>。</template>
        </p>
        <table :aria-label="measure==='hits'?'浏览次数分布':'到访天数分布'">
          <thead><tr><th scope="col">{{ measure==='hits'?'每个 IP 浏览次数':'每个 IP 到访天数' }}</th><th scope="col">独立 IP</th><th scope="col">占比</th></tr></thead>
          <tbody>
            <tr v-for="row in rows" :key="row.name">
              <th scope="row"><span><i v-if="row.ips" :style="{width:row.ips/current.ips*100+'%'}"></i>{{ row.name }}</span></th>
              <td>{{ fmt(row.ips) }}</td><td>{{ percent(row.ips,current.ips) }}</td>
            </tr>
          </tbody>
        </table>
        <p class="traffic-caption">所选区间内每个 IP 只进入一组。统计仅覆盖启用扩展统计后的访问，按北京时间划分日期。</p>
      </div>
    </dialog>
  </Teleport>
</template>
