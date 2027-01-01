export type EntryKind = 'page'|'moment'
export interface LinkCard {title:string;url:string;description:string;image:string}
export interface Entry {
  id?:number
  revision?:number
  kind:EntryKind
  title:string
  slug:string
  body:string
  cover:string
  position:number
  cards:LinkCard[]
  published_at:number|null
}
export interface EntryRow extends Omit<Entry,'cards'|'body'|'cover'> {
  id:number
  revision:number
  excerpt:string
  updated_at:number
}
export interface EntryCopy {token:string;entry_id:number|null;title:string;saved_at:number}
export interface EntryVersion {revision:number;title:string;saved_at:number}
export const entryPath=(item:Pick<Entry,'kind'|'id'|'slug'>)=>item.kind==='page'?'/page/'+encodeURIComponent(item.slug):'/moments/'+item.id
export const entryLabel=(kind:EntryKind)=>kind==='page'?'独立页面':'说说'
export function entryState(stamp:number|null,now=Date.now()/1000) {
  return !stamp?'draft':stamp>now?'scheduled':'published'
}
export const stateLabels={published:'已发布',draft:'草稿',scheduled:'定时'}
export function blankEntry(kind:EntryKind):Entry {
  return {kind,body:'',title:'',slug:'',position:0,cards:[],cover:'',published_at:null}
}
export const entryLimit=(kind:EntryKind)=>kind==='page'?100000:5000
