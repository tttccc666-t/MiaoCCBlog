// npm run build && npm run test:browser. Uses a disposable installation on loopback.
// No live hostname, storage directory or administrator credentials are used.
import assert from 'node:assert/strict'
import { chromium } from 'playwright-core'
import { randomBytes } from 'node:crypto'
import { spawn, execFileSync } from 'node:child_process'
import { once } from 'node:events'
import { readFile, mkdtemp, rm } from 'node:fs/promises'
import { createServer } from 'node:net'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { setTimeout as delay } from 'node:timers/promises'
import { fileURLToPath } from 'node:url'
import { checkDiagnostics, checkInstallation } from './installation.mjs'
import { checkTransfer } from './transfer-browser.mjs'
import { checkSeries } from './series-browser.mjs'
import { checkReviews } from './reviews-browser.mjs'
import { checkPublication } from './checks-browser.mjs'
import { checkDiscovery } from './discovery-browser.mjs'
import { checkQuote } from './quote-browser.mjs'
import { checkFiles } from './files-browser.mjs'
import { checkEntries } from './entries-browser.mjs'
import { checkTraffic } from './traffic-browser.mjs'
import { checkGemini } from './gemini-browser.mjs'

const cwd=fileURLToPath(new URL('..',import.meta.url))
const php=process.env.PHP_BINARY || 'php'
const dir=await mkdtemp(join(tmpdir(),'miaocc-ui-'))
const env={...process.env,MIAO_STORAGE:dir}
let server,browser

async function installation() {
  await readFile(join(cwd,'public/build/.vite/manifest.json'))
  const socket=createServer()
  socket.listen(0,'127.0.0.1')
  await once(socket,'listening')
  const address='127.0.0.1:'+socket.address().port
  socket.close()
  await once(socket,'close')
  const base='http://'+address
  const [entry,user,pass]=execFileSync(php,['bin/blog','init',base],{cwd,env,encoding:'utf8'}).split('\n')
  assert(entry.startsWith(base+'/studio-'))
  server=spawn(php,['-S',address,'-t','public','public/index.php'],{cwd,env,stdio:'ignore'})
  for(let i=0;i<60 && server.exitCode===null;i++) {
    const ready=await fetch(base+'/',{redirect:'error'}).catch(()=>undefined)
    if(ready?.ok) return {base,entry,user:user.split(/\s+/)[1],pass:pass.split(/\s+/)[1]}
    await delay(50)
  }
  throw new Error('无法启动隔离测试站。')
}

