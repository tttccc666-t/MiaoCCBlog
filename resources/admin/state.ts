import { onBeforeUnmount, reactive, ref } from 'vue'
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
  perPage: number
  logo: string
  banner: string
  nightBanner: string
}
export interface ProfileLink { name: string; url: string; icon: string }
export interface AdminState {
  csrf: string
  authenticated: boolean
  mustChange: boolean
  username: string
  siteName: string
  logo: string
  config: Settings
  links: ProfileLink[]
  icons: Record<string,string>
  art: Record<string,string>
  categories: string[]
  pending: number
}
export interface Post {
  id?: number
  revision?: number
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
  timer = window.setTimeout(() => { notice.text = '' }, error ? 8500 : 3000)
}
export function report(error: unknown) {
  notify(errorMessage(error), true)
}
export async function api<T>(path: string, data?: object, signal?: AbortSignal) {
  try {
    return await request<T>(entry + '/api/' + path, data, state.csrf, signal)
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
export async function upload(file: File) {
  if (file.size > 8388608) throw new Error('图片最大支持 8 MB。')
  const data = new FormData()
  data.append('image', file)
  return (await api<{url:string}>('upload', data)).url
}

// Only the active panel registers a guard. Editors never write private text to localStorage.
let modified: (() => boolean) | undefined
export function useChanges(isModified: () => boolean) {
  modified = isModified
  onBeforeUnmount(() => {
    if (modified === isModified) modified = undefined
  })
}
export function canLeave() {
  return !modified?.() || confirm('尚有未保存的更改，确定离开吗？')
}
window.addEventListener('beforeunload', event => {
  if (modified?.()) {
    event.preventDefault()
    event.returnValue = true
  }
})
export function dateText(seconds: number) {
  return new Date(seconds * 1000 + 8 * 3600000).toISOString().slice(0,16).replace('T', ' ')
}
export const articleUrl = (slug: string) => '/post/' + encodeURIComponent(slug)
