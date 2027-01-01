import { bookKey, isBook, type Book } from './shelf'
import { clipKey, isClip, type Clip } from './clips'

const format='miaocc-bookshelf'
const limit=16*1024*1024
export const areas=['saved','recent','clips'] as const
export type Area=typeof areas[number]
export interface Contents {saved:Book[]; recent:Book[]; clips:Clip[]}
export interface Backup extends Contents {exportedAt:number}
const keys={saved:bookKey('saved'),recent:bookKey('recent'),clips:clipKey}
type Raw=Record<Area,string|null>
export type Local={data:Contents;raw:Raw}
const invalid='文件格式不正确，请选择从书架导出的 JSON 备份。'
const byTime=(a:{time:number},b:{time:number})=>b.time-a.time

// Copy only the documented fields. Never use imported keys as localStorage names.
function parse(data:unknown):Contents {
  if (!data || typeof data!=='object') throw new Error(invalid)
  const {saved,recent,clips}=data as Contents
  function rows(items:unknown):Book[] {
    if (!Array.isArray(items)||items.length>50000) throw new Error(invalid)
    const seen=new Set<number>()
    return items.map(entry=>{
      if (!isBook(entry)||seen.has(entry.id)) throw new Error(invalid)
      const {id,title,slug,time,category,progress}=entry
      seen.add(id)
      return {id,title,slug,time,category,progress}
    })
  }
  if (!Array.isArray(clips)||clips.length>50000||!Array.isArray(recent)||recent.length>60) throw new Error(invalid)
  const seen=new Set<string>()
  return {saved:rows(saved),recent:rows(recent),clips:clips.map(entry=>{
    if (!isClip(entry)||seen.has(entry.key)) throw new Error(invalid)
    const {id,key,title,slug,time,offset,prefix,suffix,quote,memo}=entry
    seen.add(key)
    return {id,key,title,slug,time,offset,prefix,suffix,quote,memo}
  })}
}

export function readLocal():Local {
  try {
    const raw={saved:localStorage.getItem(keys.saved),recent:localStorage.getItem(keys.recent),clips:localStorage.getItem(keys.clips)}
    return {raw,data:parse({saved:JSON.parse(raw.saved??'[]'),recent:JSON.parse(raw.recent??'[]'),clips:JSON.parse(raw.clips??'[]')})}
  } catch {
    throw new Error('无法完整读取本机书架，请检查浏览器中的站点数据与存储权限。')
  }
}

export async function readBackup(file:File):Promise<Backup> {
  if (file.size>limit) throw new Error('文件过大，请选择小于 16 MB 的备份。')
  let value
  try {value=JSON.parse(new TextDecoder('utf-8',{fatal:true}).decode(await file.arrayBuffer()))}
  catch {throw new Error(invalid)}
  if (value?.format!==format||value.version!==1||!Number.isSafeInteger(value.exportedAt)
      ||value.exportedAt<=0||value.exportedAt>=8640000000000000) throw new Error(invalid)
  if (value.origin!==location.origin) throw new Error('这份备份来自其他站点，无法合并到当前书架。')
  return {...parse(value),exportedAt:value.exportedAt}
}

export function downloadBackup(data:Contents,chosen:Record<Area,boolean>) {
  const backup={format,version:1,origin:location.origin,exportedAt:Date.now(),
    saved:chosen.saved?data.saved:[],recent:chosen.recent?data.recent:[],clips:chosen.clips?data.clips:[]}
  const file=new Blob([JSON.stringify(backup)],{type:'application/json'})
  if (file.size>limit) throw new Error('内容超出 16 MB，请分批导出。')
  const link=document.createElement('a')
  link.href=URL.createObjectURL(file)
  link.download='miaocc-bookshelf-'+new Date().toISOString().slice(0,10)+'.json'
  link.click()
  setTimeout(()=>URL.revokeObjectURL(link.href),30000)
}

export function merge(local:Contents,incoming:Contents,chosen:Record<Area,boolean>,useBackup:boolean) {
  let conflicts=0
  let skipped=0
  let omitted=0
  function combine(key:'saved'|'recent') {
    if (!chosen[key]||!incoming[key].length) return local[key]
    const items=new Map(local[key].map(item=>[item.id,item]))
    for (const item of incoming[key]) {
      const existing=items.get(item.id)
      if (!existing||existing.time<item.time) items.set(item.id,item)
    }
    const list=Array.from(items.values()).sort(byTime)
    if (key==='recent'&&list.length>60) {
      omitted=list.length-60
      return list.slice(0,60)
    }
    return list
  }
  const notes=new Map(local.clips.map(item=>[item.key,item]))
  if (chosen.clips) for (const item of incoming.clips) {
    const existing=notes.get(item.key)
    if (!existing) notes.set(item.key,item)
    else if (existing.id!==item.id||existing.quote!==item.quote) skipped++
    else if (existing.memo!==item.memo) {
      conflicts++
      if (useBackup) {
        notes.set(item.key,{...existing,memo:item.memo})
      }
    }
  }
  const data={saved:combine('saved'),recent:combine('recent'),
    clips:chosen.clips&&incoming.clips.length?Array.from(notes.values()).sort(byTime):local.clips}
  const changed=areas.filter(key=>JSON.stringify(local[key])!==JSON.stringify(data[key]))
  return {data,changed,conflicts,omitted,skipped}
}

export function commit(local:Local,plan:ReturnType<typeof merge>) {
  const writes:Area[]=[]
  try {
    if (areas.some(key=>localStorage.getItem(keys[key])!==local.raw[key])) return false
    for (const key of plan.changed) {
      localStorage.setItem(keys[key],JSON.stringify(plan.data[key]))
      writes.push(key)
    }
  } catch {
    // Each setItem is atomic. Restore earlier keys if the next one hit a quota.
    try {
      for (const key of writes.reverse()) {
        const previous=local.raw[key]
        if (previous===null) localStorage.removeItem(keys[key])
        else localStorage.setItem(keys[key],previous)
      }
    } catch {throw new Error('浏览器拒绝恢复部分记录，请检查书架并保留原始备份。')}
    throw new Error('未能合并，原书架已保留。请检查浏览器的存储权限和剩余空间。')
  }
  return true
}
