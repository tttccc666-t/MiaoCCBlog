/** Textarea offsets (UTF-16) are used for all edits, including undo and multi-line selections. */
export interface Selection {value:string;start:number;end:number}
export type Style='bold'|'italic'|'strike'|'code'
export type Block='h2'|'h3'|'quote'|'bullet'|'number'|'task'|'indent'|'outdent'
export const selected=(s:Selection)=>s.value.slice(s.start,s.end)
export function replace(s:Selection,text:string,start=text.length,end=start):Selection {
  return {value:s.value.slice(0,s.start)+text+s.value.slice(s.end),start:s.start+start,end:s.start+end}
}
const tick=String.fromCharCode(96)
function fence(text:string,min:number) {
  const runs=text.match(/\x60+/g) || []
  return tick.repeat(runs.reduce((n,run)=>Math.max(n,run.length+1),min))
}

export function inline(s:Selection,style:Style) {
  const text=selected(s)
  let mark={bold:'**',italic:'*',strike:'~~',code:tick}[style]
  const example={bold:'粗体文字',italic:'斜体文字',strike:'删除文字',code:'代码'}[style]
  const left=s.value.slice(0,s.start),right=s.value.slice(s.end)
  if (style==='code') mark=fence(text,1)
  const pad=style==='code' && (text.startsWith(tick)||text.endsWith(tick))?' ':''
  const prefix=mark+pad, suffix=pad+mark
  const around=left.endsWith(prefix) && right.startsWith(suffix)
  const stars=(v:string)=>(v.match(/^\*+/)?.[0].length||0)
  if (around && (style!=='italic' || stars(right)%2)) {
    return replace({...s,start:s.start-prefix.length,end:s.end+suffix.length},text,0,text.length)
  }
  if (style==='code' && text.startsWith(tick)) {
    const run=text.match(/^\x60+/)![0]
    if (text.length>run.length*2 && text.endsWith(run) && !text.slice(run.length,-run.length).includes(run)) {
      const inner=text.slice(run.length,-run.length).replace(/^ (.*\S.*) $/s,'$1')
      return replace(s,inner,0,inner.length)
    }
  }
  if (text.length>mark.length*2 && text.startsWith(mark) && text.endsWith(mark) &&
      (style!=='italic' || stars(text)%2)) {
    const inner=text.slice(mark.length,-mark.length)
    return replace(s,inner,0,inner.length)
  }
  const value=text||example
  const before=style==='code'?0:value.length-value.trimStart().length
  const middle=style==='code'?value:value.trim()||example
  const after=style==='code'||!value.trim()?'':value.slice(value.trimEnd().length)
  const start=before+prefix.length
  return replace(s,value.slice(0,before)+prefix+middle+suffix+after,start,start+middle.length)
}

