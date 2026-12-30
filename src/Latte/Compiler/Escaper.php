<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Compiler;

use Latte\Compiler\Nodes\Html\ElementNode;
use Latte\ContentType;
use Latte\Runtime\{Filters, HtmlHelpers};
use function count, is_string;


/**
 * Context-aware escaping.
 */
final class Escaper
{
	public const
		Text = 'text',
		JavaScript = 'js',
		Css = 'css',
		ICal = 'ical',
		Url = 'url';

	public const
		HtmlText = 'html',
		HtmlComment = 'html/comment',
		HtmlBogusTag = 'html/bogus',
		HtmlRawText = 'html/raw',
		HtmlForeign = 'html/foreign', // <script> and <style> in <svg> and <math>
		HtmlCdata = 'html/cdata', // the same with the content in <![CDATA[ ]]>
		HtmlTag = 'html/tag',
		HtmlAttribute = 'html/attr';

	private const Convertors = [
		self::Text => [
			self::HtmlText => 'escapeHtmlText',
			self::HtmlAttribute => 'escapeHtmlAttr',
			self::HtmlAttribute . '/' . self::JavaScript => 'escapeHtmlAttr',
			self::HtmlAttribute . '/' . self::Css => 'escapeHtmlAttr',
			self::HtmlComment => 'escapeHtmlComment',
			'xml' => 'escapeXmlText',
			'xml/attr' => 'escapeXmlAttr',
		],
		self::JavaScript => [
			self::HtmlText => 'escapeHtmlText',
			self::HtmlAttribute => 'escapeHtmlAttr',
			self::HtmlAttribute . '/' . self::JavaScript => 'escapeHtmlAttr',
			self::HtmlRawText . '/' . self::JavaScript => 'convertJSToHtmlRawText',
			self::HtmlForeign . '/' . self::JavaScript => 'escapeForeignText',
			self::HtmlCdata . '/' . self::JavaScript => 'escapeCdata',
			self::HtmlComment => 'escapeHtmlComment',
		],
		self::Css => [
			self::HtmlText => 'escapeHtmlText',
			self::HtmlAttribute => 'escapeHtmlAttr',
			self::HtmlAttribute . '/' . self::Css => 'escapeHtmlAttr',
			self::HtmlRawText . '/' . self::Css => 'convertJSToHtmlRawText',
			self::HtmlForeign . '/' . self::Css => 'escapeForeignText',
			self::HtmlCdata . '/' . self::Css => 'escapeCdata',
			self::HtmlComment => 'escapeHtmlComment',
		],
		self::HtmlText => [
			self::Text => 'convertHtmlToText',
			self::HtmlAttribute => 'convertHtmlToHtmlAttr',
			self::HtmlAttribute . '/' . self::JavaScript => 'convertHtmlToHtmlAttr',
			self::HtmlAttribute . '/' . self::Css => 'convertHtmlToHtmlAttr',
			self::HtmlComment => 'escapeHtmlComment',
			self::HtmlRawText . '/' . self::HtmlText => 'convertHtmlToHtmlRawText',
		],
		self::HtmlAttribute => [
			self::HtmlText => 'convertHtmlAttrToHtml',
		],
		self::HtmlRawText . '/' . self::Text => [
			self::HtmlForeign . '/' . self::Text => 'escapeForeignText',
			self::HtmlCdata . '/' . self::Text => 'escapeCdata',
		],
		self::HtmlRawText . '/' . self::JavaScript => [
			self::HtmlForeign . '/' . self::JavaScript => 'escapeForeignText',
			self::HtmlCdata . '/' . self::JavaScript => 'escapeCdata',
		],
		self::HtmlRawText . '/' . self::Css => [
			self::HtmlForeign . '/' . self::Css => 'escapeForeignText',
			self::HtmlCdata . '/' . self::Css => 'escapeCdata',
		],
		self::HtmlForeign . '/' . self::Text => [
			self::HtmlRawText . '/' . self::Text => 'convertForeignToHtmlRawText',
			self::HtmlCdata . '/' . self::Text => 'convertForeignToCdata',
		],
		self::HtmlForeign . '/' . self::JavaScript => [
			self::HtmlRawText . '/' . self::JavaScript => 'convertForeignToHtmlRawText',
			self::HtmlCdata . '/' . self::JavaScript => 'convertForeignToCdata',
		],
		self::HtmlForeign . '/' . self::Css => [
			self::HtmlRawText . '/' . self::Css => 'convertForeignToHtmlRawText',
			self::HtmlCdata . '/' . self::Css => 'convertForeignToCdata',
		],
		self::HtmlCdata . '/' . self::Text => [
			self::HtmlRawText . '/' . self::Text => 'convertCdataToHtmlRawText',
			self::HtmlForeign . '/' . self::Text => 'convertCdataToForeign',
		],
		self::HtmlCdata . '/' . self::JavaScript => [
			self::HtmlRawText . '/' . self::JavaScript => 'convertCdataToHtmlRawText',
			self::HtmlForeign . '/' . self::JavaScript => 'convertCdataToForeign',
		],
		self::HtmlCdata . '/' . self::Css => [
			self::HtmlRawText . '/' . self::Css => 'convertCdataToHtmlRawText',
			self::HtmlForeign . '/' . self::Css => 'convertCdataToForeign',
		],
	];

