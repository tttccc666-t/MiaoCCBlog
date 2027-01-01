import assert from 'node:assert/strict'
import { randomBytes } from 'node:crypto'
import { spawnSync } from 'node:child_process'
import { existsSync } from 'node:fs'
import { readFile } from 'node:fs/promises'
import { join } from 'node:path'

// Called by the browser suite after the Vite build, with its own empty data directory.
export function checkInstallation({php,cwd,env}) {
  const test={...env,MIAO_STORAGE:join(env.MIAO_STORAGE,'new-install-'+randomBytes(6).toString('hex'))}
  function cli(args,status=0) {
    const result=spawnSync(php,args,{cwd,env:test,encoding:'utf8'})
    assert.equal(result.status,status,'Unexpected result from '+args[0]+' '+(args[0]==='bin/blog'?args[1]:''))
    return result.stdout
  }
  const doctor=(status=0)=>{
    const text=cli(['bin/blog','doctor'],status)
    assert(!text.includes('/studio-')&&!text.includes('临时密码')&&!text.includes(test.MIAO_STORAGE))
    return text
  }
  assert.match(doctor(),/未找到数据库/)
  cli(['bin/blog','migrate'],1)
  const init=cli(['bin/blog','init','https://example.org','--blank'])
  assert.match(init,/用户名\s+admin/)
  assert.match(doctor(),/站点已初始化/)
  cli(['bin/blog','init','https://example.org'],1)
  cli(['-r',String.raw`require 'vendor/autoload.php';
    $db=new Miao\Database;
    $site=new Miao\Site($db);
    if ($site->links || $site->config['name']!=='我的博客' || $site->config['author']!=='博主'
        || $db->value('SELECT count(*) FROM posts') || $db->value('SELECT count(*) FROM series')) exit(1);
    foreach (Miao\Art::WORKS as $key=>$_) {
        if (Miao\Art::path($key)!=='/art/signal-'.$key.'.svg') exit(2);
        ob_start();require 'templates/signal.php';$xml=ob_get_clean();
        if (!(new DOMDocument)->loadXML($xml,LIBXML_NONET)) exit(3);
    }
    $db->run('DROP VIEW public_series');`])
  assert.match(doctor(1),/migrate/)
  cli(['-r',String.raw`require 'vendor/autoload.php';
    $report=(new Miao\Doctor)->report(true);
    if ($report["failed"]!==1 || !str_contains(Miao\Input::json($report),"migrate")) exit(2);`])
  for(let attempt=0; attempt<2; attempt++) {
    cli(['bin/blog','migrate'])
    assert.match(doctor(),/自检通过/)
    assert.equal(cli(['bin/blog','url']).trim(),init.split('\n')[0])
  }
  cli(['-r',String.raw`require 'vendor/autoload.php';
    $db=new Miao\Database;
    (new Miao\Site($db))->update('settings',['analytics'=>true,'audience'=>true]);
    $_SERVER['REMOTE_ADDR']='127.0.0.1';
    (new Miao\Overview($db))->view(['section'=>'home'],true);`])
  const audience=doctor()
  assert.match(audience,/访问去重密钥/)
  assert.match(audience,/本地属地库不可用/)
  assert.match(audience,/自检通过/)
  console.log('无个人资料的初始化、自检、内置图形与重复迁移测试通过。')
}

export async function checkDiagnostics({page,button,entry,browser,fits,cwd,env}) {
  const visitor=await browser.newContext()
  try {
    assert.equal((await visitor.request.get(entry+'/api/diagnostics')).status(),401)
    assert.equal((await visitor.request.post(entry+'/api/diagnostics',{headers:{'X-Miao-Request':'1'},data:{}})).status(),403)
  } finally {await visitor.close()}
  const incoming=()=>page.waitForResponse(r=>r.url()===entry+'/api/diagnostics')
  const [response]=await Promise.all([incoming(),button('版本与自检').click()])
  const report=await response.json()
  const text=JSON.stringify(report)
  const redacted=value=>!value.includes(env.MIAO_STORAGE) && !value.includes(cwd) &&
    !value.includes('studio-') && !value.includes('csrf') && !value.includes('password') && !value.includes('Fsun_God')
  assert(redacted(text),'自检不得返回入口、站点资料、路径或凭据')
  assert.equal(report.failed,0)
  const box=page.getByRole('dialog',{name:'版本与自检'})
  await box.getByText('自检通过',{exact:true}).waitFor()
  const manifest=join(cwd,'RELEASE.json')
  if (existsSync(manifest)) {
    const {version,commit}=JSON.parse(await readFile(manifest,'utf8'))
    assert.equal(report.version,version)
    assert.equal(report.commit,commit)
    assert((await box.getByRole('link',{name:version}).getAttribute('href')).endsWith('/releases/tag/'+version))
    await box.getByText(/部署清单中的 .* 个文件均匹配/).waitFor()
  } else {
    assert.equal(report.version,null)
    await box.getByRole('listitem').filter({hasText:'没有版本清单'}).getByText('源码安装或早期版本，跳过逐文件校验').waitFor()
  }
  await page.setViewportSize({width:320,height:640})
  await fits()
  assert(await box.evaluate(el=>el.scrollWidth<=el.clientWidth))
  await Promise.all([incoming(),button('重新检查').click()])
  const [download]=await Promise.all([page.waitForEvent('download'),button('下载检查报告').click()])
  assert.match(download.suggestedFilename(),/^miaocc-check-\d+\.txt$/)
  const result=await readFile(await download.path(),'utf8')
  assert(result.includes('SQLite 完整性与外键') && result.includes('自检通过') && redacted(result))
  await button('关闭自检').click()
  await box.waitFor({state:'detached'})
  await page.setViewportSize({width:1536,height:1024})
  console.log('管理员自检、来源版本、权限、手机布局与报告下载通过。')
}
