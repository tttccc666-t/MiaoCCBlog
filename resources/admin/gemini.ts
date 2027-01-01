import type { Post } from './state'

export type Usage = {calls:number; completed:number; tokens:number}
export interface GeminiConfig {
  revision:number
  model:string
  configured:boolean
  problem:string
  paused:boolean
  dailyLimit:number
  voice:string
  usage:Usage
}
export type PublishFields = Pick<Post,'title'|'summary'|'category'|'slug'|'tags'>
export type Metadata = Omit<PublishFields,'title'> & {titles:string[]}
export interface Result {
  text?:string
  metadata?:Metadata
  usage:Usage
  model:string
  tokens:number
}
export type Kind = 'post'|'moment'|'page'|'about'|'notice'|'series'|'description'|'tagline'|'reply'|'alt'
export type Scope = 'none'|'selection'|'body'
export type Caret = {start:number; end:number}
export interface Target {
  kind:Kind
  modelValue:string
  editor?:HTMLTextAreaElement|HTMLInputElement
  post?:Post
  message?:string
  image?:{id:number;path:string}
  disabled?:boolean
  label?:string
}
export const limits:Record<Kind,number>={
  post:150000,moment:5000,page:100000,about:20000,series:300,description:200,tagline:80,notice:180,reply:3000,alt:200,
}
export function size(text:string) { return Array.from(text).length }
export function fields(post:Post):PublishFields {
  const {title,summary,category,slug,tags}=post
  return {title,summary,category,slug,tags:[...tags]}
}
export function changesMatch(post:Post,changes:Partial<PublishFields>) {
  return (Object.keys(changes) as (keyof PublishFields)[]).every(key=>JSON.stringify(post[key])===JSON.stringify(changes[key]))
}

export type Edit = {before:string; after:string; cursor:Caret}
export type Suggestion = {before:Partial<PublishFields>; after:Partial<PublishFields>}

export function revise(body:string, range:Caret, answer:string, method:'replace'|'insert'|'append'):Edit {
  const start=method==='append'?body.length:method==='insert'?range.end:range.start
  const end=method==='replace'?range.end:start
  const original=body.slice(start,end)
  // Preserve indentation and surrounding whitespace of a selection, including Markdown hard breaks.
  const before=method==='append' && body.trim()
    ? (body.endsWith('\n\n')?'':body.endsWith('\n')?'\n':'\n\n')
    : original.slice(0,original.length-original.trimStart().length)
  const after=original.trim() ? original.slice(original.trimEnd().length) : ''
  const text=before+answer+after
  return {before:body,after:body.slice(0,start)+text+body.slice(end),cursor:{start:start+before.length,end:start+before.length+answer.length}}
}
