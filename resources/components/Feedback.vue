<script setup lang="ts">
import { ref } from 'vue'
import { VolumeX, Volume2, Volume1, X, AudioLines } from '@lucide/vue'
import { auditioning, changePreferences, failed, play, playing, preferences, prefersReduced, sounds, stopAudition, toggleSound } from '../feedback'

defineProps<{hiddenButton?:boolean}>()
const dialog=ref<HTMLDialogElement>()
const opened=ref(false)
function settings() {
  if (!dialog.value || dialog.value.open) return
  opened.value=true
  dialog.value.showModal()
  void play('open')
}
defineExpose({open:settings})
function close() {
  dialog.value?.close()
  opened.value=false
  stopAudition()
  void play('snap')
}
function volume(event:Event) {
  const value=Number((event.target as HTMLInputElement).value)
  changePreferences({volume:value,enabled:value>0})
}
function motion() {
  changePreferences({quiet:!preferences.quiet})
  void play('tick')
}
function hover() {
  changePreferences({hover:!preferences.hover})
  void play(preferences.hover?'hover':'tick')
}
</script>
<template>
  <button v-if="!hiddenButton" class="feedback-tool nav-tool" :class="{sounding:playing&&preferences.enabled}"
    aria-label="音效与动效" aria-haspopup="dialog" :aria-expanded="opened" aria-controls="sound-settings"
    :title="'音效与动效 · '+(preferences.enabled?'静音':'开启音效')+'  Shift + M'" @click="settings">
    <Volume2 v-if="preferences.enabled"/><VolumeX v-else/>
  </button>
  <Teleport to="body">
    <dialog ref="dialog" id="sound-settings" class="feedback-sheet" aria-labelledby="sound-title"
      @click.self="close" @cancel.prevent="close" data-cue="manual">
      <div>
        <header>
          <h2 id="sound-title"><AudioLines aria-hidden="true"/>音效与动效</h2>
          <button class="fx-close" aria-label="关闭设置" autofocus @click="close"><X/></button>
        </header>
        <div class="fx-control">
          <label><span>界面音效 <kbd v-if="!hiddenButton">Shift + M</kbd></span>
            <button role="switch" :aria-checked="preferences.enabled" aria-label="界面音效"
              :aria-keyshortcuts="hiddenButton?undefined:'Shift+M'" @click="toggleSound"></button>
          </label>
          <div class="fx-level">
            <Volume1 v-if="preferences.enabled" aria-hidden="true"/><VolumeX v-else aria-hidden="true"/>
            <input type="range" min="0" max="100" step="1" aria-label="音量" :aria-valuetext="preferences.volume+'%'"
              :value="preferences.volume" @input="volume" @change="play('tick')">
            <output>{{ preferences.volume }}%</output>
          </div>
          <label>悬停音效
            <button role="switch" :aria-checked="preferences.hover" aria-label="悬停音效" @click="hover"></button>
          </label>
          <label>减少动效
            <button role="switch" aria-label="减少动效" :aria-checked="prefersReduced||preferences.quiet"
              :disabled="prefersReduced" @click="motion"></button>
          </label>
          <small v-if="prefersReduced">已跟随系统减少动态效果。</small>
        </div>
        <section aria-label="试听音效" class="fx-samples">
          <p>单次试听<span v-if="!preferences.volume">调高音量后可试听</span></p>
          <div v-if="opened">
            <button v-for="sound in sounds" :key="sound.id" :class="{hit:auditioning===sound.id}" :disabled="!preferences.volume"
              :aria-label="'试听'+sound.label" @click="play(sound.id,true)">{{ sound.label }}</button>
          </div>
          <p class="fx-error" role="status" v-if="failed">无法播放音效，请检查浏览器声音权限。</p>
        </section>
      </div>
    </dialog>
  </Teleport>
</template>
