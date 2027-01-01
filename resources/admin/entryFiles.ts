import { ref } from 'vue'
import { downloadText, notify, report, upload, type Picture } from './state'
import { entryLimit, type Entry } from './entries'
import { linkLabel, linkUrl, paragraph, replace, selected, type Selection } from './entryMarkdown'
import { pasteShare } from './filePicker'

export function useEntryFiles(read:()=>Entry,working:(busy:boolean)=>void,current:()=>Selection,apply:(change:Selection)=>boolean) {
  const pending=ref('')
  const dragging=ref(false)
  const limit=entryLimit(read().kind)
  function insertImage(item:Picture) {
    apply(paragraph(current(),'!['+linkLabel(item.alt||item.name)+']('+item.path+')'))
  }
  async function images(files:File[]) {
    if (pending.value || !files.length) return
    if (files.length>9 || files.some(file=>!['image/png','image/jpeg','image/webp'].includes(file.type) || file.size>8388608)) {
      notify('每次最多插入 9 张 JPG、PNG 或 WebP 图片，每张不超过 8 MB。',true)
      return
    }
    const s=current()
    const snippets:string[]=[]
    const failed:string[]=[]
    working(true)
    try {
      for (const [i,file] of files.entries()) {
        pending.value='正在上传图片 '+(i+1)+' / '+files.length
        try {
          const path=await upload(file)
          const label=files.length===1 && selected(s).trim() ? selected(s) : file.name.replace(/\.[^.]+$/,'')
          snippets.push('!['+linkLabel(label)+']('+path+')')
        } catch(e) {
          if (files.length===1) throw e
          failed.push(file.name)
        }
      }
      if (snippets.length) {
        if (current().value!==s.value || !apply(paragraph(s,snippets.join('\n\n')))) {
          notify('图片已上传到图片库，正文已变化或长度超限，请从图片库插入。',true)
          return
        }
      }
      if (failed.length) notify(failed.length+' 张图片上传失败，其余已按原顺序插入。',true)
      else notify('已插入 '+snippets.length+' 张图片')
    } catch(e){report(e)}
    finally {pending.value='';working(false)}
  }
  function paste(e:ClipboardEvent) {
    if (pending.value) {e.preventDefault();return}
    if (pasteShare(e)) {notify('已忽略分享链接附带的访问码。');return}
    const files=Array.from(e.clipboardData?.files||[]).filter(file=>file.type.startsWith('image/'))
    if (files.length) {
      e.preventDefault()
      void images(files)
      return
    }
    const s=current()
    const text=selected(s)
    const url=linkUrl(e.clipboardData?.getData('text/plain')||'')
    if (text.trim() && !text.includes('\n') && /^https?:\/\//i.test(url)) {
      e.preventDefault()
      apply(replace(s,'['+linkLabel(text)+']('+url+')'))
    }
  }
  async function importFile(file:File) {
    if (pending.value) return
    if (file.size>limit*4+3 || !/\.(?:md|markdown|txt)$/i.test(file.name)) {
      notify('请选择 UTF-8 编码的 Markdown 或 TXT 文件，最多 '+limit+' 字符。',true)
      return
    }
    const s=current()
    if (s.value && !confirm('导入会替换当前正文，可以撤销。确认导入吗？')) return
    working(true)
    pending.value='正在读取文件…'
    try {
      const value=new TextDecoder('utf-8',{fatal:true}).decode(await file.arrayBuffer()).replace(/\r\n?/g,'\n')
      if (!value.trim() || /[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/.test(value)) throw new Error()
      if (value.length>limit) {notify('正文超过 '+limit+' 字符，请缩短后导入。',true);return}
      if (apply({value,start:0,end:0})) notify('已导入正文，请检查后再保存。')
    }catch{notify('无法读取正文，请检查文件是否为空或编码是否为 UTF-8。',true)}
    finally{pending.value='';working(false)}
  }
  function choose(e:Event,markdown=false) {
    const el=e.target as HTMLInputElement
    const files=Array.from(el.files||[])
    el.value=''
    if (files.length) void (markdown?importFile(files[0]):images(files))
  }
  function drag(e:DragEvent) {
    if (!e.dataTransfer?.types.includes('Files')) return
    e.preventDefault()
    dragging.value=!pending.value
  }
  function drop(e:DragEvent) {
    dragging.value=false
    if (!e.dataTransfer?.types.includes('Files')) return
    e.preventDefault()
    const files=Array.from(e.dataTransfer.files)
    if (files.length===1 && /\.(md|markdown|txt)$/i.test(files[0].name)) void importFile(files[0])
    else void images(files)
  }
  function exportFile() {
    const {title,body,kind}=read()
    if (!body) {notify('还没有可导出的正文。',true);return}
    const name=(title|| (kind==='moment'?'说说':'独立页面')).replace(/[\\/:*?"<>|]/g,'_')
    downloadText(name+'.md',body,'text/markdown')
  }
  return {pending,dragging,insertImage,paste,choose,drop,drag,exportFile}
}
