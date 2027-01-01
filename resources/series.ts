import { books } from './shelf'

// Resume from the same 60-entry history as the bookshelf. No separate reader identifier.
export function showProgress(root: HTMLElement) {
  const links = Array.from(root.querySelectorAll<HTMLAnchorElement>('[data-chapter-id]'))
  const start = root.querySelector<HTMLAnchorElement>('[data-series-start]')!
  const status = root.querySelector<HTMLElement>('.series-read')!
  const filters = root.querySelector<HTMLElement>('.chapter-filter')
  const search = filters?.querySelector<HTMLInputElement>('[type=search]')
  const hideRead = filters?.querySelector<HTMLInputElement>('[type=checkbox]')
  const matches = root.querySelector<HTMLElement>('.chapter-match')
  const titles = links.map(link => link.querySelector('strong')!.textContent!.toLocaleLowerCase())
  function filter() {
    if (!matches || !search || !hideRead) return
    const q = search.value.trim().toLocaleLowerCase()
    let shown = 0
    links.forEach((link,i) => {
      const hit = titles[i].includes(q) || String(i+1).padStart(2,'0') === q || String(i+1) === q
      const visible = hit && !(hideRead.checked && link.classList.contains('read'))
      link.parentElement!.hidden = !visible
      if (visible) shown++
    })
    matches.hidden = !q && !hideRead.checked
    matches.textContent = shown ? '显示 '+shown+' / '+links.length+' 篇' : '没有匹配的章节。'
  }
  function refresh() {
    const history = new Map(books('recent').map(item=>[item.id,item]))
    let done = 0
    let resume = -1
    let latest = 0
    let lastRead = -1
    let finished = 0
    const unread:number[] = []
    links.forEach((link, i) => {
      const book = history.get(Number(link.dataset.chapterId))
      const value = book?.progress ?? 0
      const complete = value >= 98
      const partial = value >= 5 && !complete
      if (complete) {
        done++
        if (book && book.time > finished) { finished=book.time;lastRead=i }
      } else unread.push(i)
      if (partial && book && book.time > latest) {
        latest = book.time
        resume = i
      }
      link.querySelector('.chapter-position')!.textContent = complete ? '已读' : partial ? '读到 ' + value + '%' : ''
      link.hash = partial ? 'resume' : ''
      link.classList.toggle('read',complete)
    })
    const target = resume >= 0 ? resume : (unread.find(i=>i>lastRead) ?? unread[0] ?? 0)
    status.hidden = !done && resume < 0
    status.textContent = links.length>60 ? '最近读完 '+done+' 篇' : '已读 ' + done + ' / ' + links.length + ' 篇'
    start.href = links[target].href
    start.querySelector('span')!.textContent = !unread.length ? '重新阅读' : done || resume >= 0 ? '继续读第 ' + (target+1) + ' 篇' : '从第一篇读起'
    filter()
  }
  if (filters) {
    filters.hidden = false
    search?.addEventListener('input',filter)
    hideRead?.addEventListener('change',filter)
  }
  refresh()
  window.addEventListener('pageshow',refresh)
  window.addEventListener('storage',refresh)
}
