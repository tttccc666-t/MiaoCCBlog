<script setup lang="ts">
import { ref, watch, onBeforeUnmount } from 'vue'
import { SlidersHorizontal, VolumeX, Volume2, X } from '@lucide/vue'
import { changePreferences, failed, play, playing, preferences, prefersReduced, sounds, toggleSound, waveform } from '../feedback'

const props=defineProps<{deck?:boolean; hiddenButton?:boolean}>()
const dialog=ref<HTMLDialogElement>()
const bars=[30,36,42,50,62,83,100,77,55,46,39,33,35,39,47,52,43,35,26,24,22,24,30,34,42,46,39,32,27,20]
const meter=ref<HTMLElement>()
if (props.deck) {
  let animations:Animation[]=[]
  const stop=()=>{animations.forEach(a=>a.cancel());animations=[]}
  watch([waveform,()=>preferences.quiet,prefersReduced],([sample,quiet,reduce],old)=>{
    stop()
    if (!meter.value || !meter.value.animate || !sample || old[0]===sample || quiet || reduce) return
    const nodes=meter.value.children
    animations=sample.levels.map((level,i)=>{
      const height=(.13+.97*level)*100/bars[i]
      return nodes[i].animate([
        {transform:'scaleY(1)'},{transform:'scaleY('+height+')',offset:.24},
        {transform:'scaleY('+Math.max(.52,height*.64)+')',offset:.52},{transform:'scaleY(1)'},
      ], {delay:i*sample.duration/bars.length*.85,duration:Math.max(290,sample.duration*.55),easing:'ease-out'})
    })
  })
  onBeforeUnmount(stop)
}
function settings() {
  dialog.value?.showModal()
  void play('tap')
}
defineExpose({open:settings})
function close() {
  dialog.value?.close()
  void play('snap')
}
function volume(event:Event) {
  const value = Number((event.target as HTMLInputElement).value)
  changePreferences({volume:value,enabled:value>0})
}
function motion() {
  changePreferences({quiet:!preferences.quiet})
  void play('drop')
}
</script>
<template>
  <div v-if="deck" class="sound-deck" :class="{audible:preferences.enabled,ringing:playing}" role="group" aria-label="音效控制台">
    <button class="deck-main" :aria-pressed="preferences.enabled" :aria-label="preferences.enabled?'关闭音效':'开启音效'" @click="toggleSound" :title="preferences.enabled?'关闭音效':'开启音效'">
      <span><Volume2 v-if="preferences.enabled"/><VolumeX v-else/></span>音效
    </button>
    <div class="meter" ref="meter" aria-hidden="true">
      <i v-for="(height,i) in bars" :key="i" :style="{'--height':height+'%','--index':i}"></i>
    </div>
    <div class="keys" role="group" aria-label="单次试听">
      <button v-for="sound in sounds" :key="sound.id" :title="'试听 · '+sound.label" :aria-label="'试听'+sound.label"
        :class="{hit:playing===sound.id}" @click="preferences.volume ? play(sound.id,true) : settings()"><span/></button>
    </div>
    <button class="deck-more" title="音效与动效" aria-label="音效与动效" aria-haspopup="dialog" @click="settings"><SlidersHorizontal/></button>
    <span v-if="failed" class="audio-error" role="status">播放失败，请检查浏览器声音权限。</span>
  </div>
  <button v-else-if="!hiddenButton" class="feedback-tool icon-btn nav-tool" aria-label="音效与动效" aria-haspopup="dialog" title="音效与动效" @click="settings">
    <Volume2 v-if="preferences.enabled"/><VolumeX v-else/>
  </button>
  <Teleport to="body">
    <dialog ref="dialog" class="feedback-sheet" aria-labelledby="sound-title" @click.self="close" @cancel.prevent="close">
      <div>
        <header><h2 id="sound-title">音效与动效</h2><button class="fx-close" aria-label="关闭设置" autofocus @click="close"><X/></button></header>
        <div class="fx-control">
          <label>界面音效<button role="switch" :aria-checked="preferences.enabled" aria-label="界面音效" @click="toggleSound"></button></label>
          <div class="fx-level">
            <Volume2 aria-hidden="true"/>
            <input type="range" min="0" max="100" step="1" aria-label="音量" :value="preferences.volume" @input="volume" @change="play('drop')">
            <output>{{ preferences.volume }}%</output>
          </div>
        </div>
        <section aria-label="试听音效" class="fx-samples">
          <p>单次试听</p>
          <div>
            <button v-for="sound in sounds" :key="sound.id" :class="{hit:playing===sound.id}" :disabled="!preferences.volume"
              :aria-label="'试听'+sound.label" @click="play(sound.id,true)">{{ sound.label }}</button>
          </div>
          <p class="fx-error" role="status" v-if="failed">无法播放音效，请检查浏览器声音权限。</p>
        </section>
        <div class="fx-control">
          <label>减少动效<button role="switch" aria-label="减少动效" :aria-checked="prefersReduced||preferences.quiet" :disabled="prefersReduced" @click="motion"></button></label>
          <small>{{ prefersReduced?'已跟随系统减少动态效果。':'仅在当前浏览器保存偏好，前后台通用。' }}</small>
        </div>
      </div>
    </dialog>
  </Teleport>
</template>
