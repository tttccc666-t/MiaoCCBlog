<?php
declare(strict_types=1);

namespace Miao;

use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Node\StringContainerInterface;

/** Advisory, read-only checks against the saved site's public views. Never fetch a URL. */
final class PublicationCheck
{
    private const MAX_LINKS = 250;
    private const MAX_ISSUES = 60;
    private array $issues = [];
    private int $total = 0;
    private array $anchors = [];
    private array $checked = [];

    public function __construct(private readonly Database $db, private readonly Site $site) {}

    private function reset(): void
    {
        $this->total = 0;
        $this->issues = $this->anchors = $this->checked = [];
    }

    public function inspectEntry(array $input): array
    {
        $this->reset();
        $kind = $input['kind'] ?? '';
        if (!in_array($kind,['page','moment'],true)) {
            throw new Problem('内容类型不正确。');
        }
        $page = $kind==='page';
        $body = $input['body'] ?? '';
        $filled = Input::text($body,$page ? 100000 : 5000,'正文')!=='';
        $cover = Input::text($input['cover'] ?? '',1000,'图片地址');
        $cards = $page ? ($input['cards'] ?? []) : [];
        if (!is_array($cards) || !array_is_list($cards) || count($cards)>80) {
            throw new Problem('链接卡片列表无效。');
        }
        if ($page) {
            $id = (int)($input['id'] ?? 0);
            $slug = Input::text($input['slug'] ?? '',80,'页面地址');
            if (Input::text($input['title'] ?? '',40,'页面标题')==='') {
                $this->issue('title','请填写页面标题。');
            }
            if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N}_-]*$/uD',$slug)) {
                $this->issue('slug','请填写页面地址，以文字或数字开头，可使用短横线和下划线。');
            } elseif ($this->db->value("SELECT 1 FROM entries WHERE kind='page' AND slug=? AND id<>?",[$slug,$id])) {
                $this->issue('slug','地址已被使用，请检查现有页面和回收站。');
            }
        }
        if (!$filled && !$cards && $cover==='') {
            $this->issue('body',$page ? '请填写正文，或添加图片和链接卡片。' : '请填写说说正文或添加配图。');
        }
        if ($cover!=='' && !$this->hasImage($cover)) {
            $this->issue('cover','配图或横幅在本站图片库中不可用，请重新选择。');
        }
        $seen = [];
        foreach ($cards as $i=>$card) {
            try {
                Input::text($card['title'] ?? '',60,'卡片名称',true);
                $url = Input::url($card['url'] ?? '');
                if ($warning=$this->destination($url,false)) {
                    $this->issue('card',$warning,$i+1);
                } elseif (isset($seen[$url])) {
                    $this->issue('card','网址与第 '.$seen[$url].' 张卡片重复。',$i+1);
                }
                $seen[$url] = $i+1;
                $icon = Input::text($card['image'] ?? '',1000,'卡片图标');
                if ($icon!=='' && !$this->hasImage($icon)) {
                    $this->issue('card','卡片图标不存在，请重新选择。',$i+1);
                }
            } catch (Problem $problem) {
                $this->issue('card',$problem->getMessage(),$i+1);
            }
        }
        return $this->checkBody($body) + ['cards'=>count($cards)];
    }

    public function inspect(array $input): array
    {
        $this->reset();
        $id = is_int($input['id'] ?? null) ? $input['id'] : 0;
        $title = Input::text($input['title'] ?? '',150,'标题');
        $slug = Input::text($input['slug'] ?? '',100,'文章地址');
        $body = $input['body'] ?? '';
        $hasBody = Input::text($body,150000,'正文')!=='';
        $tags = $input['tags'] ?? [];
        if ($title==='') {
            $this->issue('title','请填写文章标题。');
        } elseif ($this->db->value('SELECT 1 FROM posts WHERE title=? AND id<>? AND deleted_at IS NULL',[$title,$id])) {
            $this->issue('title','已有同名文章，请核对标题。');
        }
        if (!$hasBody) {
            $this->issue('body','请填写文章正文。');
        }
        if ($slug!=='' && !preg_match('/^[\p{L}\p{N}][\p{L}\p{N}_-]*$/uD',$slug)) {
            $this->issue('slug','文章地址须以文字或数字开头，只可包含文字、数字、短横线和下划线。');
        } elseif ($slug!=='' && ($this->db->value('SELECT 1 FROM posts WHERE slug=? AND id<>?',[$slug,$id])
            || $this->db->value('SELECT 1 FROM post_aliases WHERE slug=? AND post_id<>?',[$slug,$id]))) {
            $this->issue('slug','这个地址已被文章或旧链接使用。');
        }
        if (!is_array($tags) || count($tags)>15 || array_filter($tags,
            static fn($tag)=>!is_string($tag) || trim($tag)==='' || mb_strlen($tag)>28)) {
            $this->issue('tags','最多添加 15 个标签，每个标签不超过 28 个字。');
        }
        $cover = Input::text($input['cover'] ?? '',1000,'封面地址');
        if ($cover!=='' && !$this->hasImage($cover)) {
            $this->issue('cover','封面在本站图片库中不可用，请重新选择。');
        }

        return $this->checkBody($body);
    }

    private function checkBody(string $body): array
    {
        $body = str_replace(["\r\n","\r"],"\n",$body);
        $lines = explode("\n",$body);
        $doc = Markdown::document($body);
        $headings = $this->headings($doc,$lines);
        $links = $images = 0;
        foreach ($doc->iterator() as $node) {
            if (!$node instanceof Link && !$node instanceof Image) {
                continue;
            }
            $image = $node instanceof Image;
            $image ? $images++ : $links++;
            if ($links+$images>self::MAX_LINKS) {
                continue;
            }
            $url = trim($node->getUrl());
            $line = $this->line($node,$lines);
            if ($image && !self::hasAlt($node)) {
                $this->issue('body','图片缺少文字说明。如果是装饰图，可以保留空说明。',$line);
            }
            $code = ($image ? 'image:' : 'link:').$url;
            if (!array_key_exists($code,$this->checked)) {
                $this->checked[$code] = $this->destination($url,$image);
            }
            if ($this->checked[$code]) {
                $this->issue('body',$this->checked[$code],$line);
            }
        }
        if ($links+$images>self::MAX_LINKS) {
            $this->issue('body','链接和图片超过 250 个，本次仅检查前 250 个。');
        }
        $characters = mb_strlen(preg_replace('/\s+/u','',$body));
        return compact('characters','links','images','headings') + [
            'issues'=>$this->issues,'total'=>$this->total,
            'minutes'=>max(1,(int)ceil(mb_strlen($body)/450)),
        ];
    }

    private function issue(string $field,string $message,int $line = 0): void
    {
        $this->total++;
        if (count($this->issues)<self::MAX_ISSUES) {
            $this->issues[] = compact('field','message','line');
        }
    }

    private function headings(Document $doc,array $lines): int
    {
        $previous = 1;
        $count = 0;
        foreach ($doc->iterator() as $node) {
            if ($node instanceof Heading) {
                $count++;
                $level = $node->getLevel();
                $this->anchors[$node->data->get('attributes/id','')] = true;
                if ($level===1) {
                    $this->issue('body','页面已有主标题，正文可以从二级标题开始。',$node->getStartLine() ?? 1);
                } elseif ($level>$previous+1) {
                    $this->issue('body',"标题从 H{$previous} 跳到了 H{$level}，请核对层级。",$node->getStartLine() ?? 1);
                }
                $previous = $level;
            } elseif ($node instanceof FencedCode && $node->parent() instanceof Document) {
                $end = $node->getEndLine();
                $last = $lines[$end-1] ?? '';
                $close = trim($last);
                if ($end===$node->getStartLine() || strspn($last,' ')>3 || strlen($close)<$node->getLength()
                    || strspn($close,$node->getChar())!==strlen($close)) {
                    $this->issue('body','代码块似乎没有结束标记。',$node->getStartLine() ?? 1);
                }
            }
        }
        return $count;
    }

    private function line(Link|Image $node,array $lines): int
    {
        $block = $node->parent();
        while ($block && !$block instanceof AbstractBlock) {
            $block = $block->parent();
        }
        $start = $block?->getStartLine() ?? 1;
        $end = min($block?->getEndLine() ?? $start,$start+200);
        for ($i=$start;$i<=$end;$i++) {
            if (str_contains($lines[$i-1] ?? '',$node->getUrl())) {
                return $i;
            }
        }
        return $start;
    }

    private static function hasAlt(Image $image): bool
    {
        foreach ($image->iterator() as $node) {
            if ($node instanceof StringContainerInterface && trim($node->getLiteral())!=='') {
                return true;
            }
        }
        return false;
    }

    private function hasImage(string $path): bool
    {
        return preg_match('~^/media/[a-f0-9]{32}\.webp$~D',$path)
            && is_file($this->db->dir.$path) && $this->db->value('SELECT 1 FROM images WHERE path=?',[$path]);
    }

    private function destination(string $url,bool $image): ?string
    {
        if ($url==='' || $url==='#' || preg_match('~^(?:https?:/{0,2}$|javascript:|vbscript:|file:|data:)~i',$url)) {
            return '链接为空、尚未填完或使用了不支持的协议。';
        }
        if ($url[0]==='#') {
            $anchor = rawurldecode(substr($url,1));
            return isset($this->anchors[$anchor]) || in_array($anchor,['main','article-body'],true)
                ? null : '没有找到对应的正文标题，请核对锚点。';
        }
        $base = $this->site->base;
        if (str_starts_with($url,$base.'/')) {
            $url = substr($url,strlen($base));
        }
        if (str_starts_with($url,'//') || !str_starts_with($url,'/')) {
            return $image && !str_starts_with($url,'https://') ? '图片未使用 HTTPS 或本站图片地址，浏览器可能无法加载。' : null;
        }
        $path = rawurldecode(preg_split('/[?#]/',$url,2)[0]);
        if (preg_match('~^/(?:studio-|me(?:/|$)|preview(?:/|$)|api/)~i',$path)) {
            return '此链接指向管理入口、接口或临时试读地址，请移除或替换。';
        }
        if (str_starts_with($path,'/media/')) {
            return $this->hasImage($path) ? null : '本站图片不存在或已被移除。';
        }
        if (preg_match('~^/post/([^/]+)$~D',$path,$m)) {
            if ($this->db->value('SELECT 1 FROM published_posts WHERE slug=?',[$m[1]])) {
                return null;
            }
            return (new Posts($this->db))->redirect($m[1])!==null
                ? '文章链接使用旧地址，建议更新为当前地址。' : '本站文章不存在或暂未公开。';
        }
        if (preg_match('~^/series/([^/]+)(?:/feed\.xml)?$~D',$path,$m)) {
            if ($this->db->value('SELECT 1 FROM public_series WHERE slug=?',[$m[1]])) {
                return null;
            }
            return (new Series($this->db))->redirect($m[1])!==null
                ? '专栏链接使用旧地址，建议更新为当前地址。' : '专栏不存在或暂未公开。';
        }
        if (preg_match('~^/page/([^/]+)$~D',$path,$m)) {
            return $this->db->value("SELECT 1 FROM public_entries WHERE kind='page' AND slug=?",[$m[1]])
                ? null : '独立页面不存在或暂未公开。';
        }
        if (preg_match('~^/moments/([1-9][0-9]*)$~D',$path,$m)) {
            return $this->db->value("SELECT 1 FROM public_entries WHERE kind='moment' AND id=?",[$m[1]])
                ? null : '说说不存在或暂未公开。';
        }
        if ($path==='/files' && !(new FileLinks($this->db))->available()) {
            return '文件分享页目前没有公开链接。';
        }
        if ($path==='/guestbook' && !$this->site->config['guestbook']) {
            return '留言板当前已关闭。';
        }
        return null;
    }
}
