import { landscape, type Scene } from './quoteScenes'

export const palettes = {
  mint:{label:'晴空',paper:'#fbfcf6',ink:'#132f40',soft:'#40636f',accent:'#027c81',rule:'#bfd6ce'},
  night:{label:'夜海',paper:'#101932',ink:'#f6f5ec',soft:'#b0c9e0',accent:'#80e3de',rule:'#3d506e'},
  rose:{label:'樱雨',paper:'#fff8ef',ink:'#402a3a',soft:'#82576a',accent:'#b64968',rule:'#ebc9c8'},
}
export type Palette=Scene
export type Face='serif'|'sans'
export type Format='portrait'|'square'|'plain'
interface Source {
  quote:string
  title:string
  site:string
  author:string
  palette:Palette
  face:Face
  format:Format
  qr?:SVGSVGElement
}

const fonts={
  serif:'Georgia,"Songti SC","Noto Serif CJK SC","Source Han Serif SC","STSong","SimSun",serif',
  sans:'"Space Grotesk",system-ui,"PingFang SC","Noto Sans CJK SC","Microsoft YaHei",sans-serif',
}
const width=1080, pad=88
const segmenter=typeof Intl.Segmenter==='function'?new Intl.Segmenter('zh-CN',{granularity:'grapheme'}):null
const split=(s:string)=>segmenter?Array.from(segmenter.segment(s),item=>item.segment):Array.from(s)
const trailing=/^[，。、！？：；）】》〉”’…,.!?:;)\]}]$/u
const opening=/^[（《〈【“‘([{]$/u

// Prefer whole words and emoji clusters. Carry opening brackets and avoid orphaned punctuation.
function wrap(ctx:CanvasRenderingContext2D,text:string,max:number):string[] {
  const rows:string[]=[]
  for(const paragraph of text.split('\n')) {
    let line=''
    function put(part:string) {
      if (line && ctx.measureText(line+part).width>max) {
        const units=split(line.trimEnd())
        let end=units.length
        if (trailing.test(part)) end--
        while (end>0 && opening.test(units[end-1])) end--
        if (end>0 && end<units.length) {
          rows.push(units.slice(0,end).join('').trimEnd())
          line=units.slice(end).join('')
        } else {rows.push(line.trimEnd());line=''}
      }
      if (line || part.trim()) line+=part
    }
    for (const part of paragraph.split(/([a-zA-Z0-9]+(?:[._'-][a-zA-Z0-9]+)*)/g)) {
      if (/^[a-zA-Z0-9]/.test(part) && ctx.measureText(part).width<=max*.75) put(part)
      else for (const glyph of split(part)) put(glyph)
    }
    rows.push(line.trimEnd())
  }
  return rows
}

function fit(ctx:CanvasRenderingContext2D,text:string,max:number) {
  if (ctx.measureText(text).width<=max) return text
  const parts=split(text)
  while (parts.length && ctx.measureText(parts.join('')+'…').width>max) parts.pop()
  return parts.join('')+'…'
}

function marks(ctx:CanvasRenderingContext2D,x:number,y:number,invert=false) {
  ctx.save()
  ctx.translate(x,y)
  if (invert) ctx.rotate(Math.PI)
  const mark=new Path2D('M30 0 C14 6 -1 19 0 38 C0 56 26 60 30 43 C33 31 23 28 17 28 C17 18 23 11 34 5Z')
  ctx.fill(mark)
  ctx.translate(40,0)
  ctx.fill(mark)
  ctx.restore()
}

function imprint(ctx:CanvasRenderingContext2D,x:number,y:number,color:string) {
  ctx.save()
  ctx.translate(x,y)
  ctx.lineJoin='round'
  ctx.lineCap='round'
  ctx.lineWidth=3.2
  ctx.strokeStyle=color
  ctx.stroke(new Path2D('M3 -4 L4 -18 L14 -11 Q21 -13 27 -11 L37 -18 L38 -5 C47 15 -5 15 3 -4Z M14 -3 V0 M27 -3 V0 M19 3 H22'))
  ctx.restore()
}

function typeset(ctx:CanvasRenderingContext2D,source:Source,footer:number) {
  const {face,format}=source
  const text=source.quote.trim().replace(/\r\n?/g,'\n').replace(/[^\S\n]+/g,' ').replace(/\n{3,}/g,'\n\n')
  const frame=format==='plain'?0:format==='square'?346:472
  const safe=width-2*pad-32
  const gap=format==='square'?142:208
  const start=text.length<=26?70:text.length<=58?60:text.length<=128?52:text.length<=260?46:40
  const normal=format==='portrait'?1350:1080
  const available=normal-frame-footer-gap
  const choose=(size:number)=>{
    ctx.font=(face==='sans'?'600 ':'500 ')+size+'px '+fonts[face]
    const leading=Math.round(size*(format==='square'?1.52:1.68))
    let rows=wrap(ctx,text,safe)
    // Retain all words even for a selection consisting of hundreds of short lines.
    if (rows.length*leading>4096-frame-footer-gap) rows=wrap(ctx,text.replace(/\s*\n\s*/g,' '),safe)
    return {size,rows,leading,font:ctx.font,room:leading*rows.length}
  }
  let block=choose(start)
  const floor=format==='square'?36:Math.max(start-8,36)
  while (block.room>available && block.size>floor) block=choose(block.size-2)
  const height=Math.max(normal,frame+footer+gap+block.room)
  if (format==='square' && height>normal) return null
  if (height>4096) throw new Error('文字过长，请选取较短的段落。')
  return {...block,height,frame}
}

// Only public text, source and optional canonical URL. Never consume a private note or locator.
export function renderQuote(source:Source) {
  const canvas=document.createElement('canvas')
  const ctx=canvas.getContext('2d')
  if (!ctx) throw new Error('浏览器暂不支持生成图片。')
  const colors=palettes[source.palette]
  const cells=source.qr?.viewBox.baseVal.width || 0
  const path=source.qr?.querySelector('path')?.getAttribute('d')
  if (source.qr && (!cells || !path)) throw new Error('生成二维码失败，请关闭二维码重试。')
  const pixels=cells?Math.max(2,Math.round(201/cells)):0
  const qrSize=pixels*cells
  const footer=Math.max(247,qrSize+98)
  const layout=typeset(ctx,source,footer)
  if (!layout) throw new Error('这段摘录无法放进方形图片。请改用竖版或素笺。')
  const {height,frame,rows,leading,font,size,room}=layout
  const foot=height-footer
  const square=source.format==='square'
  canvas.width=width
  canvas.height=height
  ctx.fillStyle=colors.paper
  ctx.fillRect(0,0,width,height)
  if (frame) {
    ctx.imageSmoothingQuality='high'
    const art=landscape(source.palette)
    const inset=square?48:60
    const crop=square?(source.palette==='mint'?52:34):0
    ctx.drawImage(art,0,crop,art.width,square?357:art.height,inset,inset,width-2*inset,frame-inset)
  } else {
    ctx.fillStyle=colors.accent
    ctx.fillRect(pad,64,width-2*pad,4)
  }

  const top=frame+(foot-frame-room)/2
  ctx.fillStyle=colors.accent
  marks(ctx,pad,top-(square?59:72))
  marks(ctx,width-pad,top+room+(square?47:62),true)
  ctx.font=font
  ctx.fillStyle=colors.ink
  const centered=rows.length<=3 && rows.every(row=>ctx.measureText(row).width<width-2*pad-92)
  ctx.textAlign=centered?'center':'left'
  rows.forEach((row,i)=>{
    ctx.fillText(row,centered?width/2:pad+16,top+(i+.5)*leading+size*.34,width-2*pad-32)
  })
  ctx.textAlign='left'
  ctx.fillStyle=colors.rule
  ctx.fillRect(pad,foot,width-2*pad,2)
  ctx.fillStyle=colors.accent
  ctx.fillRect(pad,foot,64,3)

  const right=width-pad-qrSize
  const space=right-pad-(cells?50:0)
  const center=Math.round(foot+footer/2-3)
  if (cells && path) {
    ctx.save()
    ctx.translate(right,Math.round(center-qrSize/2))
    ctx.fillStyle='#fff'
    ctx.fillRect(0,0,qrSize,qrSize)
    ctx.fillStyle='#101c33'
    ctx.scale(pixels,pixels)
    ctx.fill(new Path2D(path))
    ctx.restore()
  }
  ctx.font='600 38px '+fonts.sans
  ctx.fillStyle=colors.ink
  const titles=wrap(ctx,source.title.replace(/\s+/g,' '),space)
  const multi=titles.length>1
  ctx.fillText(titles[0],pad,center-(multi?47:14),space)
  if (multi) ctx.fillText(fit(ctx,titles.slice(1).join(''),space),pad,center+7,space)
  const y=center+(multi?73:54)
  imprint(ctx,pad,y-7,colors.accent)
  ctx.font='700 31px '+fonts.sans
  ctx.fillStyle=colors.accent
  const site=fit(ctx,source.site,space*.45)
  ctx.fillText(site,pad+55,y)
  const left=pad+55+ctx.measureText(site).width
  ctx.fillStyle=colors.rule
  ctx.fillRect(left+24,y-26,2,30)
  ctx.font='500 31px '+fonts.sans
  ctx.fillStyle=colors.soft
  ctx.fillText(fit(ctx,source.author,space+pad-left-50),left+50,y)
  const image=canvas.toDataURL('image/png')
  if (!image.startsWith('data:image/png')) throw new Error('生成图片失败，请尝试较短的摘录。')
  return {image,width,height}
}
