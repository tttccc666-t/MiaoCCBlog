import {
  Bold, Braces, CheckCheck, CircleHelp, ClipboardList, Code, CornerDownRight, Download, FileInput, FileText,
  FolderSync, Heading2, Heading3, ImagePlus, Images, IndentDecrease, IndentIncrease, Italic, Link2, List,
  ListChecks, ListOrdered, Minus, NotebookPen, Quote, Search, Smile, Sparkles, SquareLibrary,
  Strikethrough, Superscript, Table2, TextSearch,
} from '@lucide/vue'

export const commands={
  bold:{name:'粗体',icon:Bold,hint:'Ctrl B',alias:'bold 加粗'},
  italic:{name:'斜体',icon:Italic,hint:'Ctrl I',alias:'italic'},
  strike:{name:'删除线',icon:Strikethrough,hint:'~~',alias:'strike'},
  h2:{name:'二级标题',icon:Heading2,hint:'##',alias:'heading h2 标题'},
  h3:{name:'三级标题',icon:Heading3,hint:'###',alias:'heading h3 标题'},
  quote:{name:'引用',icon:Quote,hint:'>',alias:'quote block'},
  bullet:{name:'无序列表',icon:List,hint:'- ',alias:'bullet list'},
  number:{name:'有序列表',icon:ListOrdered,hint:'1.',alias:'number list'},
  task:{name:'任务清单',icon:ListChecks,hint:'- [ ]',alias:'task todo checkbox 待办'},
  done:{name:'切换任务状态',icon:CheckCheck,hint:'Alt X',alias:'done 完成'},
  indent:{name:'增加缩进',icon:IndentIncrease,hint:'Ctrl ]',alias:'indent'},
  outdent:{name:'减少缩进',icon:IndentDecrease,hint:'Ctrl [',alias:'outdent'},
  link:{name:'插入链接',icon:Link2,hint:'Ctrl K',alias:'link url 超链接'},
  internal:{name:'站内链接',icon:SquareLibrary,hint:'Alt L',alias:'internal post 文章'},
  upload:{name:'插入图片',icon:ImagePlus,hint:'粘贴或拖放',alias:'upload image pic 照片 上传'},
  media:{name:'图片库',icon:Images,hint:'',alias:'media gallery 图库'},
  files:{name:'插入文件分享',icon:FolderSync,hint:'',alias:'filetrans collect 发布 收集'},
  emoji:{name:'表情符号',icon:Smile,hint:'',alias:'emoji 符号 颜文字'},
  table:{name:'插入表格',icon:Table2,hint:'',alias:'table 表格'},
  divider:{name:'分隔线',icon:Minus,hint:'---',alias:'line hr 横线'},
  footnote:{name:'脚注',icon:Superscript,hint:'[^1]',alias:'footnote 注释'},
  code:{name:'行内代码',icon:Code,hint:String.fromCharCode(96),alias:'inline code'},
  block:{name:'代码块',icon:Braces,hint:'',alias:'code block fence'},
  newline:{name:'强制换行',icon:CornerDownRight,hint:'Shift Enter',alias:'break'},
  templates:{name:'写作模板',icon:ClipboardList,hint:'',alias:'templates 样式 日记'},
  gemini:{name:'Gemini 协作',icon:Sparkles,hint:'Alt G',alias:'ai polish 润色'},
  find:{name:'查找与替换',icon:TextSearch,hint:'Ctrl F',alias:'find replace 搜索'},
  import:{name:'导入正文',icon:FileInput,hint:'MD / TXT',alias:'import markdown'},
  export:{name:'导出正文',icon:Download,hint:'MD',alias:'export markdown 下载'},
  help:{name:'快捷键',icon:CircleHelp,hint:'',alias:'help 帮助 keyboard'},
}
export type Command=keyof typeof commands
export const groups:{title:string;keys:Command[]}[]=[
  {title:'插入',keys:['upload','media','link','internal','files','emoji','table','divider','footnote','code','block','newline']},
  {title:'排版',keys:['h2','h3','bold','italic','strike','quote','bullet','number','task','done','indent','outdent']},
  {title:'文档',keys:['templates','gemini','find','import','export','help']},
]
export const bar:Command[][]=[['h2','h3'],['bold','italic','strike'],['quote','bullet','number','task'],['code','block','table'],['link','internal','upload','media','files','emoji']]
export function matching(keys:Command[],q:string) {
  const term=q.trim().toLowerCase()
  return keys.filter(key=>{
    const {alias,name}=commands[key]
    return (key+' '+name+' '+alias).toLowerCase().includes(term)
  })
}
export const slashKeys:Command[]=['h2','h3','quote','task','bullet','number','table','block','link','internal','upload','media','files','emoji','divider','footnote','templates','gemini']
export const starter={
  moment:[
    {name:'今日小记',icon:NotebookPen,body:'**今天的小确幸**\n\n记下这一刻。\n\n> 想留给明天的一句话。'},
    {name:'待办清单',icon:ListChecks,body:'**今日计划**\n\n- [ ] 第一件事\n- [ ] 第二件事\n- [ ] 第三件事'},
    {name:'更新记录',icon:Braces,body:'**更新记录**\n\n- 新增：功能说明\n- 优化：体验改进\n- 修复：问题说明'},
    {name:'好物分享',icon:Link2,body:'**最近发现**\n\n[名称](https://example.org)\n\n推荐理由。'},
  ],
  page:[
    {name:'项目介绍',icon:Braces,body:'## 项目简介\n\n用一句话介绍这个项目。\n\n## 主要功能\n\n- 功能一\n- 功能二\n\n## 使用方法\n\n1. 准备工作\n2. 开始使用'},
    {name:'友链申请',icon:Link2,body:'## 交换友链\n\n欢迎来认识一下。\n\n### 申请格式\n\n- 站点名称：\n- 站点地址：\n- 头像地址：\n- 一句话介绍：'},
    {name:'常见问题',icon:Search,body:'## 常见问题\n\n### 第一个问题是什么？\n\n在这里填写回答。\n\n### 第二个问题是什么？\n\n在这里填写回答。'},
    {name:'个人简介',icon:FileText,body:'## 关于我\n\n简单介绍自己。\n\n## 近况\n\n- 最近在做的事\n- 正在学习的内容\n\n## 联系方式\n\n在这里添加联系方式。'},
  ],
}
