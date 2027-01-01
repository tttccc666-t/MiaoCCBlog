import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'

export async function checkQuote({page,button,fits,saved=false}) {
  const memo='只在浏览器中'
  if (saved) {
    await page.setViewportSize({width:320,height:640})
    await fits()
    assert(await page.locator('.journal-actions small').evaluate(el=>
      el.offsetHeight<=parseFloat(getComputedStyle(el).lineHeight)+1 && el.scrollWidth<=el.clientWidth))
    await page.setViewportSize({width:390,height:844})
  }
  const card=page.locator('.quote-card')
  const photo=card.locator('img')
  const download=async()=>{
    const [file]=await Promise.all([
      page.waitForEvent('download'),
      card.getByRole('link',{name:'保存 PNG'}).click(),
    ])
    assert.match(file.suggestedFilename(),/隔离测试-摘录\.png$/)
    const png=await readFile(await file.path())
    assert.equal(png.subarray(0,8).toString('hex'),'89504e470d0a1a0a')
    assert.equal(png.readUInt32BE(16),1080)
    const height=png.readUInt32BE(20)
    assert(height>=900 && height<=4096)
    return png
  }
  const traffic=[]
  const monitor=req=>{if(req.method()!=='GET' || req.url().includes(encodeURIComponent(memo)))traffic.push(req.method())}
  page.on('request',monitor)
  await page.evaluate(()=>{
    const draw=CanvasRenderingContext2D.prototype.fillText
    window.painted=[]
    window.restoreCanvas=()=>{CanvasRenderingContext2D.prototype.fillText=draw}
    CanvasRenderingContext2D.prototype.fillText=function(text,...args){
      if(this.canvas.width===1080)window.painted.push(text)
      return draw.call(this,text,...args)
    }
  })
  try {
    await button('生成摘录图片').click()
    await photo.waitFor()
    await photo.evaluate(el=>el.decode())
    assert.equal(await photo.evaluate(el=>el.naturalWidth),1080)
    assert(!(await card.innerText()).includes(memo))
    const initial=await photo.evaluate(el=>el.width)
    const zoom=button('放大预览')
    await zoom.click()
    assert(await photo.evaluate(el=>el.width)>initial)
    await fits()
    await zoom.press('Enter')
    assert.equal(await photo.evaluate(el=>el.width),initial)
    const toggle=card.getByLabel('附原文二维码')
    assert(await toggle.isChecked())
    assert.equal(await card.locator('[hidden] svg path[d]').count(),1)
    if (!saved) {
      await button('夜海').click()
      await photo.waitFor()
      const night=await download()
      await button('樱雨').click()
      await photo.waitFor()
      const rose=await download()
      assert(!rose.equals(night),'配色应实际改变下载的图片')
      await button('方形').click()
      await photo.waitFor()
      const square=await download()
      assert.equal(square.readUInt32BE(20),1080)
      await button('黑体').click()
      await photo.waitFor()
      assert(!square.equals(await download()),'字体设置应实际改变排版')
      await button('素笺').click()
      await photo.waitFor()
      const plain=await download()
      assert(!square.equals(plain))
      await toggle.uncheck()
      await photo.waitFor()
      assert.equal(await card.locator('[hidden] svg').count(),0)
      assert(!plain.equals(await download()),'关闭二维码后应重新排版')
    }
    const painted=await page.evaluate(()=>window.painted.join(''))
    assert(painted.includes('测试文字') && painted.includes('隔离测试'))
    assert(!painted.includes(memo) && !painted.includes('#clip-'),'不得把私人信息画进图片')
    await button('关闭摘录图片').click()
    await card.waitFor({state:'detached'})
    assert.deepEqual(traffic,[])
  } finally {
    page.off('request',monitor)
    await page.evaluate(()=>{window.restoreCanvas();delete window.restoreCanvas;delete window.painted})
  }
  if (saved) console.log('文章摘录与书架生成 PNG、预览缩放、切换配色、二维码开关、下载和笔记隔离通过。')
  else assert.equal(await page.getByLabel('添加笔记').inputValue(),memo)
}
