import { diffChars, diffLines } from 'diff'

export type Section = {common:string} | {removed:string;added:string}
export function compare(original:string, result:string):Section[] {
  // Bound the work for long articles and translations. Preserve every code point on both sides.
  const chars=original.length+result.length<=48000
    ?diffChars(original,result,{timeout:45,maxEditLength:700}):undefined
  const changes=chars || diffLines(original,result,{timeout:40,maxEditLength:500})
  if (!changes) return [{removed:original,added:result}]
  const sections:Section[]=[]
  for (const part of changes) {
    if (!part.added && !part.removed) {
      sections.push({common:part.value})
    } else {
      let last=sections.at(-1)
      if (!last || 'common' in last) {
        last={removed:'',added:''}
        sections.push(last)
      }
      if (part.added) last.added+=part.value
      else last.removed+=part.value
    }
  }
  return sections
}

export function assemble(parts:Section[], skipped:Set<number>) {
  return parts.map((s,i)=>'common' in s?s.common:skipped.has(i)?s.removed:s.added).join('')
}

// An advisory, local check for details a rewrite should normally preserve.
// Skip numbers inside code and URLs so a single edit produces one useful warning.
const kinds=['代码','链接','数字'] as const
export function literals(text:string) {
  const items:Record<typeof kinds[number],string[]>={'代码':[],'链接':[],'数字':[]}
  let fence=''
  for (const line of text.split('\n')) {
    const boundary=line.match(/^ {0,3}(\x60{3,}|~{3,})/)?.[1]
    if (fence || boundary) {
      items.代码.push(line)
      if (!fence) fence=boundary!
      else if (boundary?.startsWith(fence) && line.trim()===boundary) fence=''
      continue
    }
    const tokens=/(\x60[^\x60]+\x60)|\]\(\s*<?([^\s)>]+)|((?:https?:\/\/|mailto:)[^\s<>()，。；！？、”’]+)/gi
    const prose=line.replace(tokens,(_,code,href,url)=>{
      if (code) items.代码.push(code)
      else items.链接.push(href || url)
      return ' '
    })
    for (const match of prose.matchAll(/[+-]?\d+(?:[.,:]\d+)*[%％]?/g)) items.数字.push(match[0])
  }
  return items
}
export function changedLiterals(before:ReturnType<typeof literals>,text:string) {
  const after=literals(text)
  return kinds.flatMap(kind=>{
    const left=before[kind],right=after[kind]
    let i=0
    while (i<left.length && left[i]===right[i]) i++
    if (i===left.length && i===right.length) return []
    return [{kind,before:left[i],after:right[i]}]
  })
}
