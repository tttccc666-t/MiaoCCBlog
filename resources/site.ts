import { createApp } from 'vue'
import Tools from './components/Tools.vue'
import MessageForm from './components/MessageForm.vue'
import ArticleTools from './components/ArticleTools.vue'
import '@fontsource/orbitron/latin-900.css'
import '@fontsource/space-grotesk/latin-700.css'
import './styles/base.css'
import './styles/site.css'
import './styles/reader.css'

const controls = document.querySelector<HTMLElement>('#site-tools')
if (controls) createApp(Tools, {nav: JSON.parse(controls.dataset.nav!), active: controls.dataset.active}).mount(controls)
const form = document.querySelector<HTMLElement>('#message-form')
if (form) createApp(MessageForm, {post: Number(form.dataset.post) || null}).mount(form)
const actions = document.querySelector<HTMLElement>('#post-actions')
if (actions) createApp(ArticleTools, {post: Number(actions.dataset.post)}).mount(actions)
const details = document.querySelector<HTMLDetailsElement>('.more-links')
if (details) {
  document.addEventListener('click', (event) => {
    if (!details.contains(event.target as Node)) details.open = false
  })
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && details.open) {
      details.open = false
      details.querySelector('summary')?.focus()
    }
  })
}
document.querySelectorAll<HTMLElement>('.prose pre').forEach(pre => {
  const code = pre.querySelector('code')
  if (!code) return
  const copy = document.createElement('button')
  copy.type = 'button'
  copy.className = 'copy-code'
  copy.textContent = '复制'
  copy.addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(code.innerText)
      copy.textContent = '已复制'
    } catch {
      const range = new Range()
      range.selectNodeContents(code)
      window.getSelection()?.removeAllRanges()
      window.getSelection()?.addRange(range)
      copy.textContent = '已选中'
    }
    setTimeout(() => copy.textContent = '复制', 2000)
  })
  pre.append(copy)
})
if (document.querySelector('.prose pre code[class*=language-]')) {
  import('./syntax').then(({highlight}) => highlight())
}
