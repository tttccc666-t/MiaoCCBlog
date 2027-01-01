/** Three original landscape plates. All coordinates are in a 1080 × 460 print area. */
type Pen=CanvasRenderingContext2D
type Paint=string|CanvasGradient
type Random=()=>number

function wash(c:Pen,top:number,bottom:number,colors:string[]) {
  const g=c.createLinearGradient(0,top,0,bottom)
  colors.forEach((color,i)=>g.addColorStop(i/(colors.length-1),color))
  return g
}
function halo(c:Pen,x:number,y:number,size:number,color:string) {
  const g=c.createRadialGradient(x,y,1,x,y,size)
  g.addColorStop(0,color)
  g.addColorStop(1,color.slice(0,7)+'00')
  c.fillStyle=g
  c.fillRect(x-size,y-size,size*2,size*2)
}
function oval(c:Pen,x:number,y:number,w:number,h:number,color:Paint,angle=0) {
  c.fillStyle=color
  c.beginPath()
  c.ellipse(x,y,w,h,angle,0,Math.PI*2)
  c.fill()
}
function shape(c:Pen,color:Paint,path:string) {
  c.fillStyle=color
  c.fill(new Path2D(path))
}
function line(c:Pen,color:Paint,width:number,path:string) {
  c.lineWidth=width
  c.strokeStyle=color
  c.stroke(new Path2D(path))
}
function sparkle(c:Pen,x:number,y:number,size:number,color:string) {
  c.save()
  c.translate(x,y)
  c.scale(size*.75,size)
  shape(c,color,'M0 -1 Q.04 -.04 1 0 Q.04 .04 0 1 Q-.04 .04 -1 0 Q-.04 -.04 0 -1Z')
  c.restore()
}
function cloud(c:Pen,x:number,y:number,scale:number,light:string,shadow:string) {
  c.save()
  c.translate(x,y)
  c.scale(scale,scale)
  shape(c,light,'M-189 0 Q-152 -8 -133 -7 Q-124 -30 -105 -25 Q-107 -40 -81 -43 Q-68 -76 -42 -59 C-21 -132 72 -115 66 -64 Q93 -75 112 -39 Q135 -43 140 -27 Q169 -32 181 -12 L257 -5 Q143 4 7 1Z')
  shape(c,shadow,'M-189 0 L-99 -10 Q-94 -29 -65 -24 Q-32 -66 -1 -48 Q9 -65 35 -58 C31 -85 11 -95 -4 -95 Q51 -91 50 -49 Q87 -59 97 -24 Q128 -31 130 -15 Q143 -21 181 -12 L257 -5 Q18 8 -189 0Z')
  shape(c,light,'M-116 2 Q-95 -10 -53 -8 Q-51 -25 -18 -14 Q17 -41 40 -17 Q62 -21 79 -5 L146 1Z')
  oval(c,-78,13,92,3.2,light)
  oval(c,61,22,76,2.3,light)
  c.restore()
}
function gull(c:Pen,x:number,y:number,scale:number,tilt:number,color:string) {
  c.save()
  c.translate(x,y)
  c.rotate(tilt)
  c.scale(scale,scale)
  shape(c,color,'M-30 -8 Q-11 -10 0 2 Q14 -13 32 -10 Q12 -7 0 8 Q-14 -6 -30 -8')
  c.restore()
}

