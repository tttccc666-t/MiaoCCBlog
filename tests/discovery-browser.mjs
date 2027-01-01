import assert from 'node:assert/strict'

export async function checkDiscovery({base,entry,page,browser,button,errors}) {
  const category='小工具 & 手记'
  const tag='C++ & 猫'
  const title='星空 · 编写一张卡片'
  await page.setViewportSize({width:1440,height:960})
  await page.goto(entry+'#new')
  await page.getByLabel('文章标题').fill(title)
  await page.locator('.draft-body').fill('本文用于测试多条件搜索和主题订阅。')
  await page.getByLabel('分类',{exact:true}).fill(category)
  await page.locator('#tag-input').fill(tag)
  await page.locator('#tag-input').press('Enter')
  await button('发布文章').click()
  await page.waitForURL(/#edit\/\d+$/)
  const guest=await browser.newContext({locale:'zh-CN',viewport:{width:390,height:844}})
  guest.setDefaultTimeout(10000)
  await guest.addInitScript(()=>Object.defineProperty(navigator,'clipboard',{
    value:{writeText:async text=>{window.copied=text}},configurable:true
  }))
  const reader=await guest.newPage()
  const fit=async()=>assert(await reader.evaluate(()=>document.documentElement.scrollWidth<=innerWidth))
  reader.on('pageerror',e=>errors.push(e.message))
  reader.on('response',r=>{if(r.status()>=400) errors.push('discovery HTTP '+r.status())})
  const click=name=>reader.getByRole('button',{name,exact:true}).click()
  await reader.goto(base)
  await click('搜索文章')
  await reader.getByRole('searchbox',{name:'搜索关键词'}).fill('星空')
  const scope=reader.getByRole('group',{name:'内容类型'})
  await scope.getByRole('button',{name:'专栏'}).click()
  await reader.getByText('这一类里没有匹配的内容。').waitFor()
  await scope.getByRole('button',{name:'文章'}).click()
  await reader.locator('.results a').filter({hasText:title}).waitFor()
  await reader.getByRole('link',{name:'查看全部结果与筛选'}).click()
  await reader.locator('.search-filters').waitFor()
  assert.equal(await reader.locator('select[name=kind]').inputValue(),'post')
  await reader.getByLabel('发布时间').selectOption('30')
  await reader.getByLabel('结果排序').selectOption('oldest')
  await click('搜索')
  await reader.waitForURL(/period=30&order=oldest/)
  assert.equal(await reader.locator('.search-hits h2').count(),1)
  await fit()
  await reader.getByRole('link',{name:'清除筛选'}).click()
  await reader.waitForURL(url=>!url.searchParams.has('kind')&&url.searchParams.get('q')==='星空')
  await reader.setViewportSize({width:320,height:640})
  await fit()
  for (const [key,value,label,path] of [['category',category,'分类','/'],['tag',tag,'标签','/tags']]) {
    const qs='?'+key+'='+encodeURIComponent(value)
    const endpoint=base+'/feed.xml'+qs
    await reader.goto(base+'/subscribe')
    await reader.getByLabel('订阅'+label,{exact:true}).selectOption(value)
    await click('复制'+label+' RSS 地址')
    await reader.waitForFunction(url=>window.copied===url,endpoint)
    await fit()
    assert((await (await guest.request.get(endpoint)).text()).includes(title))
    await reader.goto(base+path+qs)
    assert.equal(await reader.locator('a.rss').getAttribute('href'),'/feed.xml'+qs)
    assert.equal(await reader.locator('link[rel=alternate][type="application/rss+xml"]').first().getAttribute('href'),'/feed.xml'+qs)
    await fit()
  }
  await guest.close()
  console.log('快捷搜索、组合筛选、移动端与分类和标签 RSS 订阅通过。')
}
