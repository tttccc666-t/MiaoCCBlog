import assert from 'node:assert/strict'
import {randomBytes} from 'node:crypto'

// This installation is on loopback. Its link fallback must work without contacting FileTrans.
export async function checkFiles({base,entry,page,button,fits}) {
  const external=[]
  const observe=r=>{if (r.url().startsWith('https://filetrans.')) external.push(r.method())}
  page.on('request',observe)
  const url='https://filetrans.dev/s/'+randomBytes(24).toString('base64url')
  const dialog=page.locator('.ft-dialog')
  const address=dialog.locator('input[type=url]')
  const add=async()=>{
    await button('添加链接').click()
    await dialog.waitFor()
  }
  const submit=async name=>{
    await button(name).click()
    await dialog.waitFor({state:'detached'})
  }
  const paste=async target=>target.evaluate((el,url)=>{
    const data=new DataTransfer()
    data.setData('text/plain',url+'\n访问码：not-imported')
    el.dispatchEvent(new ClipboardEvent('paste',{clipboardData:data,cancelable:true,bubbles:true}))
  },url)
  try {
    await page.goto(entry+'#files')
    await page.setViewportSize({width:320,height:680})
    await add()
    await address.fill(url+'?x=1')
    assert(await button('保存到列表').isDisabled())
    await paste(address)
    assert.equal(await address.inputValue(),url)
    await dialog.getByPlaceholder('留空时自动读取公开标题').fill('测试收集')
    await fits()
    await submit('保存到列表')
    await page.locator('.ft-grid').getByText('仅后台列表').waitFor()
    const home=await (await page.request.get(base+'/')).text()
    assert(!home.includes('href="/files"') && !home.includes(url))
    await button('编辑文件分享').click()
    await dialog.getByLabel('在文件页公开').check()
    await submit('保存并公开')
    await page.locator('.ft-grid').getByText('已在文件页公开').waitFor()
    await page.goto(base+'/files')
    const card=page.locator('.file-collection .ft-card')
    await card.waitFor()
    assert.equal(await card.locator('a').getAttribute('href'),url)
    assert(!(await page.content()).includes('not-imported'))
    await fits()
    await page.setViewportSize({width:1440,height:960})
    await page.goto(entry+'#new')
    await page.getByLabel('文章标题').fill('分享文件的草稿')
    const body=page.locator('.draft-body')
    await body.fill('第一段')
    await button('插入文件分享').click()
    await button('从已保存选择').click()
    await button('选用此链接').click()
    await submit('插入正文')
    assert.equal(await body.inputValue(),'第一段\n\n[测试收集]('+url+')\n\n')
    await button('预览').click()
    await page.locator('.preview-copy .ft-card').waitFor()
    await button('编辑').click()
    await body.fill('')
    await paste(body)
    assert.equal(await body.inputValue(),url)
    await button('保存草稿').click()
    await page.waitForURL(/#edit\/\d+$/)
    await page.goto(entry+'#files')
    page.once('dialog',async prompt=>prompt.accept())
    await button('移除文件分享').click()
    await page.getByText('还没有保存文件链接').waitFor()
    assert(!(await (await page.request.get(base+'/')).text()).includes('href="/files"'))
    assert.deepEqual(external,[])
    console.log('文件链接识别、移除访问码、可见性、编辑器插入与无外部请求回退通过。')
  } finally {
    page.off('request',observe)
  }
}