function lake(c:Pen,rand:Random,colors:string[],ripples:string[],light:string,x:number) {
  const water=295
  c.fillStyle=wash(c,water,460,colors)
  c.fillRect(0,water,1080,165)
  for(let i=0;i<530;i++) {
    const k=rand()
    oval(c,rand()*1080,water+165*k,(5+rand()*54)*(.45+k),.35+rand()*1.5*k,ripples[i%ripples.length],(rand()-.5)*.044)
  }
  for(let i=0;i<117;i++) {
    const k=rand()
    const dx=x+(rand()+rand()-1)*(65+k*200)
    const y=water+165*k
    oval(c,dx,y,3+rand()*22,.5+k*1.9,light)
    if(i%14===0) sparkle(c,dx,y,rand()*11+6,light)
  }
}
function sail(c:Pen) {
  c.save()
  c.translate(381,378)
  c.lineCap='round'
  oval(c,0,2,129,4,'#065a7994')
  line(c,'#144562',3,'M-12 -9 L-12 -181 M-7 -34 L83 -34 M-92 -22 L100 -23')
  line(c,'#27637d',1.3,'M-96 -23 L-12 -173 L98 -22')
  shape(c,'#fff8d9','M-6 -173 Q54 -122 82 -39 Q39 -43 -6 -38Z')
  shape(c,'#fffcf4','M-6 -173 Q20 -132 32 -42 L-6 -38Z')
  shape(c,'#cde9e7','M-6 -173 Q55 -116 82 -39 L54 -42 Q34 -113 -6 -173')
  shape(c,'#fefdf5','M-18 -148 Q-73 -92 -88 -31 Q-49 -43 -18 -38Z')
  shape(c,'#b2e0e1','M-18 -148 L-18 -38 L-40 -39 Q-27 -55 -18 -148Z')
  shape(c,'#fe705e','M-12 -180 L-12 -163 L-56 -171Z')
  shape(c,'#175279','M-105 -23 Q2 -17 111 -28 L76 -2 L-76 0Z')
  shape(c,'#fffef2','M-105 -23 Q2 -17 111 -28 L98 -19 Q16 -9 -93 -14Z')
  shape(c,'#fb8671','M-87 -9 L84 -9 L76 -3 L-77 -2Z')
  shape(c,'#144665','M-47 -21 L-40 -34 H13 L25 -20Z')
  line(c,'#effaf2',3,'M-43 -33 H16 M-107 -1 Q-60 5 86 -1 L128 -4')
  oval(c,0,10,69,2,'#ffffffd9')
  oval(c,-33,17,26,1.5,'#d2ffff')
  oval(c,11,31,22,1.4,'#d2ffff')
  c.restore()
}
function day(c:Pen,r:Random) {
  c.fillStyle=wash(c,0,300,['#3aaae0','#7addf0','#c8f4ed','#fff9df'])
  c.fillRect(0,0,1080,300)
  halo(c,778,115,202,'#fffcb2ac')
  oval(c,778,115,59,59,'#fffce3')
  cloud(c,119,193,1.65,'#fffef5','#d7f0f5')
  cloud(c,355,196,.65,'#fffef5','#d7f0f5')
  cloud(c,1020,200,1.06,'#fffef5','#cef0f4')
  cloud(c,619,260,.41,'#fffefa','#d7f0f5')
  oval(c,616,164,116,2,'#fffef1ec')
  oval(c,693,174,71,2,'#fffef1ef')
  shape(c,'#88d3db','M0 255 L164 256 Q196 223 218 244 Q272 212 359 262 L385 260 L498 298 H0Z')
  shape(c,'#83c7d0','M620 296 Q702 273 723 282 Q785 261 819 272 Q902 223 938 250 Q1010 213 1080 221 V300Z')
  shape(c,'#4ca7b0','M0 236 Q55 205 109 244 Q148 236 224 280 L280 296 H0Z')
  shape(c,'#338ca3','M0 247 Q45 240 80 274 Q130 261 196 295 H0Z')
  shape(c,'#3c97aa','M752 296 Q803 277 868 279 Q898 257 921 264 Q969 232 993 246 L1080 202 V299Z')
  shape(c,'#18637c','M854 295 L942 282 Q995 251 1011 257 Q1042 221 1080 218 V296Z')
  lake(c,r,['#6fdbdc','#25c7c5','#16a4bb','#087ca5'],['#defff95e','#e6fff99c','#045d932c'],'#fffee6ee',778)
  line(c,'#effffa',1.7,'M0 296 H1080')
  sail(c)
  gull(c,505,96,.86,-.25,'#195273')
  gull(c,561,56,.6,.13,'#195273')
  gull(c,605,117,.46,-.19,'#195273')
  gull(c,241,89,.85,.19,'#ffffff')
  gull(c,190,115,.53,-.26,'#ffffff')
  for (const [x,y] of [[125,333],[93,425],[241,404],[654,375],[970,335],[1032,432]]) sparkle(c,x,y,11,'#fffde4')
}

