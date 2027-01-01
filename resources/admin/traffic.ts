import {columns,visitsCSV,type Visits} from './visits'

export type GeoStatus={present:boolean;version:string|null;supported:boolean}
export type Area={country:string;region:string;ips:number;views:number}
type Dimension='browser'|'channel'|'device'|'os'|'protocol'
export type Report=Visits & {
  active:number;now:number;earliest:string|null;singles:number;returning:number
  min:string;today:string;geo:GeoStatus;areas:Area[];hours:number[][]
  breakdowns:Partial<Record<Dimension,{key:string;views:number}[]>>
  pages:{title:string;section:string;views:number;path:string}[]
}
export type Row={name:string;views:number;path?:string;section?:string}
export const labels={
  page:'页面',section:'栏目',channel:'来源',device:'设备',browser:'浏览器',os:'系统',protocol:'网络',
} as const
export type Category=keyof typeof labels
export const percent=(value:number,total:number)=>{
  if (!value || !total) return '0%'
  if (value*1000<total) return '<0.1%'
  return Number((100*value/total).toFixed(1))+'%'
}
export const barWidth=(value:number,peak:number)=>peak?(value*100/peak)+'%':'0%'
const names:Record<string,string>={
  other:'其他或未知',wechat:'微信',qq:'QQ 浏览器',uc:'UC 浏览器',samsung:'三星浏览器',edge:'Edge',
  opera:'Opera',firefox:'Firefox',webview:'应用内 WebView',chrome:'Chrome',safari:'Safari',
  harmony:'HarmonyOS',android:'Android',ios:'iOS / iPadOS',windows:'Windows',mac:'macOS',chromeos:'ChromeOS',
  linux:'Linux',phone:'手机',tablet:'平板',desktop:'电脑',v4:'IPv4',v6:'IPv6',
  direct:'直接或来源未知',internal:'站内跳转',search:'搜索引擎',social:'社交与媒体',tech:'开发者社区',external:'其他网站',
}
const regionNames=typeof Intl.DisplayNames==='function'?new Intl.DisplayNames('zh-CN',{type:'region'}):undefined
export function country(code:string) {
  if (code==='XX') return '局域网或保留地址'
  if (code==='ZZ') return '属地未知'
  return regionNames?.of(code)||code
}
export function groups(areas:Area[],regions:boolean) {
  const rows=new Map<string,Area>()
  for (const row of areas) {
    const key=row.country+'/'+(regions?row.region:'')
    const item=rows.get(key)
    if (item) {item.ips+=row.ips;item.views+=row.views}
    else rows.set(key,{...row,region:regions?row.region:''})
  }
  return Array.from(rows.values())
}
export function ranking(data:Report,category:Category):Row[] {
  if (category==='page') return data.pages.map(item=>({name:item.title||columns[item.section],path:item.path,views:item.views,
    section:item.title?columns[item.section]:''}))
  if (category==='section') {
    const totals:Record<string,number>={}
    for (const daily of Object.values(data.detail)) {
      for (const [key,hits] of Object.entries(daily)) totals[key]=(totals[key]||0)+hits
    }
    return Object.entries(totals).map(([key,views])=>({name:columns[key]||key,views})).sort((a,b)=>b.views-a.views)
  }
  return (data.breakdowns[category]||[]).map(({key,views})=>({name:names[key]||names.other,views}))
}
export const weekdays=['周一','周二','周三','周四','周五','周六','周日']
export const exportsList={
  days:'每日浏览量与独立 IP',areas:'国家和地区、省级属地',pages:'热门页面与栏目',devices:'来源、设备、浏览器、系统和网络',hours:'星期与小时分布',
}
export type ExportKind=keyof typeof exportsList

// Neutralise spreadsheet formula prefixes in administrator-authored content.
function csv(rows:(number|string)[][]) {
  const quote=(value:number|string)=>{
    if (typeof value==='number') return String(value)
    const safe=/^\s*[=+\-@]/.test(value)?"'"+value:value
    return '"'+safe.replace(/"/g,'""')+'"'
  }
  return '\uFEFF'+rows.map(row=>row.map(quote).join(',')).join('\r\n')+'\r\n'
}
export function reportCSV(data:Report,kind:ExportKind) {
  if (kind==='days') return visitsCSV(data)
  if (kind==='areas') return csv([['国家或地区','省级属地','区间独立 IP','浏览量','数据来源'],
    ...data.areas.map(item=>[country(item.country),item.region,item.ips,item.views,'IP Geolocation by DB-IP (https://db-ip.com)'])])
  if (kind==='hours') return csv([['星期（北京时间）',...Array.from({length:24},(_,i)=>i+' 时')],
    ...data.hours.map((row,i)=>[weekdays[i],...row])])
  const categories:Category[]=kind==='pages'?['page','section']:['channel','device','browser','os','protocol']
  return csv([['分类','名称','页面路径','浏览量'],...categories.flatMap(category=>ranking(data,category)
    .map(item=>[labels[category],item.name,item.path||'',item.views]))])
}