function lines(s:Selection) {
  const start=s.value.slice(0,s.start).lastIndexOf('\n')+1
  const offset=s.end>s.start && s.value[s.end-1]==='\n'?s.end-1:s.end
  const end=s.value.indexOf('\n',offset)
  return {...s,start,end:end<0?s.value.length:end}
}
const listPrefix=/^(?:[-+*] +(?:\[[ xX]\] +)?|\d{1,9}[.)] +)/
const prefixes={
  h2:/^## +/,h3:/^### +/,quote:/^> ?/,bullet:/^[-+*] +(?!\[[ xX]\] )/,number:/^\d{1,9}[.)] +/,task:/^[-+*] +\[[ xX]\] +/,
}
export function block(s:Selection,style:Block) {
  const span=lines(s)
  const source=selected(span)
  const rows=source.split('\n')
  const plain=rows.filter(row=>row.trim())
  const remove=style!=='indent' && style!=='outdent' && plain.length>0 && plain.every(row=>prefixes[style].test(row.trimStart()))
  let count=0
  const body=rows.map(row=>{
    if (rows.length>1 && !row.trim()) return row
    if (style==='indent') return '  '+row
    if (style==='outdent') return row.replace(/^(?: {1,2}|\t)/,'')
    const text=row.trimStart(),indent=row.slice(0,row.length-text.length)
    if (remove) return indent+text.replace(prefixes[style],'')
    if (style==='quote') return indent+(text.startsWith('> ')?text:'> '+text)
    if (style==='h2'||style==='h3') return (style==='h2'?'## ':'### ')+text.replace(/^#{1,6} +/,'')
    const marker=style==='task'?(/^[*+-] +\[[xX]\] /.test(text)?'- [x] ':'- [ ] '):style==='number'?++count+'. ':'- '
    return indent+marker+text.replace(listPrefix,'')
  }).join('\n')
  if (s.start===s.end) {
    const caret=Math.max(0,s.start-span.start+body.length-source.length)
    return replace(span,body,caret)
  }
  return replace(span,body,0,body.length)
}

export function paragraph(s:Selection,text:string,focus='') {
  const before=s.value.slice(0,s.start),after=s.value.slice(s.end)
  const lead=!before||before.endsWith('\n\n')?'':before.endsWith('\n')?'\n':'\n\n'
  const tail=after.startsWith('\n\n')?'':after.startsWith('\n')?'\n':'\n\n'
  const snippet=lead+text+tail
  const at=focus?snippet.indexOf(focus):-1
  return at<0?replace(s,snippet):replace(s,snippet,at,at+focus.length)
}
export function codeBlock(s:Selection,language='') {
  const content=selected(s)||'在这里输入代码'
  const mark=fence(content,3)
  return paragraph(s,mark+language+'\n'+content+'\n'+mark,content)
}
export function footnote(s:Selection) {
  let n=1
  const names=new Set(Array.from(s.value.matchAll(/\[\^(\d+)\]/g),m=>Number(m[1])))
  while (names.has(n)) n++
  const marker='[^'+n+']'
  const main=replace(s,selected(s)+marker)
  const text=main.value.trimEnd()+'\n\n'+marker+': '
  return {value:text+'注释内容',start:text.length,end:text.length+4}
}
export function inFence(source:string) {
  let mark=''
  for (const line of source.split('\n')) {
    const run=line.match(/^ {0,3}(\x60{3,}|~{3,})(.*)$/)
    if (!run) continue
    if (!mark) mark=run[1]
    else if (run[1].startsWith(mark) && !run[2].trim()) mark=''
  }
  return !!mark
}
export function continueLine(s:Selection) {
  if (s.start!==s.end) return
  const before=s.value.slice(0,s.start)
  const line=before.slice(before.lastIndexOf('\n')+1)
  const match=/^([ \t]*(?:> *)*)(?:([-+*] +)(\[[ xX]\] +)?|(\d{1,9})([.)]) +)?(.*)$/.exec(line)
  if (!match) return
  const [,indent,bullet,task,n,punctuation,text]=match
  if (!bullet && !n && !indent.includes('>')) return
  if (inFence(before)) return
  if (!text.trim() && !s.value.slice(s.end).split('\n',1)[0].trim()) {
    const keep=bullet||n?indent.replace(/[ \t]+$/,''):indent.replace(/> *$/,'')
    return replace({...s,start:s.start-line.length},keep)
  }
  const prefix=bullet?bullet+(task?'[ ] ':''):n?(Number(n)+1)+punctuation+' ':''
  return replace(s,'\n'+indent+prefix)
}
export function toggleTask(s:Selection) {
  const span=lines(s)
  const source=selected(span)
  const re=/^(\s*[-*+] +\[)([ xX])(\] )/gm
  if (!re.test(source)) return block(s,'task')
  const value=source.replace(re,(_,before,v,after)=>before+(v===' '?'x':' ')+after)
  return {...s,value:replace(span,value).value}
}
export function linkLabel(text:string) {
  return text.trim().replace(/\s+/g,' ').replace(/([\\[\]*_\x60<>~&])/g,'\\$1')
}
export function linkUrl(value:string) {
  const url=value.trim()
  if (!url || /[\s\\<>\u0000-\u001f]/.test(url) || !/^(?:https?:\/\/|\/(?!\/)|#)/i.test(url)) return ''
  try {
    const target=new URL(url,'https://example.org')
    if (target.username||target.password) return ''
    return url.replace(/\(/g,'%28').replace(/\)/g,'%29')
  } catch {return ''}
}

export function table(rows:string[][]) {
  const cells=(line:string[])=>'| '+line.map(value=>value.trim().replace(/\\/g,'\\\\').replace(/\|/g,'\\|').replace(/[\r\n]+/g,' ')).join(' | ')+' |'
  return [cells(rows[0]),cells(rows[0].map(()=>'---')),...rows.slice(1).map(cells)].join('\n')
}