function lighthouse(c:Pen) {
  const cone=c.createLinearGradient(140,0,815,0)
  cone.addColorStop(0,'#fff6ba00')
  cone.addColorStop(1,'#fff6ba89')
  shape(c,cone,'M813 135 L60 34 L60 270 L813 144Z')
  shape(c,'#0b183d','M627 341 L678 316 L706 316 L764 278 L796 274 L812 265 L845 276 L912 293 L961 328 L1080 341 V356Z')
  shape(c,'#212457','M670 322 L764 278 L808 267 L792 285 L766 291 L755 311Z')
  shape(c,'#121b3a','M815 282 L853 276 L862 246 H900 V303Z')
  shape(c,'#e2e9f1','M856 282 V244 L875 223 L894 245 V290Z')
  shape(c,'#7293b6','M875 223 L918 240 V301 L889 290 V245Z')
  shape(c,'#251f40','M845 247 L870 216 H906 L925 246 H887 L871 228 L854 247Z')
  c.fillStyle='#ffc888'
  c.fillRect(863,251,10,14)
  c.fillRect(899,255,9,12)
  shape(c,'#f4eed6','M796 155 L834 155 L851 278 H780Z')
  shape(c,'#7ea4bf','M819 155 H834 L851 278 H824Z')
  shape(c,'#f08b78','M792 187 H838 L842 214 H788Z')
  shape(c,'#ae545e','M821 187 H838 L842 214 H822Z')
  shape(c,'#161b38','M776 151 H853 L837 166 H792Z M779 126 L810 105 L821 105 L850 126Z M804 250 H817 V278 H804Z')
  line(c,'#172046',3,'M815 91 V107 M778 151 V139 H852 V151 M786 138 V151 M843 138 V151')
  c.fillStyle='#182341'
  c.fillRect(793,124,44,27)
  c.fillStyle='#ffce7f'
  c.fillRect(799,126,31,24)
  halo(c,810,138,74,'#ffbf558e')
  halo(c,810,138,26,'#fff295')
  sparkle(c,810,138,19,'#fffde5')
  line(c,'#0c1836',2,'M727 296 V275 L783 260 M746 287 V270 M765 278 V265')
  shape(c,'#0d193a','M491 413 L646 356 L687 360 L740 339 L789 346 L955 300 L1080 271 V462 H394Z')
  shape(c,'#142857','M510 423 L749 340 L786 355 L732 366 L721 384Z M869 333 L1080 271 V323 L1001 325 L958 345 L910 331Z')
  shape(c,'#081431','M625 460 L742 405 L773 414 L870 378 L927 388 L1004 358 L1080 381 V463Z')
}
function night(c:Pen,r:Random) {
  c.fillStyle=wash(c,0,305,['#081538','#13255e','#274e92','#6d89c3','#e9b7c7'])
  c.fillRect(0,0,1080,305)
  for (let i=0;i<500;i++) {
    const x=r()*1080
    const y=40+68*Math.sin(x*.009+1)+Math.sin(x*.011)*33
    const length=55+r()*140
    const g=wash(c,y-length,y+80,['#5cebbd00','#46e9bd15','#2aefed30','#6efdec00'])
    c.fillStyle=g
    c.fillRect(x,y-length,3+r()*5,length+80)
  }
  for(let i=0;i<220;i++) {
    const x=r()*1080,y=r()*262
    if(i%18===0) sparkle(c,x,y,r()*6+3,'#ffeabb')
    else oval(c,x,y,.4+r()*1.5,.4+r()*1.5,i%2?'#eeeef7c9':'#ccf2ffb0')
  }
  halo(c,272,106,155,'#feebb743')
  c.save()
  c.translate(274,106)
  c.rotate(-.35)
  shape(c,'#fff4cb','M20 -50 A54 54 0 1 0 49 23 A47 47 0 0 1 20 -50')
  c.restore()
  sparkle(c,322,77,16,'#fff4c5')
  sparkle(c,305,90,5,'#fff4c5')
  line(c,'#ffefd9bc',1.7,'M623 41 L513 101')
  sparkle(c,513,101,7,'#fff6ca')
  shape(c,'#405888','M0 255 Q102 222 178 267 L224 264 L310 289 L346 280 L363 282 L404 269 L418 274 L452 255 L469 259 L493 248 L671 289 L788 262 L1080 207 V302 H0Z')
  shape(c,'#233e72','M0 226 L107 280 L124 278 L183 295 H0Z M355 296 Q410 274 466 286 Q572 244 681 276 L802 289 L1080 234 V298Z')
  for(let i=0;i<39;i++) oval(c,457+r()*210,286+r()*7,2,.9,'#ffd28b')
  lake(c,r,['#4c7eb5','#295998','#1b3771','#0c1e4c'],['#63d7e454','#071d6d73','#b496da39'],'#fff4d5c9',273)
  lighthouse(c)
}