	private string $state = '';
	private string $tag = '';
	private string $subType = '';


	public function __construct(
		private string $contentType,
	) {
		$this->state = in_array($contentType, [ContentType::Html, ContentType::Xml], true)
			? self::HtmlText
			: $contentType;
	}


	public function getContentType(): string
	{
		return $this->contentType;
	}


	public function getState(): string
	{
		return $this->state;
	}


	public function export(): string
	{
		return $this->state . ($this->subType ? '/' . $this->subType : '');
	}


	public function enterContentType(string $type): void
	{
		$this->contentType = $this->state = $type;
	}


	public function enterHtmlText(ElementNode $el): void
	{
		if ($el->isRawText()) {
			$this->state = self::HtmlRawText;
			if ($el->is('script')) {
				$type = $el->getAttribute('type');
				$this->subType = is_string($type)
					? HtmlHelpers::classifyScriptType($type)
					: self::JavaScript; // missing or dynamic type attribute
			} elseif ($el->is('style')) {
				$this->subType = self::Css;
			}

			if ($this->subType !== self::HtmlText && self::isForeign($el)) {
				$this->state = $el->content && self::isCdata($el->content) ? self::HtmlCdata : self::HtmlForeign;
			}

		} else {
			$this->state = self::HtmlText;
			$this->subType = '';
		}
	}


	public function enterHtmlTag(string $name): void
	{
		$this->state = self::HtmlTag;
		$this->tag = $name;
	}


	public function enterHtmlRaw(string $subType): void
	{
		$this->state = self::HtmlRawText;
		$this->subType = $subType;
	}


	public function enterHtmlAttribute(?string $name = null): void
	{
		$this->state = self::HtmlAttribute;
		$this->subType = '';

		if ($this->contentType === ContentType::Html && is_string($name)) {
			$name = strtolower($name);
			if (str_starts_with($name, 'on')) {
				$this->subType = self::JavaScript;
			} elseif ($name === 'style') {
				$this->subType = self::Css;
			} elseif (HtmlHelpers::isUrlAttribute($this->tag, $name)) {
				$this->subType = self::Url;
			}
		}
	}


	/**
	 * Is it the part of a URL attribute where the scheme can still be formed?
	 */
	public function isInUrlScheme(): bool
	{
		return $this->state === self::HtmlAttribute && $this->subType === self::Url;
	}


