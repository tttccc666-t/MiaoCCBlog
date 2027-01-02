import { createApp } from 'vue'
import { play } from './feedback'
import { siteInteraction } from './interaction'
import { controlSound } from './controlSound'
import Tools from './components/Tools.vue'
import MessageForm from './components/MessageForm.vue'
import { bindPreference, skipView } from './visitPreference'
import '@fontsource/orbitron/latin-900.css'
import '@fontsource/space-grotesk/latin-700.css'
import './styles/base.css'
import './styles/feedback.css'
import './styles/site.css'
import './styles/reader.css'
import './styles/series.css'
import './styles/community.css'
import './styles/home.css'
import './styles/sky.css'
import './styles/motion.css'

const review = document.getElementById('review-reader')
if (!review && document.querySelector('[data-filetrans]')) {
  import('./fileCards').then(({mountCards})=>mountCards(document))
}
if (review) {
  // The secret only enters a same-origin POST, never a page URL on the server or a local shelf.
  let secret=location.hash.slice(1)
  history.replaceState(null,'',location.pathname)
  const takeKey=()=>{const key=secret;secret='';return key}
  import('./components/ReviewReader.vue').then(({default:ReviewReader})=>{
    createApp(ReviewReader,{takeKey}).mount(review)
  }).catch(()=>{secret='';review.textContent='试读组件未能加载，请稍后从原链接重试。'})
}
const series = document.querySelector<HTMLElement>('[data-series-reader]')
if (series) import('./series').then(({showProgress}) => showProgress(series))
const directory=document.querySelector<HTMLDetailsElement>('.chapter-nav')
directory?.addEventListener('toggle',()=>{
  if (!directory.open) return
  const nav=directory.querySelector('nav')
  const current=nav?.querySelector('[aria-current]')
  if (nav && current) nav.scrollTop+=current.getBoundingClientRect().top-nav.getBoundingClientRect().top-nav.clientHeight/3
})
const controls = document.querySelector<HTMLElement>('#site-tools')
if (controls) createApp(Tools, {nav: JSON.parse(controls.dataset.nav!), active: controls.dataset.active}).mount(controls)
controlSound()
siteInteraction()
const form = document.querySelector<HTMLElement>('#message-form')
if (form) createApp(MessageForm, {post: Number(form.dataset.post) || null}).mount(form)
const actions = document.querySelector<HTMLElement>('#post-actions')
if (actions) import('./components/ArticleTools.vue').then(({default:ArticleTools}) => {
  createApp(ArticleTools, {post:Number(actions.dataset.post), slug:actions.dataset.slug, category:actions.dataset.category}).mount(actions)
})
if (document.getElementById('bookshelf')) import('./components/Bookshelf.vue').then(({default:Bookshelf}) => createApp(Bookshelf).mount('#bookshelf'))
const images = Array.from(document.querySelectorAll<HTMLImageElement>('.prose img, .article-cover')).filter(item=>!item.closest('a'))
if (images.length) import('./components/Lightbox.vue').then(({default:Lightbox}) => {
  createApp(Lightbox, {images}).mount(document.body.appendChild(document.createElement('div')))
})
document.querySelectorAll<HTMLDetailsElement>('.more-links,.extra-pages').forEach(details => {
  document.addEventListener('click', (event) => {
    if (!details.contains(event.target as Node)) details.open = false
  })
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && details.open) {
      details.open = false
      details.querySelector('summary')?.focus()
      void play('snap')
    }
  })
})
document.querySelectorAll<HTMLElement>('.prose pre').forEach(pre => {
  const code = pre.querySelector('code')
  if (!code) return
  const copy = document.createElement('button')
  copy.type = 'button'
  copy.className = 'copy-code'
  copy.dataset.cue='manual'
  copy.textContent = '复制'
  copy.addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(code.innerText)
      copy.textContent = '已复制'
      void play('drop')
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

const note = document.querySelector<HTMLElement>('.home-notice')
if (note) {
  try { note.hidden = localStorage.getItem('miaocc-notice') === note.dataset.note } catch { /* visible */ }
  const close = note.querySelector('button')!
  close.hidden = false
  close.addEventListener('click', () => {
    note.hidden = true
    void play('snap')
    try { localStorage.setItem('miaocc-notice',note.dataset.note!) } catch { /* one visit only */ }
  })
}

async function copyUrl(url: string, label: HTMLElement) {
  try {
    await navigator.clipboard.writeText(url)
    const text = label.dataset.before || label.textContent
    label.dataset.before = text || ''
    label.textContent = '已复制'
    void play('drop')
    setTimeout(() => { label.textContent = text }, 2000)
  } catch { window.prompt('复制链接', url) }
}

document.querySelectorAll<HTMLButtonElement>('.copy-feed').forEach(button => {
  button.hidden = false
  button.dataset.cue='manual'
  const select=button.form?.querySelector('select')
  const label=button.querySelector('span')!
  select?.addEventListener('change',()=>{label.textContent='复制'})
  button.addEventListener('click',() => {
    const feed=select?.selectedOptions[0]?.dataset.feed || button.dataset.feed
    if (feed) void copyUrl(new URL(feed,location.origin).href,label)
  })
})
document.querySelectorAll<HTMLElement>('#article-body :is(h1,h2,h3,h4)[id]').forEach(heading => {
  const copy = document.createElement('button')
  copy.type = 'button'
  copy.setAttribute('aria-label','复制章节链接 · ' + heading.textContent)
  copy.className = 'copy-anchor'
  copy.dataset.cue='manual'
  copy.textContent = '#'
  copy.title = '复制本节链接'
  copy.addEventListener('click', () => copyUrl(location.origin + location.pathname + '#' + encodeURIComponent(heading.id),copy))
  heading.append(copy)
})
// Classify the referring site in the browser. No URL or hostname is included in the counter.
function visitChannel() {
  if (!document.referrer) return 'direct'
  try {
    const {hostname}=new URL(document.referrer)
    if (hostname===location.hostname) return 'internal'
    if (/(^|\.)(baidu\.com|google\.(com|com\.hk|co\.jp|cn|co\.uk)|bing\.com|sogou\.com|so\.com|duckduckgo\.com|yahoo\.com|yandex\.(ru|com))$/.test(hostname)) return 'search'
    if (/(^|\.)(bilibili\.com|b23\.tv|weibo\.(com|cn)|qq\.com|weixin\.com|zhihu\.com|douyin\.com|xiaohongshu\.com|t\.co|x\.com|twitter\.com|facebook\.com|reddit\.com|mastodon\.social)$/.test(hostname)) return 'social'
    if (/(^|\.)(github\.com|gitlab\.com|gitee\.com|v2ex\.com|stackoverflow\.com|csdn\.net|juejin\.cn)$/.test(hostname)) return 'tech'
    return 'external'
  } catch {return 'direct'}
}

// Count a visible page once, without sending search strings or creating reader identifiers.
const { section, target } = document.body.dataset
const preference=document.querySelector<HTMLElement>('[data-visit-choice]')
if (preference) bindPreference(preference)
if (section && !skipView()) {
  let timer: ReturnType<typeof setTimeout>
  const schedule = () => {
    clearTimeout(timer)
    if (document.visibilityState !== 'visible') return
    timer = setTimeout(() => {
      document.removeEventListener('visibilitychange',schedule)
      if (skipView() || document.visibilityState!=='visible') return
      const channel=document.body.hasAttribute('data-audience')?visitChannel():undefined
      void fetch('/api/view',{method:'POST',mode:'same-origin',credentials:'omit',referrerPolicy:'origin',keepalive:true,
        headers:{'Content-Type':'application/json','X-Miao-Request':'1'},
        body:JSON.stringify({section,target:Number(target),channel})}).catch(()=>{})
    },2000)
  }
  document.addEventListener('visibilitychange',schedule)
  schedule()
}