function petal(c:Pen,color:string,vein:string) {
  shape(c,color,'M0 0 Q-17 -18 -5 -26 L0 -22 L5 -26 Q18 -14 0 0Z')
  line(c,vein,.9,'M0 -1 L-3 -12 M0 -2 L3 -15')
}
function blossom(c:Pen,r:Random,x:number,y:number,size:number) {
  c.save()
  c.translate(x,y)
  c.rotate(r()*5)
  c.scale(size,size*(.65+r()*.4))
  const face=['#fff8eb','#ffe8ec','#ffefef','#ffb6c6','#ffd7e4'][Math.floor(r()*5)]
  for(let i=0;i<5;i++) {petal(c,face,'#ea8ca0');c.rotate(Math.PI*.4)}
  oval(c,0,0,4,4,'#de6886')
  for(let i=0;i<7;i++) {
    c.rotate(Math.PI*2/7)
    line(c,'#da7788',.7,'M0 -2 L2 -9')
    oval(c,2,-9,1.5,1.5,'#ffcc78')
  }
  c.restore()
}
function flowers(c:Pen,r:Random) {
  c.lineCap='round'
  for(const [width,d] of [
    [24,'M-17 35 Q116 90 208 23 L317 -14'],
    [14,'M94 59 L183 122 L260 153 M161 39 Q285 18 332 59 L433 65'],
    [9,'M75 62 Q65 145 128 214 M112 178 L201 209 M1070 -23 Q1032 64 923 104 L842 124'],
    [5,'M29 60 L26 122 L74 190 M202 107 L196 55 M145 48 L224 71 L280 72 M278 46 L399 12 L485 15 M183 122 L214 121 L313 134 M215 141 L234 193 M1077 25 L979 57 L948 37 M976 78 L968 157 L922 181 M916 112 L891 69'],
    [3,'M-4 134 L46 162 L51 212 M108 170 L84 210 L92 256 M160 207 L219 250 M393 61 L422 108 L469 110 M241 37 L317 8 L416 4 M265 140 L304 174 M975 139 L1011 180 L1015 209 M1007 64 L1080 122 M882 116 L820 101'],
  ] as const) line(c,'#773751',width,d)
  const clusters=[[0,30,1.45],[75,52,1.2],[190,30,1.23],[162,102,1.26],[255,11,1.27],
    [40,153,1.08],[67,201,.69],[124,187,.86],[92,256,.46],[189,210,.68],[226,130,1],
    [293,147,.72],[233,79,.86],[274,65,1],[334,45,.87],[396,14,.95],[428,63,.72],[432,106,.67],
    [481,12,.63],[235,184,.62],[1080,11,1.37],[1008,57,1.13],[961,89,1.25],[893,99,.76],
    [1060,77,1.38],[958,153,.75],[1011,199,.65],[837,115,.6]]
  for(const [x,y,z] of clusters) {
    for(let i=0;i<16;i++) {
      const dx=x+(r()-.5)*122*z, dy=y+(r()-.5)*94*z
      const size=z*(4+r()*9)
      oval(c,dx,dy,size*.61,size,i%3===0?'#e86d91':'#ff9db2',r()*4)
    }
    for(let i=0;i<6;i++) blossom(c,r,x+(r()-.5)*94*z,y+(r()-.5)*68*z,(.38+r()*.56)*z)
  }
}
function rose(c:Pen,r:Random) {
  c.fillStyle=wash(c,0,303,['#f4abbd','#ffdacd','#fff2d7'])
  c.fillRect(0,0,1080,303)
  halo(c,682,116,182,'#fffae891')
  oval(c,682,116,72,72,'#fffbe9')
  oval(c,539,131,152,3.2,'#fff9e8d9')
  oval(c,471,141,75,1.6,'#fff9e8d9')
  oval(c,819,167,144,2.6,'#fff9e8d9')
  // Snow fields break across the ridges before reaching the lake.
  const peak='M129 295 Q334 271 487 180 L543 138 L613 136 Q734 233 941 280 L962 298Z'
  shape(c,wash(c,140,288,['#8f78a6','#bb94b8','#e5b1bc']),peak)
  shape(c,'#aa749a','M568 141 L613 136 L662 175 L683 196 L792 250 L719 239 L697 223 L701 232 L653 207 L611 176 L642 222 L619 206 L585 173 L579 195Z')
  shape(c,'#e8c3ca','M551 144 L510 201 L385 261 L451 218 L439 220Z')
  shape(c,'#fff4e9','M410 228 L485 178 L544 137 L558 141 L575 135 L586 138 L615 135 Q684 193 746 217 L674 194 L686 208 L626 172 L641 199 L600 164 L607 181 L587 168 L582 197 L560 165 L535 203 L541 180 L469 226 L512 187Z')
  shape(c,'#f1d9e4','M580 140 H612 L655 177 L632 166 L634 173Z')
  oval(c,365,238,140,3,'#fff2daaa')
  oval(c,731,227,85,2.2,'#fff3e5ca')
  shape(c,'#aa779e','M0 191 Q228 227 314 275 L353 265 L441 296 H0Z M582 295 Q728 253 800 264 Q958 209 1080 214 V298Z')
  shape(c,'#7a5a88','M0 225 Q85 217 196 279 L212 278 L300 295 H0Z M724 295 Q846 249 912 262 Q994 233 1080 239 V298Z')
  lake(c,r,['#f2bec4','#d19db5','#977b9f','#655883'],['#fee5d968','#ffc6cf85','#5c436d45'],'#fff1cbdb',687)
  for(let i=0;i<93;i++) {
    const x=r()*410
    const y=272+x*.06+r()*25
    oval(c,x-63,y,8+r()*16,5+r()*10,['#c45880','#ec809d','#ffa7b4','#ffbfbd'][i%4])
    oval(c,1100-x*.7,y+4,6+r()*14,7+r()*10,['#bc5481','#f28c9c','#ffb7b2'][i%3])
  }
  shape(c,'#784461','M0 274 Q94 306 389 330 L282 334 L0 327Z M790 338 Q972 329 1080 313 V343Z')
  flowers(c,r)
  for(let i=0;i<58;i++) {
    const x=r()*1080,y=r()*460
    if(x>429 && x<765 && y>55 && y<231) continue
    c.save()
    c.translate(x,y)
    c.rotate(r()*6)
    const size=.2+r()*.55
    c.scale(size,size*.65)
    petal(c,i%2?'#fff4eb':'#ff8ba6','#e998ab')
    c.restore()
  }
  for (const [x,y,z] of [[16,412,1.62],[48,475,1.4],[110,445,.95],[133,468,.87],[999,440,.91],[1058,424,1.48],[1070,389,.9]]) {
    blossom(c,r,x,y,z)
  }
}

const plates={mint:day,night,rose}
export type Scene=keyof typeof plates
const cache=new Map<Scene,HTMLCanvasElement>()
export function landscape(theme:Scene) {
  const saved=cache.get(theme)
  if (saved) return saved
  const canvas=document.createElement('canvas')
  canvas.width=1080
  canvas.height=460
  const c=canvas.getContext('2d')
  if (!c) throw new Error('浏览器暂不支持生成图片。')
  // Reproducible details keep the illustration in place when switching fonts or QR.
  let seed=39
  const random=()=>{seed=(Math.imul(seed,1664525)+1013904223)>>>0;return seed/4294967296}
  plates[theme](c,random)
  const plate=c.getImageData(0,0,1080,460)
  for(let i=0;i<plate.data.length;i+=4) {
    const grain=(random()+random()-1)*10
    for(let j=0;j<3;j++) plate.data[i+j]+=grain
  }
  c.putImageData(plate,0,0)
  cache.set(theme,canvas)
  return canvas
}
export function sample(theme:Scene) {
  const thumb=document.createElement('canvas')
  thumb.width=240
  thumb.height=102
  thumb.getContext('2d')?.drawImage(landscape(theme),0,0,240,102)
  return thumb.toDataURL()
}
