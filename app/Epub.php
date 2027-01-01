<?php
declare(strict_types=1);

namespace Miao;

use ZipArchive;
use Throwable;

/** On-demand, administrator-only export. No cached books or remote image requests. */
final class Epub
{
    private ZipArchive $zip;
    private int $bytes = 0;
    private array $images = [];
    private bool $pictures = false;

    public function __construct(private readonly Database $db,private readonly Site $site) {}

    public static function supported(): bool
    {
        return class_exists(ZipArchive::class);
    }

    public function download(array $data): never
    {
        if (!is_int($data['id'] ?? null) || !is_int($data['revision'] ?? null) || !is_bool($data['pictures'] ?? null)) {
            throw new Problem('请核对要导出的专栏。');
        }
        $this->db->limit('series-epub',8,60);
        if (session_status()===PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        ignore_user_abort(true);
        $this->create($data['id'],$data['revision'],$data['pictures'],static function (string $file): void {
            header('Content-Type: application/epub+zip');
            header('Content-Disposition: attachment; filename="series.epub"');
            header('Content-Length: '.filesize($file));
            ob_end_clean();
            readfile($file);
        });
        exit;
    }

    /** Read one consistent edition, then release SQLite before doing the expensive work. */
    private function edition(int $id,int $revision): array
    {
        $this->db->pdo->beginTransaction();
        try {
            $series = $this->db->row('SELECT s.*,v.revision FROM public_series s JOIN series v ON v.id=s.id WHERE s.id=?',[$id]);
            if (!$series) {
                throw new Problem('只能导出含公开章节的公开专栏。',404);
            }
            if ($series['revision']!==$revision) {
                throw new Problem('目录已更新，请刷新后再导出。',409);
            }
            $sql = 'FROM series_posts c JOIN published_posts p ON p.id=c.post_id WHERE c.series_id=?';
            if ($this->db->value('SELECT sum(length(CAST(p.body AS BLOB))) '.$sql,[$id]) > 6*1024*1024) {
                throw new Problem('正文超过 6 MB，请拆分成较短的专栏。');
            }
            $posts = $this->db->rows('SELECT p.id,p.title,p.slug,p.cover,p.body,p.published_at '.$sql.' ORDER BY c.position',[$id]);
            if (!$posts || count($posts)!==$series['total']) {
                throw new Problem('公开篇目发生了变化，请重新导出。',409);
            }
            $this->db->pdo->commit();
            return [$series,$posts];
        } catch (Throwable $error) {
            $this->db->pdo->rollBack();
            throw $error;
        }
    }

    public function create(int $id,int $revision,bool $pictures,callable $receive): void
    {
        if (!self::supported()) {
            throw new Problem('导出电子书需要 PHP zip 扩展。',503);
        }
        [$series,$posts] = $this->edition($id,$revision);
        $file = tempnam($this->db->dir,'epub-');
        if (!$file) {
            throw new Problem('无法创建临时电子书，请检查磁盘空间。',500);
        }
        $this->zip = new ZipArchive();
        $this->bytes = 0;
        $this->pictures = $pictures;
        $this->images = [];
        try {
            if ($this->zip->open($file,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) {
                throw new Problem('无法创建电子书。',500);
            }
            $this->assemble($series,$posts);
            if (!$this->zip->close()) {
                throw new Problem('写入电子书失败，请检查剩余空间。',500);
            }
            $receive($file);
        } finally {
            unset($this->zip);
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function add(string $path,string $text): void
    {
        $this->bytes += strlen($text);
        if ($this->bytes>24*1024*1024) {
            throw new Problem('电子书未压缩内容超过 24 MB，请关闭插图后再试。');
        }
        if (!$this->zip->addFromString($path,$text)) {
            throw new Problem('添加电子书内容失败。',500);
        }
    }

    /** Convert a managed image to JPEG for readers without WebP. Never read a path supplied verbatim. */
    private function image(string $path): string
    {
        if (!$this->pictures || !preg_match('~^/media/([a-f0-9]{32})\.webp$~D',$path,$match)) {
            return '';
        }
        if (isset($this->images[$path])) {
            return $this->images[$path];
        }
        $file = $this->db->dir.'/media/'.$match[1].'.webp';
        if (!is_file($file) || is_link($file) || !$this->db->value('SELECT 1 FROM images WHERE path=?',[$path])) {
            return '';
        }
        if (count($this->images)>=80) {
            throw new Problem('插图超过 80 张，请关闭插图后再试。');
        }
        if (!function_exists('imagejpeg') || !function_exists('imagecreatefromwebp')) {
            throw new Problem('GD 未启用 JPEG 或 WebP，请关闭插图后再试。');
        }
        $size = @getimagesize($file);
        if (!$size || $size[2]!==IMAGETYPE_WEBP || min($size[0],$size[1])<1 || max($size[0],$size[1])>2400) {
            return '';
        }
        $image = @imagecreatefromwebp($file);
        if (!$image) {
            return '';
        }
        $scale = min(1,1400/max($size[0],$size[1]));
        $w = max(1,(int)round($size[0]*$scale));
        $h = max(1,(int)round($size[1]*$scale));
        $canvas = imagecreatetruecolor($w,$h);
        imagefill($canvas,0,0,imagecolorallocate($canvas,255,255,255));
        imagecopyresampled($canvas,$image,0,0,0,0,$w,$h,$size[0],$size[1]);
        ob_start();
        try {
            if (!imagejpeg($canvas,null,86)) {
                throw new Problem('图片处理失败，请关闭插图后再试。');
            }
            $encoded = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $name = 'image-'.(count($this->images)+1).'.jpg';
        $this->add('EPUB/'.$name,$encoded);
        return $this->images[$path] = $name;
    }

    private static function page(string $title,string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE html>'
            .'<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" lang="zh-CN" xml:lang="zh-CN">'
            .'<head><title>'.$title.'</title><link rel="stylesheet" type="text/css" href="reader.css"/></head>'
            .'<body>'.$body.'</body></html>';
    }

    private function assemble(array $series,array $posts): void
    {
        $this->add('mimetype','application/epub+zip');
        if (!$this->zip->setCompressionName('mimetype',ZipArchive::CM_STORE)) {
            throw new Problem('当前环境无法设置电子书格式。',500);
        }
        $this->add('META-INF/container.xml','<?xml version="1.0" encoding="UTF-8"?>'
            .'<container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container">'
            .'<rootfiles><rootfile full-path="EPUB/package.opf" media-type="application/oebps-package+xml"/></rootfiles></container>');
        $this->add('EPUB/reader.css',file_get_contents(dirname(__DIR__).'/templates/epub.css'));
        $title = EpubContent::escape($series['title']);
        $author = EpubContent::escape($this->site->config['author']);
        $name = EpubContent::escape($this->site->config['name']);
        $url = EpubContent::escape($this->site->base.Series::path($series['slug']));
        $summary = EpubContent::escape($series['summary']);
        $bookCover = $this->image($series['cover']);
        $links = [];
        foreach ($posts as $i=>$post) {
            $links['/post/'.$post['slug']] = 'chapter-'.($i+1).'.xhtml';
        }
        $renderer = new EpubContent($this->site->base,$links);
        $contents = '';
        $manifest = '<item id="toc" href="contents.xhtml" media-type="application/xhtml+xml" properties="nav"/>'
            .'<item id="css" href="reader.css" media-type="text/css"/>';
        $spine = '<itemref idref="toc"/>';
        foreach ($posts as $i=>$post) {
            $number = $i+1;
            $file = $links['/post/'.$post['slug']];
            $label = EpubContent::escape($post['title']);
            $original = EpubContent::escape($this->site->base.Posts::path($post['slug']));
            $heading = '<p class="index">第 '.$number.' 篇　/　'.count($posts).'</p><h1>'.$label.'</h1>'
                .'<p class="source">'.date('Y.m.d',$post['published_at']).'　·　<a href="'.$original.'">查看原文</a></p>';
            $cover = $this->image($post['cover']);
            if ($cover) {
                $heading .= '<img class="cover" src="'.$cover.'" alt=""/>';
            }
            $body = $renderer->render($post['body'],$this->image(...));
            $this->add('EPUB/'.$file,self::page($label,'<section epub:type="chapter">'.$heading.$body.'</section>'));
            $contents .= '<li><a href="'.$file.'">'.$label.'</a></li>';
            $manifest .= '<item id="ch'.$number.'" href="'.$file.'" media-type="application/xhtml+xml"/>';
            $spine .= '<itemref idref="ch'.$number.'"/>';
        }
        $front = '<p class="index">'.$name.'　/　专栏</p><h1>'.$title.'</h1><p class="source">'.$author.'</p>'
            .($bookCover ? '<img class="cover" src="'.$bookCover.'" alt=""/>' : '')
            .($summary!=='' ? '<p>'.$summary.'</p>' : '')
            .'<nav epub:type="toc" id="contents"><h2>目录</h2><ol>'.$contents.'</ol></nav>'
            .'<p class="source"><a href="'.$url.'">访问专栏</a>　·　'.date('Y.m.d').' 导出</p>';
        $this->add('EPUB/contents.xhtml',self::page($title,$front));
        foreach ($this->images as $file) {
            $manifest .= '<item id="'.substr($file,0,-4).'" href="'.$file.'" media-type="image/jpeg"'
                .($file===$bookCover ? ' properties="cover-image"' : '').'/>';
        }
        $this->add('EPUB/package.opf','<?xml version="1.0" encoding="UTF-8"?>'
            .'<package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="book" xml:lang="zh-CN">'
            .'<metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:identifier id="book">'.$url.'</dc:identifier>'
            .'<dc:title>'.$title.'</dc:title><dc:language>zh-CN</dc:language><dc:creator>'.$author.'</dc:creator>'
            .'<dc:publisher>'.$name.'</dc:publisher><meta property="dcterms:modified">'.gmdate('Y-m-d\TH:i:s\Z').'</meta></metadata>'
            .'<manifest>'.$manifest.'</manifest><spine>'.$spine.'</spine></package>');
    }
}
