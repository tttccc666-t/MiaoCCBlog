import { h, render, type Directive } from 'vue'
import FileCard from './components/FileCard.vue'
import { shareUrl } from './filetrans'

export function mountCards(root:ParentNode) {
  const cards=Array.from(root.querySelectorAll<HTMLElement>('[data-filetrans]'))
  function enhance(el:HTMLElement) {
    const a=el.querySelector('a')
    const url=shareUrl(a?.getAttribute('href')||'')
    if (!url || !el.isConnected) return
    const text=(a?.textContent||'').trim()
    const label=el.dataset.label ?? (shareUrl(text) || text==='文件分享' ? '' : text)
    el.replaceChildren()
    render(h(FileCard,{url,label,note:el.dataset.note,pinned:el.hasAttribute('data-pinned')}),el)
  }
  const observer='IntersectionObserver' in window ? new IntersectionObserver(entries=>{
    for (const item of entries) {
      if (!item.isIntersecting) continue
      observer?.unobserve(item.target)
      enhance(item.target as HTMLElement)
    }
  },{rootMargin:'200px'}) : null
  cards.forEach(el=>observer ? observer.observe(el) : enhance(el))
  return ()=>{
    observer?.disconnect()
    for (const card of cards) render(null,card)
  }
}

// v-html replaces the preview subtree while typing in split view.
const cleanups=new WeakMap<HTMLElement,()=>void>()
export const vFileCards:Directive<HTMLElement,string>={
  mounted(el) {cleanups.set(el,mountCards(el))},
  updated(el,binding) {
    if (binding.value===binding.oldValue) return
    cleanups.get(el)?.()
    cleanups.set(el,mountCards(el))
  },
  beforeUnmount(el) {cleanups.get(el)?.();cleanups.delete(el)},
}
