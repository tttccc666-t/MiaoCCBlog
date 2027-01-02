import assert from 'node:assert/strict'
import {readFile} from 'node:fs/promises'

const bank=JSON.parse(await readFile(new URL('../resources/audio/cues.json',import.meta.url),'utf8'))

// Exercise the actual lazy MP3 and AudioBufferSourceNode. A coloured icon
// alone can't tell us whether anything audible was decoded or played twice.
export async function checkFeedback({page,find,button,waitFor,cues,fits}) {
  const setting=name=>page.getByRole('switch',{name,exact:true})
  const pressed=async name=>await setting(name).getAttribute('aria-checked')==='true'
  const saved=()=>page.evaluate(()=>JSON.parse(localStorage.getItem('miaocc-feedback')))
  const played=async(expected=1)=>{
    if (expected) await page.waitForFunction(n=>window.plays.length>=n,expected)
    else await page.waitForTimeout(190)
    const rows=await page.evaluate(()=>window.plays.splice(0))
    assert.equal(rows.length,expected,JSON.stringify(rows))
    for (const {peak,onset} of rows) {
      assert(peak>.03 && peak<1)
      assert(onset>=0 && onset<.025)
    }
    return rows
  }
  await waitFor('.feedback-tool')
  assert.equal(await find('.entry-tool,.sound-deck,#sound-dock,[aria-label^="试听完成"]').count(),0)
  assert.equal(cues.length,0)
  await page.evaluate(()=>{
    window.plays=[]
    const start=AudioBufferSourceNode.prototype.start
    AudioBufferSourceNode.prototype.start=function(time,offset,duration) {
      const rate=this.buffer.sampleRate
      const signal=this.buffer.getChannelData(0).subarray(Math.round(offset*rate),Math.round((offset+duration)*rate))
      window.plays.push({offset,duration,peak:signal.reduce((v,s)=>Math.max(v,Math.abs(s)),0),
        onset:signal.findIndex(v=>Math.abs(v)>.013)/rate})
      start.call(this,time,offset,duration)
    }
  })
  await find('.profile h1').click()
  const variants=[]
  for (const control of [find('.main-nav>a').first(),find('.main-nav>a').nth(1),find('.nav-shelf svg')]) {
    await control.hover()
    const [sound]=await played()
    assert.equal(sound.duration,bank.hover.duration)
    variants.push(sound.offset)
  }
  assert.equal(new Set(variants).size,3)
  await find('.nav-shelf').hover({position:{x:5,y:22}})
  await played(0) // Moving between an icon and its parent isn't a second hover.
  await find('.nav-shelf').evaluate(el=>{
    const move=()=>el.dispatchEvent(new PointerEvent('pointermove',{bubbles:true,pointerType:'mouse'}))
    el.dispatchEvent(new Event('pointercancel',{bubbles:true}))
    move()
    el.dispatchEvent(new Event('pointercancel',{bubbles:true}))
    el.dispatchEvent(new PointerEvent('pointermove',{bubbles:true,pointerType:'touch'}))
  })
  await played(0)
  await find('.main-nav>a').first().focus()
  await page.keyboard.press('Tab')
  assert.equal((await played())[0].duration,bank.hover.duration)
  await button('音效与动效').click()
  assert.equal((await played())[0].duration,bank.open.duration)
  assert.equal(await find('.fx-samples button').count(),Object.keys(bank).length)
  assert(await pressed('界面音效'))
  await setting('悬停音效').click()
  await played()
  await button('试听完成').hover()
  await played(0)
  for (const {label,duration} of Object.values(bank)) {
    await button('试听'+label).press('Enter')
    assert.equal((await played())[0].duration,duration)
  }
  assert.equal(cues.length,1)

  await page.keyboard.press('Shift+m')
  assert(!await pressed('界面音效'))
  await button('试听完成').click()
  assert.equal((await played())[0].duration,bank.confirm.duration)
  assert(!(await saved()).enabled)
  await page.getByRole('slider',{name:'音量'}).press('Home')
  assert(await button('试听完成').isDisabled())
  await setting('界面音效').click()
  assert((await saved()).volume>0)
  await played()
  await page.keyboard.press('Escape')
  await played()
  await find('.main-nav>a').first().hover()
  await played(0)
  await button('搜索文章').click()
  await played()
  await page.keyboard.press('Shift+m')
  assert((await saved()).enabled,'在搜索框打字时不应触发静音')
  await page.keyboard.press('Escape')
  await played()
  await page.keyboard.press('Shift+m')
  await button('音效与动效').click()
  await setting('悬停音效').click()
  await played(0)
  assert(!await pressed('界面音效'))
  assert(await pressed('悬停音效'))

  const sky=find('.hud')
  const animations=()=>sky.evaluate(node=>node.getAnimations({subtree:true}).length)
  assert((await animations())>0)
  await page.emulateMedia({reducedMotion:'reduce'})
  await waitFor('html[data-motion="reduced"]')
  assert(await setting('减少动效').isDisabled())
  assert.equal(await animations(),0)
  await page.emulateMedia({reducedMotion:'no-preference'})
  await waitFor('html:not([data-motion])')
  await setting('减少动效').click()
  assert.equal(await find('html').getAttribute('data-motion'),'reduced')
  assert.equal(await animations(),0)
  await page.setViewportSize({width:320,height:640})
  await fits()
  assert(await find('.feedback-sheet').evaluate(el=>el.scrollWidth<=el.clientWidth))
  await button('关闭设置').click()
  await page.setViewportSize({width:1536,height:1024})
  await page.reload()
  await waitFor('.feedback-tool')
  await find('.main-nav>a').first().hover()
  await find('.theme-switch').click()
  await waitFor('html[data-theme="night"]:not([data-shifting])')
  await find('.theme-switch').click()
  await waitFor('html[data-theme="day"]:not([data-shifting])')
  assert.equal(cues.length,1,'已静音的页面不应再请求音效')
  assert.equal(await animations(),0)

  // Replacing an in-progress theme transition and leaving for an ordinary
  // HTML page must not cause an unhandled ViewTransition rejection.
  const preference=await saved()
  await button('音效与动效').click()
  await setting('减少动效').click()
  await button('关闭设置').click()
  await find('.theme-switch').evaluate(el=>{el.click();el.click()})
  await waitFor('html[data-theme="day"]:not([data-shifting])')
  await page.route('**/test-plain-page',r=>r.fulfill({contentType:'text/html',body:'<p>OK</p>'}),{times:1})
  await page.evaluate(()=>location.assign('/test-plain-page'))
  await page.waitForURL('**/test-plain-page')
  await page.getByText('OK',{exact:true}).waitFor()
  await page.evaluate(data=>localStorage.setItem('miaocc-feedback',JSON.stringify(data)),preference)
  console.log('按需加载、音频解码、悬停与焦点、试听、静音、转场、动效偏好和移动端设置通过。')
}
