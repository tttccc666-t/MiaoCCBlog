import { PenLine, SpellCheck, Minimize2, Maximize2, Languages, ListTree, FilePenLine, TextCursorInput,
  BookOpenCheck, MessagesSquare, Tags, Send, Reply, Image } from '@lucide/vue'
import type { Kind } from './gemini'

const choices = [
  {key:'polish',name:'润色',icon:PenLine,hint:'调整措辞和节奏，保留原意和你的表达习惯。'},
  {key:'proof',name:'校对',icon:SpellCheck,hint:'只改错字、语病、标点及排版，尽量少改原句。'},
  {key:'shorten',name:'精简',icon:Minimize2,hint:'删去重复表述，保留重要的事实和细节。'},
  {key:'expand',name:'扩写',icon:Maximize2,hint:'补充上下文和例子，让表达更完整。'},
  {key:'translate',name:'翻译',icon:Languages,hint:'保留代码和 Markdown 格式，统一专有名词。'},
  {key:'continue',name:'续写',icon:TextCursorInput,hint:'从文本末尾接着写，返回新增的段落。'},
  {key:'outline',name:'拟大纲',icon:ListTree,hint:'从主题或素材出发，梳理章节结构和写作要点。'},
  {key:'draft',name:'起草',icon:FilePenLine,hint:'写下主题、读者和想法，让 Gemini 起草第一版。'},
  {key:'review',name:'审稿',icon:BookOpenCheck,hint:'找出逻辑跳跃、表述歧义和需要核实的信息。'},
  {key:'chat',name:'自由对话',icon:MessagesSquare,hint:'一起讨论选题、写法或技术细节，可以继续追问。'},
  {key:'publish',name:'发布建议',icon:Tags,hint:'从正文提炼标题、摘要、分类、标签和文章地址。你可以逐项选择。'},
  {key:'share',name:'分享文案',icon:Send,hint:'为社交平台准备一段简短、有细节的分享文案。'},
  {key:'reply',name:'拟回复',icon:Reply,hint:'仅发送下方留言内容。请先去掉敏感信息，回复仍需手动保存。'},
  {key:'alt',name:'描述图片',icon:Image,hint:'发送这张图片的缩略图，生成便于屏幕阅读器朗读的替代文字。'},
] as const
export type Task=typeof choices[number]['key']
export const standalone:Task[]=['draft','chat','outline','share']
export const rewrite:Task[]=['polish','proof','shorten','expand','translate']
export function tasks(kind:Kind) {
  if (kind==='reply'||kind==='alt') return choices.filter(item=>item.key===kind)
  return choices.filter(item=>item.key!=='alt' && item.key!=='reply' &&
    (item.key!=='publish'||kind==='post') &&
    (['post','about','page','moment'].includes(kind) || !['continue','review','outline','share'].includes(item.key)))
}
