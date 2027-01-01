/** Excerpts and personal notes never leave the reader's browser. */
export interface Clip {
  key:string
  id:number
  slug:string
  title:string
  quote:string
  memo:string
  offset:number
  prefix:string
  suffix:string
  time:number
}
const store='miaocc-clips'
export const hrefForClip=(clip:Clip)=>'/post/'+encodeURIComponent(clip.slug)+'#clip-'+clip.key
export const newKey=()=>Array.from(crypto.getRandomValues(new Uint8Array(12)),x=>x.toString(16).padStart(2,'0')).join('')
export function clips():Clip[] {
  try {
    const entries:unknown=JSON.parse(localStorage.getItem(store)||'[]')
    if (!Array.isArray(entries)) return []
    return entries.filter(row=>row && Number.isInteger(row.id) && row.id>0 &&
      typeof row.key==='string' && /^[a-f0-9]{24}$/.test(row.key) &&
      typeof row.slug==='string' && /^[\p{L}\p{N}][\p{L}\p{N}_-]*$/u.test(row.slug) &&
      typeof row.title==='string' && typeof row.quote==='string' && row.quote.length>0 && row.quote.length<=600 &&
      typeof row.memo==='string' && row.memo.length<=1000 && Number.isSafeInteger(row.offset) &&
      typeof row.prefix==='string' && typeof row.suffix==='string' &&
      Number.isSafeInteger(row.time) && row.time>0 && row.time<8640000000000000)
  } catch {return []}
}
export function writeClip(item:Clip,remove=false) {
  const list=clips().filter(other=>other.key!==item.key)
  if (!remove) list.unshift(item)
  localStorage.setItem(store,JSON.stringify(list))
  return list
}

// Use text nodes instead of innerHTML indices. Syntax highlighting may split a
// code example into spans, and controls such as "copy" must not affect offsets.
function project(root:HTMLElement) {
  const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT)
  const nodes:{node:Text;start:number;end:number}[]=[]
  let text=''
  while (walker.nextNode()) {
    const node=walker.currentNode as Text
    if (!node.length || node.parentElement?.closest('button,[hidden],[aria-hidden=true]')) continue
    const start=text.length
    text+=node.data
    nodes.push({node,start,end:text.length})
  }
  return {text,nodes}
}
export function excerpt(root:HTMLElement,range:Range) {
  if (range.collapsed || !root.contains(range.commonAncestorContainer)) return
  const {text,nodes}=project(root)
  let first=-1,last=-1
  for (const {node,start,end} of nodes) {
    if (!range.intersectsNode(node)) continue
    if (first<0) first=start+(node===range.startContainer?range.startOffset:0)
    last=node===range.endContainer?start+range.endOffset:end
  }
  if (first<0 || first>=last) return
  const raw=text.slice(first,last)
  const quote=raw.trim()
  if (!quote.length || quote.length>600) return
  const offset=first+raw.length-raw.trimStart().length
  const prefix=text.slice(Math.max(0,offset-32),offset)
  const end=offset+quote.length
  return {quote,offset,prefix,suffix:text.slice(end,end+32)}
}
export function locate(root:HTMLElement,item:Clip) {
  const {text,nodes}=project(root)
  const {prefix,quote,suffix,offset}=item
  let at=text.indexOf(quote)
  if (at<0) return
  // Prefer surrounding context for repeated sentences, then the nearest index.
  let best=-1,score=-1
  for (;at>=0;at=text.indexOf(quote,at+1)) {
    const rank=Number(text.slice(Math.max(0,at-prefix.length),at)===prefix)+Number(text.startsWith(suffix,at+quote.length))
    if (rank>score || (rank===score && Math.abs(offset-at)<Math.abs(offset-best))) {
      score=rank
      best=at
    }
  }
  const start=nodes.find(n=>n.end>best)
  const end=nodes.find(n=>n.end>=best+quote.length)
  if (!start || !end) return
  const range=document.createRange()
  range.setStart(start.node,best-start.start)
  range.setEnd(end.node,best+quote.length-end.start)
  return range
}

export function exportClips(rows:Clip[]) {
  const literal=(value:string)=>value.replace(/([\\*_[\]#<>!|~{}])/g,'\\$1').replaceAll(String.fromCharCode(96),'\\'+String.fromCharCode(96))
  const data=rows.map(item=>{
    const link=location.origin+hrefForClip(item).split('#')[0]
    const title=literal(item.title.replace(/[\r\n]+/g,' '))
    const quote=literal(item.quote).split(/\r?\n/).map(s=>'> '+s).join('\n')
    return '## ['+title+']('+link+')\n\n'+new Date(item.time).toLocaleString('zh-CN')+'\n\n'+quote+(item.memo?'\n\n'+literal(item.memo):'')
  })
  const a=document.createElement('a')
  a.href=URL.createObjectURL(new Blob(['# 我的摘录\n\n'+data.join('\n\n---\n\n')+'\n'],{type:'text/markdown;charset=utf-8'}))
  a.download='我的摘录-'+new Date().toISOString().slice(0,10)+'.md'
  a.click()
  setTimeout(()=>URL.revokeObjectURL(a.href),30000)
}