	/**
	 * Continues as in an ordinary attribute when the text ends the scheme of the URL.
	 */
	public function leaveUrlScheme(string $html): void
	{
		if (HtmlHelpers::endsUrlScheme($html)) {
			$this->subType = '';
		}
	}


	public function enterHtmlBogusTag(): void
	{
		$this->state = self::HtmlBogusTag;
	}


	public function enterHtmlComment(): void
	{
		$this->state = self::HtmlComment;
	}


	public function escape(string $str): string
	{
		return match ($this->contentType) {
			ContentType::Html => match ($this->state) {
				self::HtmlText => 'LR\Filters::escapeHtmlText(' . $str . ')',
				self::HtmlTag => 'LR\Filters::escapeHtmlTag(' . $str . ')',
				self::HtmlAttribute => match ($this->subType) {
					'', self::Url => 'LR\Filters::escapeHtmlAttr(' . $str . ')', // prints are checked by Passes::checkUrlsPass()
					self::JavaScript => 'LR\Filters::escapeHtmlAttr(LR\Filters::escapeJs(' . $str . '))',
					self::Css => 'LR\Filters::escapeHtmlAttr(LR\Filters::escapeCss(' . $str . '))',
				},
				self::HtmlComment => 'LR\Filters::escapeHtmlComment(' . $str . ')',
				self::HtmlBogusTag => 'LR\Filters::escapeHtml(' . $str . ')',
				self::HtmlForeign => match ($this->subType) {
					self::JavaScript => 'LR\Filters::escapeJs(' . $str . ')',
					self::Css => 'LR\Filters::escapeCss(' . $str . ')',
					self::Text => 'LR\Filters::escapeForeignText(' . $str . ')',
				},
				self::HtmlCdata => match ($this->subType) {
					self::JavaScript => 'LR\Filters::escapeCdata(LR\Filters::escapeJs(' . $str . '))',
					self::Css => 'LR\Filters::escapeCdata(LR\Filters::escapeCss(' . $str . '))',
					self::Text => 'LR\Filters::escapeCdata(' . $str . ')',
				},
				self::HtmlRawText => match ($this->subType) {
					self::Text => 'LR\Filters::convertJSToHtmlRawText(' . $str . ')', // sanitization, escaping is not possible
					self::HtmlText => 'LR\Filters::escapeHtmlRawTextHtml(' . $str . ')',
					self::JavaScript => 'LR\Filters::escapeJs(' . $str . ')',
					self::Css => 'LR\Filters::escapeCss(' . $str . ')',
				},
				default => throw new \LogicException("Unknown context $this->contentType, $this->state."),
			},
			ContentType::Xml => match ($this->state) {
				self::HtmlText,
				self::HtmlBogusTag => 'LR\Filters::escapeXmlText(' . $str . ')',
				self::HtmlAttribute => 'LR\Filters::escapeXmlAttr(' . $str . ')',
				self::HtmlComment => 'LR\Filters::escapeHtmlComment(' . $str . ')',
				self::HtmlTag => 'LR\Filters::escapeXmlTag(' . $str . ')',
				default => throw new \LogicException("Unknown context $this->contentType, $this->state."),
			},
			ContentType::JavaScript => 'LR\Filters::escapeJs(' . $str . ')',
			ContentType::Css => 'LR\Filters::escapeCss(' . $str . ')',
			ContentType::ICal => 'LR\Filters::escapeIcal(' . $str . ')',
			ContentType::Text => '($this->filters->escape)(' . $str . ')',
			default => throw new \LogicException("Unknown content-type $this->contentType."),
		};
	}


	/**
	 * Does escape() encode the value to JSON?
	 */
	public function encodesJson(): bool
	{
		return match ($this->contentType) {
			ContentType::Html => $this->subType === self::JavaScript
				&& in_array($this->state, [self::HtmlAttribute, self::HtmlRawText, self::HtmlForeign, self::HtmlCdata], true),
			ContentType::JavaScript => true,
			default => false,
		};
	}


