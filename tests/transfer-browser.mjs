import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'

export async function checkTransfer({page,base,browser,button,errors}) {
  // The clipboard fixture was created from a real selection on the article page.
  await page.goto(base+'/library#clips')
  await page.getByRole('button',{name:'编辑笔记'}).click()
  await page.locator('textarea').fill('未保存')
  await button('迁移书架').click()
  await page.locator('#bookshelf [role=alert]').filter({hasText:'请先保存'}).waitFor()
  await button('取消').click()
  await page.evaluate(()=>{
    const saved=JSON.parse(localStorage.getItem('miaocc-books-recent')).slice(0,1)
    localStorage.setItem('miaocc-books-saved',JSON.stringify(saved))
  })
  await button('迁移书架').click()
  const download=page.waitForEvent('download')
  await button('导出备份').click()
  const json=JSON.parse(await readFile(await (await download).path(),'utf8'))
  assert.equal(json.origin,base)
  assert.equal(json.clips[0].memo,'只在浏览器中')
  assert.deepEqual(Object.keys(json).sort(),['clips','exportedAt','format','origin','recent','saved','version'])
  assert.equal(json.saved.length,1)
  assert(json.recent.length>0)
  await page.keyboard.press('Escape')
  const target=await browser.newPage({viewport:{width:390,height:844}})
  target.setDefaultTimeout(8000)
  target.on('pageerror',e=>errors.push(e.message))
  const btn=name=>target.getByRole('button',{name,exact:true})
  const preview=target.locator('.transfer')
  const failure=preview.getByRole('alert')
  const load=async data=>target.locator('input[type=file]').setInputFiles({
    name:'books.json',mimeType:'application/json',buffer:Buffer.from(JSON.stringify(data)),
  })
  const snapshot=()=>target.evaluate(()=>JSON.stringify([localStorage.getItem('miaocc-books-saved'),
    localStorage.getItem('miaocc-books-recent'),localStorage.getItem('miaocc-clips'),localStorage.getItem('miaocc-books-pause')]))
  await target.goto(base+'/library#recent')
  await btn('暂停记录').click()
  await btn('迁移书架').click()
  await preview.waitFor()
  const calls=[]
  target.on('request',r=>{if(r.method()!=='GET') calls.push(r.method())})
  const original=await snapshot()
  await load({...json,origin:'https://example.org'})
  await failure.filter({hasText:'其他站点'}).waitFor()
  await load({...json,saved:[{...json.saved[0],slug:'../unexpected'}]})
  await failure.filter({hasText:'格式不正确'}).waitFor()
  assert.equal(await snapshot(),original)
  await load(json)
  const merge=btn('确认合并')
  await merge.waitFor()
  assert.equal(await snapshot(),original)
  assert(await target.evaluate(()=>document.documentElement.scrollWidth<=innerWidth))
  // Failure on a later key must not leave bookmarks or history half imported.
  await target.evaluate(()=>{
    const set=Storage.prototype.setItem
    Storage.prototype.setItem=function(key,value) {
      if(key==='miaocc-clips') {
        Storage.prototype.setItem=set
        throw new DOMException('Full','QuotaExceededError')
      }
      return set.call(this,key,value)
    }
  })
  await merge.click()
  await failure.filter({hasText:'未能合并'}).waitFor()
  assert.equal(await snapshot(),original)
  await merge.click()
  await preview.getByRole('status').filter({hasText:'合并完成'}).waitFor()
  const updated=await snapshot()
  assert.equal(JSON.parse(updated)[3],'1')
  for(const [i,key] of ['saved','recent','clips'].entries()) assert.deepEqual(JSON.parse(JSON.parse(updated)[i]),json[key])
  await load(json)
  await preview.getByRole('status').filter({hasText:'无需重复导入'}).waitFor()
  assert(await merge.isDisabled())
  await btn('取消导入').click()
  await load({...json,clips:[{...json.clips[0],memo:'新笔记'}]})
  const conflict=target.getByLabel('笔记冲突处理')
  await conflict.waitFor()
  assert(await merge.isDisabled())
  assert.equal(await snapshot(),updated)
  await conflict.selectOption({index:1})
  await target.evaluate(()=>localStorage.setItem('miaocc-books-saved','[]'))
  await merge.click()
  await failure.filter({hasText:'重新核对'}).waitFor()
  await merge.click()
  await preview.getByRole('status').filter({hasText:'合并完成'}).waitFor()
  await btn('关闭迁移书架').click()
  await target.getByRole('button',{name:/摘录 1/}).click()
  assert.equal(await target.locator('.clip-memo').innerText(),'新笔记')
  assert.deepEqual(calls,[])
  await target.close()
  console.log('跨浏览器迁移、隐私、重复导入、笔记冲突与配额回滚测试通过。')
}
