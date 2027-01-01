import { computed, markRaw, nextTick, onBeforeUnmount, ref, type Ref } from 'vue'
import { api } from './state'
import { readStream } from './geminiStream'
import type { GeminiConfig, Result } from './gemini'
import { size } from './gemini'
import { errorMessage } from '../http'
import { assemble, compare, type Section } from './geminiDiff'

interface Turn extends Result {
  prompt:string
  sections:Section[]
  skipped:Set<number>
  manual?:string
}
function proposedText(turn:Turn) {
  return turn.sections.length ? assemble(turn.sections,turn.skipped) : turn.text || ''
}
function reviewed(turn:Turn) {
  return turn.manual ?? proposedText(turn)
}
export function useGemini(config:Ref<GeminiConfig|undefined>,context:()=>object,compareWith:()=>string) {
  const turns=ref<Turn[]>([])
  const index=ref(-1)
  const prompt=ref('')
  const answer=computed(()=>turns.value[index.value])
  const proposed=computed(()=>answer.value ? proposedText(answer.value) : '')
  const finalText=computed({
    get:()=>answer.value?.manual ?? proposed.value,
    set:value=>{ if (answer.value) answer.value.manual=value },
  })
  const incoming=ref('')
  const busy=ref(false)
  const error=ref('')
  const history=ref(false)
  const reference=ref<{prompt:string;answer:string}>()
  const progress=ref<HTMLElement>()
  let pending:AbortController|undefined
  let serial=0
  function cancel() {
    serial++
    pending?.abort()
    pending=undefined
    incoming.value=''
    busy.value=false
  }
  function reset() {
    cancel()
    turns.value=[]
    index.value=-1
    history.value=false
    reference.value=undefined
    error.value=''
  }
  function previous(again:boolean) {
    const end=index.value+(again?0:1)
    const records=turns.value.slice(0,end).map(item=>({
      prompt:item.prompt,
      answer:item.metadata ? JSON.stringify(item.metadata) : reviewed(item).trim(),
    })).filter(item=>item.answer)
    if (reference.value) records.unshift(reference.value)
    return records.slice(-4)
  }
  const recent=computed(()=>previous(false))
  const historyCount=computed(()=>recent.value.length)
  const contextTurns=computed(()=>history.value?recent.value:[])
  async function generate(again=false) {
    if (busy.value || !config.value) return
    const task=again?answer.value.prompt:prompt.value.trim()
    error.value=''
    const past=again && history.value ? previous(true) : contextTurns.value
    if (past.some(item=>size(item.answer)>30000)) {
      error.value='上次回复超过 3 万字，请取消附带对话后发送。'
      return
    }
    const id=++serial
    const controller=new AbortController()
    pending=controller
    busy.value=true
    incoming.value=''
    try {
      const result=await api<Result>('gemini-write',{
        ...context(),revision:config.value.revision,prompt:task,history:past,
      },controller.signal,response=>readStream<Result>(response,text=>{
        if (serial!==id) return
        const el=progress.value
        const follow=!el || el.scrollHeight-el.clientHeight-el.scrollTop<50
        incoming.value+=text
        if (follow) nextTick(()=>{ if (progress.value) progress.value.scrollTop=progress.value.scrollHeight })
      }))
      if (serial!==id) return
      if (!result.text && !result.metadata) throw new Error('没有收到可用的回复。')
      config.value.usage=result.usage
      if (!history.value) reference.value=undefined
      turns.value=history.value ? turns.value.slice(0,index.value+1) : []
      // Each version owns its manual edits and individual accept/reject decisions.
      const source=compareWith()
      const sections=source && result.text ? compare(source,result.text) : []
      turns.value.push({...result,prompt:task,sections:markRaw(sections),skipped:new Set<number>()})
      if (turns.value.length>10) turns.value.shift()
      index.value=turns.value.length-1
      history.value=true
      if (!again) prompt.value=''
    } catch(e) {
      if (serial===id && !controller.signal.aborted) {
        error.value=errorMessage(e)
        // A failed generation also consumes a local call. Keep the meter current.
        try {
          const fresh=await api<GeminiConfig>('gemini',undefined,controller.signal)
          if (serial===id && config.value) config.value.usage=fresh.usage
        } catch { /* retain the original error */ }
      }
    } finally {
      if (serial===id) {
        pending=undefined
        busy.value=false
        incoming.value=''
      }
    }
  }
  onBeforeUnmount(cancel)
  return {turns,index,prompt,answer,finalText,reviewed,incoming,busy,error,history,historyCount,reference,contextTurns,progress,cancel,reset,generate}
}