	public function escapeMandatory(string $str): string
	{
		return match ($this->contentType) {
			ContentType::Html => match ($this->state) {
				self::HtmlAttribute => match ($this->subType) {
					self::Url => "LR\\HtmlHelpers::sanitizeUrlAttr(LR\\Filters::escapeHtmlQuotes($str))",
					default => "LR\\Filters::escapeHtmlQuotes($str)",
				},
				self::HtmlRawText => match ($this->subType) {
					self::HtmlText => 'LR\Filters::convertHtmlToHtmlRawText(' . $str . ')',
					default => "LR\\Filters::convertJSToHtmlRawText($str)",
				},
				self::HtmlForeign => "LR\\Filters::escapeForeignText($str)",
				self::HtmlCdata => "LR\\Filters::escapeCdata($str)",
				self::HtmlComment => 'LR\Filters::escapeHtmlComment(' . $str . ')',
				default => $str,
			},
			ContentType::Xml => match ($this->state) {
				self::HtmlAttribute => "LR\\Filters::escapeHtmlQuotes($str)",
				self::HtmlComment => 'LR\Filters::escapeHtmlComment(' . $str . ')',
				default => $str,
			},
			default => $str,
		};
	}


	public function escapeContent(string $str): string
	{
		return 'LR\Filters::convertTo($ʟ_fi, '
			. var_export($this->export(), true) . ', '
			. $str
			. ')';
	}


	public static function getConvertor(string $source, string $dest): ?callable
	{
		return match (true) {
			$source === $dest => [Filters::class, 'nop'],
			isset(self::Convertors[$source][$dest]) => [Filters::class, self::Convertors[$source][$dest]],
			$source === self::HtmlAttribute . '/' . self::Url => self::getConvertor(self::HtmlAttribute, $dest),
			$dest === self::HtmlAttribute . '/' . self::Url => ($convertor = self::getConvertor($source, self::HtmlAttribute))
				? fn(string $s): string => HtmlHelpers::sanitizeUrlAttr($convertor($s))
				: null,
			default => null,
		};
	}


	/**
	 * Is the element inside <svg> or <math>, where the content of <script> and <style> is parsed as markup?
	 */
	private static function isForeign(ElementNode $el): bool
	{
		while ($el = $el->parent) {
			if ($el->is('svg') || $el->is('math')) {
				return true;
			}
			foreach (['foreignObject', 'desc', 'title', 'annotation-xml', 'mi', 'mo', 'mn', 'ms', 'mtext'] as $name) {
				if ($el->is($name)) {
					return false; // HTML again
				}
			}
		}
		return false;
	}


	/**
	 * Is everything printed there wrapped in one CDATA section?
	 */
	private static function isCdata(Nodes\AreaNode $content): bool
	{
		$nodes = array_values(array_filter(
			$content instanceof Nodes\FragmentNode ? $content->children : [$content],
			fn(Node $node) => !$node instanceof Nodes\TextNode || !$node->isWhitespace(),
		));
		if (count($nodes) === 1 && !$nodes[0] instanceof Nodes\TextNode) { // the section can be inside {block} or {if}
			$areas = array_filter(
				iterator_to_array($nodes[0], preserve_keys: false),
				fn(?Node $node) => $node instanceof Nodes\AreaNode,
			);
			return $areas && !array_filter($areas, fn(Nodes\AreaNode $area) => !self::isCdata($area));
		}

		$isEnd = fn(Node $node) => $node instanceof Nodes\TextNode && str_contains($node->content, ']]>');
		$text = '';
		foreach ($nodes as $node) {
			$text .= $node instanceof Nodes\TextNode
				? $node->content
				: (NodeHelpers::findFirst($node, $isEnd) ? ']]>' : '') . "\x00";
		}

		return preg_match('~^[^<\x00]*(<!--//-->)?<!\[CDATA\[~', $text)
			&& !str_contains(strstr($text, ']]>') ?: '', "\x00");
	}
}
