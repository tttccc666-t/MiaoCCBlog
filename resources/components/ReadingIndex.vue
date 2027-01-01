<script setup lang="ts">
import { nextTick, ref, onBeforeUnmount, onMounted } from 'vue'
import { ListTree } from '@lucide/vue'
import { play } from '../feedback'

const props=defineProps<{progress:number}>()
const outline=Array.from(document.querySelectorAll<HTMLAnchorElement>('.post .outline nav a')).flatMap(a=>{
  const heading=document.getElementById(decodeURIComponent(a.hash.slice(1)))
  return heading ? [{heading,label:a.textContent,href:a.hash,level:a.className}]:[]
})
const wide=matchMedia('(min-width: 1320px)')
const active=ref(0)
const nav=ref<HTMLElement>()
let frame=0
let observer:ResizeObserver|undefined
function read() {
  frame=0
  const list=nav.value
  if (!list || !list.clientHeight) return
  let start=0,end=outline.length
  // The reading line is just below the 26px scroll margin, even on tall screens.
  const edge=48
  // Look up the current heading in document order without measuring the entire article.
  while(start<end) {
    const index=(start+end)>>>1
    if (outline[index].heading.getBoundingClientRect().top<=edge) start=index+1
    else end=index
  }
  let index=Math.max(0,start-1)
  // The end of the text can be visible long before the last heading reaches the top.
  // At the end of the page an anchor may be unable to scroll any farther.
  if (scrollY+innerHeight>=document.documentElement.scrollHeight-1) {
    const target=outline.findIndex(item=>item.heading.matches(':target') && item.heading.getBoundingClientRect().top>=0)
    if (target>=0) index=target
    else if (scrollY>0) index=outline.length-1
  }
  if (active.value===index) return
  active.value=index
  const link=list.children[index] as HTMLElement
  if (link.offsetTop<list.scrollTop || link.offsetTop+link.clientHeight>list.scrollTop+list.clientHeight) {
    list.scrollTop=link.offsetTop-list.clientHeight/3
  }
}
function schedule() {
  if (!frame && wide.matches) frame=requestAnimationFrame(read)
}
onMounted(()=>{
  if (!outline.length) return
  observer=new ResizeObserver(schedule)
  observer.observe(document.getElementById('article-body')!)
  window.addEventListener('resize',schedule)
  window.addEventListener('hashchange',schedule)
  window.addEventListener('scroll',schedule,{passive:true})
  nextTick(schedule)
})
onBeforeUnmount(()=>{
  observer?.disconnect()
  cancelAnimationFrame(frame)
  window.removeEventListener('resize',schedule)
  window.removeEventListener('hashchange',schedule)
  window.removeEventListener('scroll',schedule)
})
</script>
<template>
  <Teleport to=".post" v-if="outline.length">
    <aside class="side-outline">
      <div>
        <div class="index-head"><ListTree/>文章目录 <span>{{ Math.round(progress*100) }}%</span></div>
        <div class="index-meter" aria-hidden="true"><div :style="{transform:'scaleX('+progress+')'}"></div></div>
        <nav ref="nav" aria-label="文章目录">
          <a v-for="(item,i) in outline" :key="item.href" :href="item.href" :class="item.level" @click="play('tap')"
             :aria-current="active===i?'location':undefined">{{ item.label }}</a>
        </nav>
      </div>
    </aside>
  </Teleport>
</template>
