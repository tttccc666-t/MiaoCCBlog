import assert from 'node:assert/strict'
import { randomBytes } from 'node:crypto'
import { spawnSync } from 'node:child_process'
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
  for(let attempt=0; attempt<2; attempt++) {
    cli(['bin/blog','migrate'])
    assert.match(doctor(),/自检通过/)
    assert.equal(cli(['bin/blog','url']).trim(),init.split('\n')[0])
  }
  console.log('无个人资料的初始化、自检、内置图形与重复迁移测试通过。')
}
