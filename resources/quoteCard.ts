import waves from '../templates/waves.json'

export const palettes = {
  mint:{label:'晴空',paper:'#f6fdff',ink:'#071f40',soft:'#445677',accent:'#018886',glow:'#8deee4',tint:'#b0cfff',wave:['#00a9a1','#3378e6','#b146ce']},
  night:{label:'夜海',paper:'#0b142e',ink:'#eff6ff',soft:'#b3c6e5',accent:'#49f0d9',glow:'#0c828f',tint:'#373a9b',wave:['#24f7d9','#5997ff','#f480ed']},
  rose:{label:'樱雨',paper:'#fffbf8',ink:'#411f40',soft:'#82516d',accent:'#c4447d',glow:'#ffbdd5',tint:'#dfc3fc',wave:['#f35991','#a865de','#5a9aef']},
}
export type Palette = keyof typeof palettes
interface Source {
  quote:string
  title:string
  site:string
  author:string
  palette:Palette
  qr?:SVGSVGElement
}

const font='"Space Grotesk",system-ui,"PingFang SC","Noto Sans CJK SC","Microsoft YaHei",sans-serif'
const width=1080, pad=88
const segmenter=typeof Intl.Segmenter==='function'?new Intl.Segmenter('zh-CN',{granularity:'grapheme'}):null
const split=(s:string)=>segmenter?Array.from(segmenter.segment(s),item=>item.segment):Array.from(s)
const trailing=/^[，。、！？：；）】》〉”’…,.!?:;)\]}]$/u
const opening=/^[（《〈【“‘([{]$/u

// Keep a closing punctuation mark with the previous word and never split an emoji cluster.
function wrap(ctx:CanvasRenderingContext2D,text:string,max:number):string[] {
  const rows:string[]=[]
  let line=''
  function put(unit:string) {
    if (line && ctx.measureText(line+unit).width>max) {
      const parts=split(line.trimEnd())
      const last=parts.at(-1)||''
      if (parts.length>1 && (trailing.test(unit)||opening.test(last))) {
        rows.push(parts.slice(0,-1).join(''))
        line=last
      } else {rows.push(line.trimEnd());line=''}
    }
    if (line || unit.trim()) line+=unit
  }
  for (const section of text.split('\n')) {
    for (const token of section.split(/([a-zA-Z0-9]+(?:[._'-][a-zA-Z0-9]+)*)/g)) {
      if (!token) continue
      if (/^[a-zA-Z0-9]/.test(token) && ctx.measureText(token).width<=max*.8) put(token)
      else for (const glyph of split(token)) put(glyph)
    }
    rows.push(line.trimEnd())
    line=''
  }
  return rows
}

function fit(ctx:CanvasRenderingContext2D,text:string,max:number) {
  if (ctx.measureText(text).width<=max) return text
  const parts=split(text)
  while (parts.length && ctx.measureText(parts.join('')+'…').width>max) parts.pop()
  return parts.join('')+'…'
}

function star(ctx:CanvasRenderingContext2D,x:number,y:number,r:number,color:string) {
  ctx.save()
  ctx.translate(x,y)
  ctx.fillStyle=color
  ctx.beginPath()
  ctx.moveTo(0,-r)
  for (let i=0;i<4;i++) {
    ctx.quadraticCurveTo(0,0,r,0)
    ctx.rotate(Math.PI/2)
  }
  ctx.fill()
  ctx.restore()
}

// Public quote and source only. Never pass the private memo, locator, or local record key here.
export function renderQuote(source:Source) {
  const canvas=document.createElement('canvas')
  const ctx=canvas.getContext('2d')
  if (!ctx) throw new Error('浏览器暂不支持生成图片。')
  const colors=palettes[source.palette]
  const text=source.quote.trim().replace(/\r\n?/g,'\n').replace(/[^\S\n]+/g,' ').replace(/\n{3,}/g,'\n\n')
  const size=text.length<=48?62:text.length<=110?52:text.length<=260?46:40
  const lineHeight=Math.round(size*1.73)
  const face='600 '+size+'px '+font
  ctx.font=face
  let lines=wrap(ctx,text,width-pad*2-18)
  // Keep tall, whitespace-heavy excerpts within mobile canvas height limits.
  if (lines.length*lineHeight>2920) lines=wrap(ctx,text.replace(/\s*\n\s*/g,' '),width-pad*2-18)
  const cells=source.qr?.viewBox.baseVal.width || 0
  const path=source.qr?.querySelector('path')?.getAttribute('d')
  if (source.qr && (!cells || !path)) throw new Error('生成二维码失败，请关闭二维码重试。')
  const pixels=cells?Math.max(2,Math.round(207/cells)):0
  const qrSize=pixels*cells
  const bodyHeight=Math.max(260,lines.length*lineHeight)
  const foot=bodyHeight+410
  const height=Math.ceil((foot+Math.max(250,qrSize+32)+80)/4)*4
  canvas.width=width
  canvas.height=height
  ctx.fillStyle=colors.paper
  ctx.fillRect(0,0,width,height)
  for (const [x,y,r,c] of [[110,0,640,colors.glow],[1070,180,540,colors.tint],[width-70,height,520,colors.glow]] as const) {
    const halo=ctx.createRadialGradient(x,y,0,x,y,r)
    halo.addColorStop(0,c+'99')
    halo.addColorStop(1,c+'00')
    ctx.fillStyle=halo
    ctx.fillRect(0,0,width,height)
  }
  const wash=ctx.createLinearGradient(pad,0,width-pad,0)
  colors.wave.forEach((c,i)=>wash.addColorStop(i/(colors.wave.length-1),c))
  ctx.fillStyle=colors.accent+'24'
  for(let y=25;y<248;y+=29) for(let x=645;x<width;x+=29) ctx.fillRect(x,y,3,3)
  ctx.fillStyle=wash
  ctx.fillRect(0,0,width,12)
  ctx.strokeStyle=colors.accent+'77'
  ctx.lineWidth=2
  ctx.beginPath()
  ctx.moveTo(0,169)
  ctx.lineTo(224,169)
  ctx.lineTo(248,193)
  ctx.lineTo(width-235,193)
  ctx.lineTo(width-211,169)
  ctx.lineTo(width,169)
  ctx.stroke()
  const mark=[13,34,53,24,45,19,10]
  mark.forEach((v,i)=>{ctx.fillStyle=colors.accent;ctx.fillRect(pad+i*12,101-v/2,7,v)})
  ctx.font='700 43px '+font
  ctx.fillStyle=colors.ink
  ctx.fillText(fit(ctx,source.site,646),pad+103,117)
  star(ctx,934,97,50,colors.accent)
  star(ctx,984,119,22,colors.wave[1])
  star(ctx,884,66,14,colors.wave[2])
  const start=338+(bodyHeight-lines.length*lineHeight)/2
  ctx.save()
  ctx.translate(pad,start-107)
  ctx.fillStyle=colors.accent
  const quote=new Path2D('M 0 62 V 39 Q 0 8 35 0 L 39 11 Q 18 18 18 34 H 38 V 62 Z')
  ctx.fill(quote)
  ctx.translate(49,0)
  ctx.fill(quote)
  ctx.restore()
  ctx.font=face
  ctx.fillStyle=colors.ink
  lines.forEach((line,i)=>ctx.fillText(line,pad,start+size+i*lineHeight,width-2*pad))
  ctx.fillStyle=wash
  const wave=waves.shimmer
  const mid=foot-28
  wave.forEach((value,i)=>{
    const h=Math.max(5,Math.round(value*.81))
    const x=Math.round(pad+i*(width-pad*2-7)/(wave.length-1))
    ctx.fillRect(x,mid-h/2,7,h)
  })
  const right=width-pad-qrSize
  const space=right-pad-(cells?42:0)
  const center=foot+Math.max(250,qrSize+32)/2+15
  if (cells && path) {
    const y=Math.round(center-qrSize/2)
    ctx.save()
    ctx.translate(right,y)
    ctx.fillStyle='#fff'
    ctx.fillRect(0,0,qrSize,qrSize)
    ctx.fillStyle='#0a1834'
    ctx.scale(pixels,pixels)
    ctx.fill(new Path2D(path))
    ctx.restore()
  }
  ctx.font='700 38px '+font
  ctx.fillStyle=colors.ink
  const titles=wrap(ctx,source.title.replace(/\s+/g,' '),space)
  if (titles.length===1) ctx.fillText(titles[0],pad,center-13,space)
  else {
    ctx.fillText(titles[0],pad,center-46,space)
    ctx.fillText(fit(ctx,titles.slice(1).join(' '),space),pad,center+13,space)
  }
  ctx.font='500 30px '+font
  ctx.fillStyle=colors.soft
  ctx.fillText(fit(ctx,'—  '+source.author,space),pad,center+(titles.length===1?50:79))
  ctx.fillStyle=wash
  ctx.fillRect(pad,height-35,width-2*pad,3)
  const image=canvas.toDataURL('image/png')
  if (!image.startsWith('data:image/png')) throw new Error('生成图片失败，请尝试较短的摘录。')
  return {image,width,height}
}
