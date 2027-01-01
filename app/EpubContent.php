<?php
declare(strict_types=1);

namespace Miao;

use DOMDocument;
use DOMElement;
use DOMNode;

/** Rebuild the CommonMark output as static XHTML with local fragments and book-relative links. */
final class EpubContent
{
    private const TAGS = ['p','h1','h2','h3','h4','h5','h6','ul','ol','li','blockquote','pre','code','strong','em',
        'del','s','a','sup','sub','table','thead','tbody','tr','td','th','div','span','hr','br'];

    private array $targets = [];

    public function __construct(private readonly string $base, private readonly array $chapters) {}

    public static function escape(string $text): string
    {
        return htmlspecialchars($text,ENT_XML1|ENT_QUOTES|ENT_DISALLOWED|ENT_SUBSTITUTE,'UTF-8');
    }

    /** Return a path only for the exact same origin. Never fetch a URL. */
    private function local(string $url): ?string
    {
        if (str_starts_with($url,$this->base.'/')) {
            $url = substr($url,strlen($this->base));
        }
        return str_starts_with($url,'/') && !str_starts_with($url,'//') ? $url : null;
    }

    private function link(string $url): string
    {
        if (str_starts_with($url,'#')) {
            $id = $this->targets[rawurldecode(substr($url,1))] ?? null;
            return $id ? '#'.$id : '';
        }
        $path = $this->local($url);
        if ($path !== null) {
            $key = rawurldecode($path);
            if (isset($this->chapters[$key])) {
                return $this->chapters[$key];
            }
            $url = $this->base.$path;
        } elseif (str_starts_with($url,'//')) {
            $url = 'https:'.$url;
        }
        try {
            return Input::url($url,true);
        } catch (Problem) {
            return '';
        }
    }

    public function render(string $source, callable $image): string
    {
        $dom = new DOMDocument('1.0','UTF-8');
        $markup = Markdown::html($source);
        if (!@$dom->loadHTML('<!doctype html><html><head><meta charset="UTF-8"></head><body>'.$markup.'</body></html>',
            LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)) {
            throw new Problem('有一篇文章无法排版，请检查正文。');
        }
        $this->targets = [];
        // Generated anchors (e.g. footnotes) can contain Unicode and punctuation.
        foreach ($dom->getElementsByTagName('*') as $element) {
            if ($element->hasAttribute('id') && in_array($element->tagName,self::TAGS,true)) {
                $id = $element->getAttribute('id');
                if (isset($this->targets[$id])) {
                    $element->removeAttribute('id');
                } else {
                    $this->targets[$id] = 'ref-'.(count($this->targets)+1);
                }
            }
        }
        $body = $dom->getElementsByTagName('body')->item(0);
        if (!$body) {
            throw new Problem('没有可导出的正文。');
        }
        return $this->children($body,$image);
    }

    private function children(DOMNode $parent, callable $image): string
    {
        $result = '';
        foreach ($parent->childNodes as $node) {
            if ($node->nodeType===XML_TEXT_NODE) {
                $result .= self::escape($node->nodeValue);
                continue;
            }
            if (!$node instanceof DOMElement) {
                continue;
            }
            $tag = $node->tagName;
            if ($tag==='img') {
                $alt = self::escape($node->getAttribute('alt') ?: '插图');
                $path = $this->local($node->getAttribute('src'));
                $file = $path ? $image($path) : '';
                $result .= $file ? '<img alt="'.$alt.'" src="'.$file.'"/>' : '<span class="alt">〔'.$alt.'〕</span>';
                continue;
            }
            if ($tag==='input') {
                $result .= $node->hasAttribute('checked') ? '☑ ' : '☐ ';
                continue;
            }
            if (!in_array($tag,self::TAGS,true)) {
                $result .= $this->children($node,$image);
                continue;
            }
            $id = $node->hasAttribute('id') ? $this->targets[$node->getAttribute('id')] ?? null : null;
            $attrs = $id ? ' id="'.$id.'"' : '';
            if ($tag==='hr' || $tag==='br') {
                $result .= '<'.$tag.$attrs.'/>';
                continue;
            }
            if ($tag==='a') {
                $href = $this->link($node->getAttribute('href'));
                if ($href) {
                    $attrs .= ' href="'.self::escape($href).'"';
                } else {
                    $tag = 'span';
                }
            } elseif ($tag==='ol' && preg_match('/^[0-9]{1,9}$/D',$node->getAttribute('start'))) {
                $attrs .= ' start="'.$node->getAttribute('start').'"';
            } elseif ($tag==='h1') {
                $tag = 'h2';
            }
            $result .= '<'.$tag.$attrs.'>'.$this->children($node,$image).'</'.$tag.'>';
        }
        return $result;
    }
}
