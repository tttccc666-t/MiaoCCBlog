<?php
declare(strict_types=1);

namespace Miao;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Extension\Footnote\FootnoteExtension;
use League\CommonMark\Extension\TaskList\TaskListItemMarker;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\StringContainerInterface;

final class Markdown
{
    private static function converter(bool $review = false): MarkdownConverter
    {
        static $converters = [];
        if (!isset($converters[(int)$review])) {
            $env = new Environment([
                'html_input' => 'escape',
                'allow_unsafe_links' => false,
                'max_nesting_level' => 30,
                'heading_permalink' => ['insert'=>'none', 'apply_id_to_heading'=>true],
                'slug_normalizer' => ['max_length'=>100],
                'max_delimiters_per_line' => 500,
                'table' => ['wrap' => ['enabled' => true, 'attributes' => ['class' => 'table-scroll']]],
                'external_link' => ['open_in_new_window' => true],
            ]);
            $env->addExtension(new CommonMarkCoreExtension());
            $env->addExtension(new GithubFlavoredMarkdownExtension());
            $env->addExtension(new ExternalLinkExtension());
            $env->addExtension(new HeadingPermalinkExtension());
            $env->addExtension(new FootnoteExtension());
            $env->addEventListener(DocumentParsedEvent::class, static function (DocumentParsedEvent $event) use ($review): void {
                $hidden = [];
                foreach ($event->getDocument()->iterator() as $node) {
                    // Keep normal links for feeds, scripts-off readers and private review.
                    if (!$review && $node instanceof Link && $node->parent() instanceof Paragraph
                        && $node->parent()->parent() instanceof Document && !$node->previous() && !$node->next()
                        && $node->firstChild() instanceof Text && !$node->firstChild()->next()
                        && FileLinks::url($node->getUrl()) !== null) {
                        $node->parent()->data->set('attributes/data-filetrans', 'link');
                    }
                    if ($review && $node instanceof Image && !preg_match('~^/media/[a-f0-9]{32}\.webp$~D',$node->getUrl())) {
                        $hidden[] = $node;
                    }
                    if ($node instanceof TaskListItemMarker) {
                        $node->data->set('attributes/aria-label', '任务完成状态');
                        $node->parent()?->parent()?->data->set('attributes/class', 'task-item');
                    }
                }
                foreach ($hidden as $image) {
                    $image->replaceWith(new Text('〔试读时隐藏外部图片〕'));
                }
            });
            $converters[(int)$review] = new MarkdownConverter($env);
        }
        return $converters[(int)$review];
    }

    public static function review(string $source): string
    {
        return self::converter(true)->convert($source)->getContent();
    }

    public static function document(string $source): Document
    {
        return self::converter()->convert($source)->getDocument();
    }

    public static function html(string $source): string
    {
        return self::converter()->convert($source)->getContent();
    }

    /** Scope Markdown footnotes and headings to one item in either timeline. */
    public static function moment(string $source, int $id): string
    {
        return preg_replace('/ (id="|href="#)(content-|fn:|fnref:)/', ' $1moment-' . $id . '-$2', self::html($source));
    }

    /** Use the same parsed headings and IDs for the body and the table of contents. */
    public static function article(string $source): array
    {
        $result = self::converter()->convert($source);
        $outline = [];
        foreach ($result->getDocument()->children() as $node) {
            if (!$node instanceof Heading || $node->getLevel() > 3) {
                continue;
            }
            $text = '';
            foreach ($node->iterator() as $child) {
                if ($child instanceof StringContainerInterface) {
                    $text .= $child->getLiteral();
                }
            }
            if (trim($text) !== '') {
                $outline[] = ['id'=>$node->data->get('attributes/id'), 'level'=>$node->getLevel(), 'text'=>$text];
            }
        }
        return ['html'=>$result->getContent(), 'outline'=>$outline];
    }

    public static function excerpt(string $body): string
    {
        $plain = html_entity_decode(strip_tags(self::html($body)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $plain)), 0, 260, '…');
    }
}
