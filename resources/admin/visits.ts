export type Visits = {
  range:number
  from:string
  to:string
  days:Record<string,number>
  detail:Record<string,Record<string,number>>
  dailyIps:Record<string,number>
  samples:Record<string,number>
  ips:number
  previous:number
}

export const formatCount=(count:number)=>count.toLocaleString('zh-CN')

// Adjacent samples have equal time steps. Limit endpoint derivatives by the
// harmonic mean so the interpolated line stays within the real daily extremes.
export function visitsPath(values:number[], max:number) {
  if (values.length<2 || max<=0) return ''
  const gap=1000/(values.length-1)
  const y=values.map(n=>160*(1-n/max))
  const delta=y.slice(1).map((v,i)=>v-y[i])
  const slope=y.map((_,i)=>{
    if (!i) return delta[0]
    if (i===delta.length) return delta[i-1]
    const a=delta[i-1],b=delta[i]
    return a*b>0 ? 2*a*b/(a+b) : 0
  })
  const round=(n:number)=>Math.round(n*100)/100
  let d='M0 '+round(y[0])
  for(let i=1;i<values.length;i++) {
    const x=gap*i
    d+=' C'+[x-2*gap/3,y[i-1]+slope[i-1]/3,x-gap/3,y[i]-slope[i]/3,x,y[i]].map(round).join(' ')
  }
  return d
}

export const columns:Record<string,string>={
  home:'首页',archives:'归档',tags:'标签',search:'搜索',guestbook:'留言板',about:'关于',
  post:'文章',moments:'说说列表',moment:'单条说说',page:'独立页面',subscribe:'订阅',
  'series-index':'专栏列表',series:'专栏',files:'文件分享',
}
export function visitsCSV({days,detail,dailyIps,samples}:Visits) {
  const rows=[['日期','总浏览量','当日独立 IP','计入扩展统计的浏览量',...Object.values(columns)].join(',')]
  for (const [day,total] of Object.entries(days)) {
    rows.push([day,total,dailyIps[day]??'',samples[day]??'',...Object.keys(columns).map(key=>detail[day]?.[key]||0)].join(','))
  }
  return '\uFEFF'+rows.join('\r\n')+'\r\n'
}
