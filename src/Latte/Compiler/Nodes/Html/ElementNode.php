<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Compiler\Nodes\Html;

use Latte\Compiler\{Escaper, Node, NodeHelpers, Nodes, Position, PrintContext, Tag};
use Latte\Compiler\Nodes\{AreaNode, FragmentNode};
use Latte\ContentType;
use Latte\Runtime\HtmlHelpers;


/**
 * HTML/XML element with attributes, content, and n:attribute support.
 */
class ElementNode extends AreaNode
{
	public FragmentNode $attributes;
	public bool $selfClosing = false;
	public ?AreaNode $content = null;

	/** @var Tag[] */
	public array $nAttributes = [];
	public ?AreaNode $dynamicTag = null;
	public bool $breakable = false;


	public function __construct(
		public readonly string $name,
		public ?Position $position = null,
		public ?Position $end = null,
		public readonly ?self $parent = null,
		public string $contentType = ContentType::Html,
	) {
		$this->attributes = new FragmentNode;
	}


	/**
	 * Returns the attribute value: plain string if static, Node if dynamic, true if it is a boolean or n:attribute, null if not found.
	 */
	public function getAttribute(string $name): string|Node|bool|null
	{
		foreach ($this->attributes->children as $child) {
			if ($child instanceof AttributeNode
				&& $child->name instanceof Nodes\TextNode
				&& $this->matchesIdentifier($name, $child->name->content)
			) {
				return NodeHelpers::toText($child->value) ?? $child->value ?? true;
			} elseif ($child instanceof ExpressionAttributeNode
				&& $this->matchesIdentifier($name, $child->name)
			) {
				return true;
			}
		}

		return null;
	}


	/**
	 * Checks whether the element has the given tag name (case-insensitive in HTML, case-sensitive in XML).
	 */
	public function is(string $name): bool
	{
		return $this->matchesIdentifier($this->name, $name);
	}


	private function matchesIdentifier(string $a, string $b): bool
	{
		return $this->contentType === ContentType::Html
			? strcasecmp($a, $b) === 0
			: $a === $b;
	}


	/**
	 * Checks whether the element contains raw text (i.e., is a <script> or <style> element).
	 */
	public function isRawText(): bool
	{
		return $this->contentType === ContentType::Html
			&& ($this->is('script') || $this->is('style'));
	}


	public function print(PrintContext $context): string
	{
		$res = $this->dynamicTag
			? $this->dynamicTag->print($context)
			: (new TagNode($this))->print($context, captureEnd: false);

		if ($innerContent = $this->content) {
			if ($this->dynamicTag) {
				$endTag = '$ʟ_tags[' . ($context->generateId()) . ']';
				$res = "\$ʟ_tag = ''; $res $endTag = \$ʟ_tag;";
			} else {
				$endTag = var_export('</' . $this->name . '>', return: true);
			}

			$escaper = $context->beginEscape();
			$escaper->enterHtmlText($this);
			$sanitizer = match (true) {
				$this->contentType !== ContentType::Html => null,
				HtmlHelpers::isTextElement($this->name) => "sanitizeTextContent(ob_get_clean(), '$this->name')",
				$escaper->getState() === Escaper::HtmlRawText && $this->is('script') && !$escaper->encodesJson()
					=> 'sanitizeDataBlock(ob_get_clean())',
				default => null,
			};
			$content = $innerContent->print($context);
			$context->restoreEscape();
			if ($sanitizer) { // the end tag can be composed of several outputs
				$content = "ob_start(fn() => ''); try { $content } finally { echo LR\\HtmlHelpers::$sanitizer; } ";
			}
			$res .= $this->breakable
				? 'try { ' . $content . ' } finally { echo ' . $endTag . '; } '
				: $content . ' echo ' . $endTag . ';';
		}

		return $res;
	}


	public function &getIterator(): \Generator
	{
		if ($this->dynamicTag) {
			yield $this->dynamicTag;
		}
		yield $this->attributes;
		if ($this->content) {
			yield $this->content;
		}
	}
}
