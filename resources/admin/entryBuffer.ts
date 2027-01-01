import { computed, nextTick, shallowRef, watch, type Ref } from 'vue'
import { notify } from './state'
import { type Selection } from './entryMarkdown'

type Step={before:Selection;after:Selection}
export function useEntryBuffer(body:Ref<string>,editor:Ref<HTMLTextAreaElement|undefined>,limit:number) {
  const undoStack=shallowRef<Step[]>([])
  const redoStack=shallowRef<Step[]>([])
  const selection=shallowRef({start:0,end:0})
  let lastWrite=body.value
  let before:Selection|undefined
  let group=''
  let time=0

  function current():Selection {
    const el=editor.value
    return {value:body.value,start:el?.selectionStart??0,end:el?.selectionEnd??0}
  }
  function readSelection() {
    const el=editor.value
    if (el) selection.value={start:el.selectionStart,end:el.selectionEnd}
  }
  function measureCaret(s:Selection) {
    const el=editor.value
    if (!el?.clientWidth) return
    // Measure wrapped lines using the same typography as the actual textarea.
    const mirror=el.parentElement?.querySelector<HTMLDivElement>('.match-layer')?.cloneNode(false) as HTMLDivElement|undefined
    if (!mirror) return
    mirror.style.width=el.clientWidth+'px'
    mirror.style.visibility='hidden'
    mirror.textContent=s.value.slice(0,s.start)
    const caret=document.createElement('span')
    caret.textContent='\u200b'
    mirror.append(caret)
    el.after(mirror)
    const top=caret.offsetTop
    const height=caret.offsetHeight
    mirror.remove()
    return {top:top-el.scrollTop,bottom:top+height-el.scrollTop}
  }
  function setCaret(s:Selection) {
    const el=editor.value
    if (!el || el.hidden) return
    el.focus({preventScroll:true})
    el.setSelectionRange(s.start,s.end)
    readSelection()
    if (el.scrollHeight<=el.clientHeight || !el.clientWidth) return
    const box=measureCaret(s)
    if (box && (box.top<4 || box.bottom>el.clientHeight-8)) el.scrollTop+=box.top-el.clientHeight*.5
  }
  function record(previous:Selection,after:Selection,type='') {
    if (previous.value===after.value) return
    const now=performance.now()
    const last=undoStack.value.at(-1)
    const combine=last && type && group===type && now-time<750 && last.after.end===previous.start &&
      previous.start===previous.end && last.after.value===previous.value
    const step={before:combine?last.before:previous,after}
    undoStack.value=[...undoStack.value.slice(-79,combine?-1:undefined),step]
    redoStack.value=[]
    time=now
    group=type
  }
  function write(s:Selection,focus=true) {
    before=undefined
    lastWrite=s.value
    body.value=s.value
    if (focus) nextTick(()=>setCaret(s))
    else nextTick(readSelection)
  }
  function apply(s:Selection) {
    if (s.value.length>limit) {
      notify('插入后会超过 '+limit+' 字符，正文已保留。',true)
      return false
    }
    record(current(),s)
    write(s)
    return true
  }
  function travel(redo=false) {
    const from=redo?redoStack:undoStack
    const to=redo?undoStack:redoStack
    const step=from.value.at(-1)
    if (!step) return
    group=''
    from.value=from.value.slice(0,-1)
    to.value=[...to.value,step]
    write(redo?step.after:step.before)
  }

  let inputType=''
  function beforeInput(event:Event) {
    const e=event as InputEvent
    const type=e.inputType
    if (e.cancelable && (type==='historyUndo'||type==='historyRedo')) {
      e.preventDefault()
      travel(type==='historyRedo')
      return
    }
    if (e.isComposing) {inputType='';return}
    before=current()
    inputType=['insertText','deleteContentBackward','deleteContentForward'].includes(type)?type:''
  }
  // Vue's textarea v-model defers updates during IME composition. The committed
  // string, toolbar changes, finder and Gemini edits share a bounded undo stack.
  const draft=computed({
    get:()=>body.value,
    set:(value:string)=>{
      const previous=before?.value===body.value?before:{value:body.value,...selection.value}
      const next={...current(),value}
      record(previous,next,inputType)
      inputType=''
      write(next,false)
    }
  })
  watch(body,(value,previous)=>{
    if (value===lastWrite) return
    record({value:previous,...selection.value},{value,start:0,end:0})
    lastWrite=value
    before=undefined
    nextTick(readSelection)
  })
  return {current,apply,travel,draft,beforeInput,readSelection,selection,setCaret,measureCaret,
    canUndo:computed(()=>!!undoStack.value.length),canRedo:computed(()=>!!redoStack.value.length)}
}
