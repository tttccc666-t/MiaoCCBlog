import { onBeforeUnmount, reactive, ref } from 'vue'
import { play } from '../feedback'
import { request, RequestError, errorMessage } from '../http'

export interface Settings {
  name: string
  author: string
  tagline: string
  description: string
  about: string
  footer: string
  comments: boolean
  guestbook: boolean
  analytics: boolean
  audience: boolean
  notice: string
  noticeLink: string
  noticeUntil: number | null
  accent: 'mint'|'sakura'|'violet'
  perPage: number
  homeMoments: boolean
  homePages: boolean
  homeSeries: boolean
  homeFiles: boolean
  logo: string
  banner: string
  nightBanner: string
}
export interface ProfileLink { name: string; url: string; icon: string }
export interface AdminState {
  csrf: string
  authenticated: boolean
  epub: boolean
  mustChange: boolean
  username: string
  bookmark: number | null
  siteName: string
  logo: string
  config: Settings
  links: ProfileLink[]
  icons: Record<string,string>
  art: Record<string,string>
  categories: string[]
  security: {enabledAt: number|null; remaining: number}
  pending: number
}
export interface Post {
  id?: number
  revision?: number
  series_id: number
  seriesChange?: {from:number;to:number}
  title: string
  body: string
  slug: string
  category: string
  tags: string[]
  cover: string
  summary: string
  status: 'draft'|'published'
  pinned: boolean
  comments_enabled: boolean
  published_at: number | null
  updated_at?: number
}

const root = document.querySelector<HTMLElement>('#studio')!
export const state = reactive<AdminState>(JSON.parse(root.dataset.state!))
delete root.dataset.state
export const notice = reactive({ text: '', error: false })
export const expired = ref(false)
export const entry = location.pathname
let timer: number

export function notify(text: string, error = false) {
  clearTimeout(timer)
  Object.assign(notice, { text, error })
  if (!error) void play('confirm')
  timer = window.setTimeout(() => { notice.text = '' }, error ? 8500 : 3000)
}
export function report(error: unknown) {
  notify(errorMessage(error), true)
}
export async function api<T>(path: string, data?: object, signal?: AbortSignal, onStream?: (response:Response)=>Promise<T>, accept?:string) {
  try {
    return await request<T>(entry + '/api/' + path, data, state.csrf, signal, onStream, accept)
  } catch (error) {
    if (state.authenticated && error instanceof RequestError && [401, 403].includes(error.status)) {
      expired.value = true
    }
    throw error
  }
}
export async function refresh() {
  const next = await api<AdminState>('state')
  if (!next.authenticated || next.mustChange) {
    expired.value = true
    return false
  }
  Object.assign(state, next)
  expired.value = false
  return true
}
export const pendingUpload=ref<FileList>()
export async function upload(file: File) {
  if (file.size > 8388608) throw new Error('图片最大支持 8 MB。')
  const data = new FormData()
  data.append('image', file)
  return (await api<{url:string}>('upload', data)).url
}

// Keep the gesture hint separate from the server-verified HttpOnly cookie.
export function syncBookmark(until: number | null) {
  try {
    if (until) localStorage.setItem('miaocc-entry-until', String(until))
    else localStorage.removeItem('miaocc-entry-until')
  } catch { /* /me still works when localStorage is disabled. */ }
}
export const updatingBookmark=ref(false)
export async function rememberEntry(enabled:boolean) {
  if (updatingBookmark.value) return
  updatingBookmark.value=true
  try {
    const response=await api<{bookmark:number}>('bookmark',{enabled})
    state.bookmark=response.bookmark
    notify(enabled?'已记住入口，长按站点头像即可打开':'此浏览器已移除快捷入口')
  } catch(e) {report(e)}
  finally {updatingBookmark.value=false}
}

// Each open form protects its own unsaved input.
const guards=new Set<() => boolean>()
const modified=()=>Array.from(guards).some(check=>check())
export function useChanges(isModified: () => boolean) {
  guards.add(isModified)
  onBeforeUnmount(() => { guards.delete(isModified) })
}
export function canLeave() {
  return !modified() || confirm('尚有未保存的更改，确定离开吗？')
}
window.addEventListener('beforeunload', event => {
  if (modified()) {
    event.preventDefault()
    event.returnValue = true
  }
})
export function dateText(seconds: number) {
  return new Date(seconds * 1000 + 8 * 3600000).toISOString().slice(0,16).replace('T', ' ')
}
export const articleUrl = (slug: string) => '/post/' + encodeURIComponent(slug)

export interface Picture {
  id: number
  path: string
  name: string
  alt: string
  width: number
  height: number
  x:number
  y:number
  bytes: number
  created_at: number
}
export interface RestoredCopy {token:string;fingerprint:string}
export interface WorkCopy { token:string; post_id:number|null; title:string; saved_at:number }
export function humanSize(bytes:number) {
  if (bytes < 1024) return bytes + ' B'
  return bytes >= 1048576 ? (bytes/1048576).toFixed(1)+' MB' : Math.round(bytes/1024)+' KB'
}
export function localDate(value:string) {
  if (!value) return null
  const timestamp = Date.parse(value + '+08:00')
  if (Number.isNaN(timestamp)) throw new Error('时间无效，请重新填写。')
  return Math.trunc(timestamp/1000)
}
export function downloadText(name:string, data:string, type='text/plain') {
  const file = new Blob([data], {type:type+';charset=utf-8'})
  const link = document.createElement('a')
  link.href = URL.createObjectURL(file)
  link.download = name
  link.click()
  setTimeout(() => URL.revokeObjectURL(link.href), 30000)
}
