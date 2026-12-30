<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Compiler\Nodes\Html;

use Latte\Compiler\{Escaper, Node, NodeHelpers, Nodes, Position, PrintContext, Tag};
use Latte\Compiler\Nodes\{AreaNode, AuxiliaryNode, FragmentNode};
use Latte\ContentType;
use Latte\Runtime\HtmlHelpers;


/**
 * HTML element node.
 */
class ElementNode extends AreaNode
{
	public ?Nodes\Php\ExpressionNode $variableName = null;
	public ?FragmentNode $attributes = null;
	public bool $selfClosing = false;
	public ?AreaNode $content = null;

	/** @var Tag[] */
	public array $nAttributes = [];

	/** n:tag & n:tag- support */
	public AreaNode $tagNode;
	public bool $captureTagName = false;
	public bool $breakable = false;
	private ?string $endTagVar;


	public function __construct(
		public string $name,
		public ?Position $position = null,
		public ?self $parent = null,
		public ?\stdClass $data = null,
		public string $contentType = ContentType::Html,
	) {
		$this->data ??= new \stdClass;
		$this->tagNode = new AuxiliaryNode(\Closure::fromCallable([$this, 'printStartTag']));
	}


	public function getAttribute(string $name): string|Node|bool|null
	{
		foreach ($this->attributes?->children ?? [] as $child) {
			if ($child instanceof AttributeNode
				&& $child->name instanceof Nodes\TextNode
				&& $this->matchesIdentifier($name, $child->name->content)
			) {
				return NodeHelpers::toText($child->value) ?? $child->value ?? true;
			}
		}

		return null;
	}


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


	public function isRawText(): bool
	{
		return $this->contentType === ContentType::Html
			&& ($this->is('script') || $this->is('style'));
	}


	public function print(PrintContext $context): string
	{
		$this->endTagVar = null;
		if (!$this->content) {
			return $this->tagNode->print($context);
		}

		if ($this->captureTagName || $this->variableName) {
			$endTag = $this->endTagVar = '$ʟ_tag[' . $context->generateId() . ']';
			$res = "$this->endTagVar = '';";
		} else {
			$endTag = var_export('</' . $this->name . '>', true);
			$res = '';
		}

		$res .= $this->tagNode->print($context); // calls $this->printStartTag()

		$escaper = $context->beginEscape();
		$escaper->enterHtmlText($this);
		$sanitizer = match (true) {
			$this->contentType !== ContentType::Html => null,
			HtmlHelpers::isTextElement($this->name) => "sanitizeTextContent(ob_get_clean(), '$this->name')",
			$escaper->getState() === Escaper::HtmlRawText && $this->is('script') && !$escaper->encodesJson()
				=> 'sanitizeDataBlock(ob_get_clean())',
			default => null,
		};
		$content = $this->content->print($context);
		$context->restoreEscape();
		if ($sanitizer) { // the end tag can be composed of several outputs
			$content = "ob_start(fn() => ''); try { $content } finally { echo LR\\HtmlHelpers::$sanitizer; } ";
		}

		$res .= $this->breakable
			? 'try { ' . $content . ' } finally { echo ' . $endTag . '; } '
			: $content . ' echo ' . $endTag . ';';

		return $res;
	}


	private function printStartTag(PrintContext $context): string
	{
		$context->beginEscape()->enterHtmlTag($this->name);

		$res = $this->variableName
			? $context->format(
				<<<'XX'
					$ʟ_tmp = LR\%raw::validateTagChange(%node, %dump);
					%raw
					echo '<', $ʟ_tmp %line;
					%node
					echo %dump;
					XX,
				$this->contentType === ContentType::Html ? 'HtmlHelpers' : 'XmlHelpers',
				$this->variableName,
				$this->name,
				$this->endTagVar ? "$this->endTagVar = '</' . \$ʟ_tmp . '>' . $this->endTagVar;" : '',
				$this->position,
				$this->attributes,
				$this->selfClosing ? '/>' : '>',
			)
			: $context->format(
				'%raw echo %dump; %node echo %dump;',
				$this->endTagVar ? $this->endTagVar . ' = ' . $context->encodeString("</$this->name>") . " . $this->endTagVar;" : '',
				"<$this->name",
				$this->attributes,
				$this->selfClosing ? '/>' : '>',
			);

		$context->restoreEscape();
		return $res;
	}


	public function &getIterator(): \Generator
	{
		yield $this->tagNode;
		if ($this->variableName) {
			yield $this->variableName;
		}
		if ($this->attributes) {
			yield $this->attributes;
		}
		if ($this->content) {
			yield $this->content;
		}
	}
}
