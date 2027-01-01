import { ref } from 'vue'
import { LayoutGrid, ChartNoAxesCombined, Send, PanelsTopLeft, Images, FileText, Link2, SlidersHorizontal, MessagesSquare, ShieldCheck, FolderSync,
  FilePenLine, SquarePen, PanelTop, Trash2, Files, Clock3, Bookmark, Moon, Sun, Volume2, Sparkles, LibraryBig, BookPlus } from '@lucide/vue'
import { play } from '../feedback'

export const sections = [
  {key:'overview', name:'站点总览', icon:LayoutGrid},
  {key:'traffic', name:'访问分析', icon:ChartNoAxesCombined},
  {key:'posts', name:'文章管理', icon:FileText, group:'内容'},
  {key:'series', name:'专栏管理', icon:LibraryBig},
  {key:'moments', name:'说说管理', icon:Send},
  {key:'pages', name:'独立页面', icon:PanelsTopLeft},
  {key:'images', name:'图片库', icon:Images},
  {key:'files', name:'文件分享', icon:FolderSync},
  {key:'messages', name:'评论与留言', icon:MessagesSquare},
  {key:'settings', name:'站点设置', icon:SlidersHorizontal, group:'设置'},
  {key:'links', name:'个人链接', icon:Link2},
  {key:'gemini', name:'Gemini 设置', icon:Sparkles},
  {key:'account', name:'账户安全', icon:ShieldCheck},
] as const
export const actions = [
  {key:'new', name:'写文章', icon:SquarePen},
  {key:'moments/new', name:'写说说', icon:Send},
  {key:'series/new', name:'新建专栏', icon:BookPlus},
  {key:'pages/new', name:'新建页面', icon:PanelTop},
  {key:'posts/draft', name:'查看草稿', icon:FilePenLine},
  {key:'posts/scheduled', name:'定时文章', icon:Clock3},
  {key:'posts/trash', name:'回收站', icon:Trash2},
  {key:'posts/published', name:'已发布文章', icon:Files},
  {key:'account/entry', name:'快捷入口', icon:Bookmark},
  {key:'sound', name:'音效与动效', icon:Volume2},
]
export const night=ref(document.documentElement.dataset.theme==='night')
export const themeAction=()=>({key:'theme', name:night.value?'切换浅色模式':'切换深色模式', icon:night.value?Sun:Moon})
export function toggleTheme() {
  night.value=!night.value
  if (night.value) document.documentElement.dataset.theme='night'
  else delete document.documentElement.dataset.theme
  try {localStorage.setItem('miaocc-studio-theme',night.value?'night':'day')} catch { /* current tab only */ }
  void play('sweep')
}
