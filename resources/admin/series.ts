export const seriesState={draft:'草稿',ongoing:'连载中',complete:'已完结'}
export type SeriesStatus=keyof typeof seriesState
export interface SeriesOption {id:number; title:string; status:SeriesStatus}
export interface Chapter {
  id:number
  title:string
  slug:string
  status:'published'|'draft'
  published_at:number|null
  deleted_at:number|null
}
export const chapterLimit=500
export function chapterStatus(item:Chapter) {
  if (item.deleted_at) return '回收站'
  if (item.status==='draft' || !item.published_at) return '草稿'
  return item.published_at>Date.now()/1000?'定时':'已发布'
}
export const seriesPath=(slug:string)=>'/series/'+encodeURIComponent(slug)