try {
  checkInstallation({php,cwd,env})
  const {base,entry,user,pass}=await installation()
  browser=await chromium.launch({executablePath:process.env.CHROMIUM_PATH || '/usr/bin/chromium',headless:true})
  const context=await browser.newContext({viewport:{width:1536,height:1024},locale:'zh-CN',reducedMotion:'no-preference'})
  const errors=[]
  const cues=[]
  context.setDefaultTimeout(10000)
  // Illustrations are deliberately outside Git. This functional test needs no external downloads.
  await context.route('**/art/*.webp',route=>route.fulfill({status:204}))
  const page=await context.newPage()
  page.on('pageerror',e=>errors.push(e.message))
  page.on('request',r=>{if(r.url().includes('/mint-')) cues.push(r.url())})
  page.on('response',r=>{if(r.status()>=400) errors.push('HTTP '+r.status())})
  const find=selector=>page.locator(selector)
  const button=name=>page.getByRole('button',{name,exact:true})
  const link=name=>page.getByRole('link',{name,exact:true})
  const waitFor=selector=>find(selector).first().waitFor()
  const alias=async status=>{
    const response=await context.request.get(base+'/me',{maxRedirects:0})
    assert.equal(response.status(),status)
    assert.match(response.headers()['cache-control'],/no-store/)
    if(status===404) {
      assert(!response.headers().location)
      assert(!(await response.text()).includes(entry.slice(base.length)))
    } else assert.equal(new URL(response.headers().location,base).href,entry)
  }
  const fits=async()=>{
    const excess=await page.evaluate(()=>document.documentElement.scrollWidth-document.documentElement.clientWidth)
    assert(excess<=1,'页面内容超出屏幕 '+excess+' 像素')
  }

  await alias(404)
  await page.goto(base)
  await waitFor('.sound-deck')
  assert.equal(await find('.entry-tool').count(),0)
  assert.equal(cues.length,0)
  await button('试听完成').click()
  await waitFor('.sound-deck.ringing')
  assert.equal(cues.length,1)
  assert.equal(await button('开启音效').getAttribute('aria-pressed'),'false')
  await button('音效与动效').click()
  const circuit=find('.circuit-light')
  // Hold the sweep midway so the assertion cannot pass simply because it ended.
  await circuit.evaluate(node=>{
    const animation=node.getAnimations()[0]
    if (!animation) throw new Error('设置按钮没有触发光线')
    animation.pause()
    animation.currentTime=250
  })
  await page.getByRole('switch',{name:'减少动效'}).click()
  assert.equal(await find('html').getAttribute('data-motion'),'reduced')
  assert.equal(await circuit.evaluate(node=>node.getAnimations().length),0)
  assert.equal(await find('.meter').evaluate(node=>node.getAnimations({subtree:true}).length),0)
  await button('关闭设置').click()
  await page.setViewportSize({width:320,height:640})
  await fits()
  await page.setViewportSize({width:1536,height:1024})

  await page.goto(entry)
  assert.equal((await context.request.get(entry+'/api/gemini')).status(),401)
  await page.getByLabel('用户名').fill(user)
  await find('input[autocomplete="current-password"]').fill(pass)
  await page.getByLabel('在此浏览器记住入口').check()
  await button('登录').click()
  const password=randomBytes(16).toString('hex')
  await find('input[autocomplete="new-password"]').first().fill(password)
  await find('input[autocomplete="new-password"]').last().fill(password)
  await button('保存并进入管理中心').click()
  await waitFor('.stats')
  await checkDiagnostics({page,button,entry,browser,fits,cwd,env})
  await checkGemini({base,entry,page,context,button,link,fits})
  await alias(303)
  await page.goto(base)
  await waitFor('.identity.has-entry')
  await link('写第一篇文章').click()
  await waitFor('.draft-body')
  assert(page.url().endsWith('#new'))
  await page.goto(base)
  await waitFor('.identity.has-entry')
  await page.keyboard.press('Alt+m')
  await waitFor('.stats')
  await fits()
  await link('写文章').click()
  await page.getByLabel('文章标题').fill('隔离测试')
  const body=find('.draft-body')
  await body.fill('## 章节一\n\n写些 **测试文字**。\n\n## 章节二\n\n测试文字。\n\n## 章节三')
  await waitFor('.preview-copy h2')
  await body.press('Control+f')
  await page.getByLabel('查找文字').fill('测试文字')
  await page.getByLabel('替换文字').fill('$&')
  page.once('dialog',dialog=>dialog.accept())
  await button('全部替换').click()
  assert.equal((await body.inputValue()).split('$&').length,3)
  await button('撤销上次替换').click()
  assert((await body.inputValue()).includes('测试文字'))
  await button('关闭查找').click()
  await button('预览').click()
  await button('手机').click()
  await waitFor('.mobile-sample h2')
  assert((await find('.mobile-sample').boundingBox()).width<=390)
  await button('保存草稿').click()
  await page.waitForURL(/#edit\/\d+$/)
  const guest=await browser.newPage()
  const response=await guest.request.get(base+'/me',{maxRedirects:0})
  assert.equal(response.status(),404)
  assert(!(await (await guest.request.get(base)).text()).includes('隔离测试'))
  await guest.close()
  await page.keyboard.press('Control+k')
  await page.getByRole('combobox',{name:'搜索内容和操作'}).fill('隔离测试')
  await page.getByRole('option',{name:/草稿/}).waitFor()
  await page.keyboard.press('Escape')
  await button('发布文章').click()
  await waitFor('.actions a[title="查看文章"]')
  await page.goto(base)
  await waitFor('.default-cover .wave-plot')
  await find('.preview a').first().click()
  await waitFor('.side-outline nav')
  const sections=find('.side-outline nav a')
  await page.waitForFunction(()=>document.querySelector('.side-outline [aria-current]')?.textContent==='章节一')
  for (const index of [1,2,0]) {
    await sections.nth(index).click()
    await page.waitForFunction(i=>document.querySelectorAll('.side-outline nav a')[i].getAttribute('aria-current')==='location',index)
  }
  const article=page.url().split('#')[0]
  await link('编辑本文').click()
  await waitFor('.draft-body')
  assert(/#edit\/\d+$/.test(page.url()))
  assert.equal(await page.getByLabel('文章标题').inputValue(),'隔离测试')
  await page.goto(article)
  await waitFor('.side-outline nav')
  await page.evaluate(()=>{
    const range=document.createRange()
    range.selectNodeContents(document.querySelector('#article-body p'))
    document.getSelection().removeAllRanges()
    document.getSelection().addRange(range)
  })
  await find('.save-clip').click()
  await page.getByLabel('添加笔记').fill('只在浏览器中')
  await checkQuote({page,button,fits})
  await button('保存到书架').click()
  await page.goto(base+'/library#clips')
  await waitFor('.journal li')
  assert.equal(await find('.clip-memo').innerText(),'只在浏览器中')
  await page.setViewportSize({width:390,height:844})
  await checkQuote({page,button,fits,saved:true})
  await fits()
  await find('.clip-source').first().click()
  await page.waitForFunction(()=>CSS.highlights?.has('current-clip')||document.getSelection()?.toString())
  await fits()
  await page.goto(base+'/me')
  await waitFor('.stats')
  await fits()
  await button('管理菜单').click()
  await link('账户安全').click()
  await button('手机扫码').click()
  await waitFor('.entry-qr svg')
  await page.keyboard.press('Escape')
  await find('.entry-qr').waitFor({state:'detached'})
  await page.getByRole('switch',{name:'在此浏览器记住入口'}).click()
  await waitFor('.account-stack button.switch[aria-checked="false"]')
  await alias(404)
  await checkSeries({base,entry,page,browser,button,link,fits,errors})
  await checkReviews({base,entry,page,browser,button,link,fits,errors})
  await checkPublication({base,entry,page,browser,button,fits})
  await checkTransfer({page,base,browser,button,errors})
  await checkDiscovery({base,entry,page,browser,button,errors})
  await checkFiles({base,entry,page,button,fits})
  await checkEntries({base,entry,page,button,fits})
  await checkTraffic({base,entry,page,button,fits})
  assert.deepEqual(errors,[])
  console.log('隔离浏览器测试通过。')
} finally {
  await browser?.close()
  if (server && server.exitCode===null) {
    const exited=once(server,'exit')
    server.kill('SIGTERM')
    await exited
  }
  await rm(dir,{recursive:true,force:true})
}
