<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Essential\Nodes;

use Latte;
use Latte\Compiler\Nodes\Php\Expression\ArrayNode;
use Latte\Compiler\Nodes\StatementNode;
use Latte\Compiler\{PhpHelpers, PrintContext, Tag};
use Latte\Runtime\{Filters, HtmlHelpers};
use function is_array, is_string;


/**
 * n:attr="..."
 */
final class NAttrNode extends StatementNode
{
	public ArrayNode $args;
	public string $elementName;

	/** @var string[]  lowercase names of attributes written in the tag that cannot be printed again */
	public array $usedNames = [];


	public static function create(Tag $tag): static
	{
		$tag->expectArguments();
		$node = new static;
		$node->args = $tag->parser->parseArguments();
		$node->elementName = $tag->htmlElement->name;
		return $node;
	}


	public function print(PrintContext $context): string
	{
		$xml = $context->getEscaper()->getContentType() === Latte\ContentType::Xml;
		return $context->format(
			'$ʟ_tmp = %node;
			echo %raw::attrs($ʟ_tmp, %dump%raw%raw) %line;',
			$this->args,
			self::class,
			$xml,
			$this->usedNames ? ', usedNames: ' . PhpHelpers::dump($this->usedNames) : '',
			$xml ? '' : ', tag: ' . PhpHelpers::dump($this->elementName),
			$this->position,
		);
	}


	/** @param  string[]  $usedNames */
	public static function attrs(mixed $attrs, bool $xml, array $usedNames = [], string $tag = ''): string
	{
		$attrs = $attrs === [$attrs[0] ?? null] ? $attrs[0] : $attrs; // checks if the value is an array, e.g. n:attr="$attrs"
		if (!is_array($attrs)) {
			return '';
		}

		$res = '';
		foreach ($attrs as $name => $value) {
			$attr = $xml ? self::formatXmlAttribute($name, $value) : self::formatHtmlAttribute($name, $value, $tag);
			if ($attr && in_array(strtolower((string) $name), $usedNames, true)) {
				throw new Latte\RuntimeException("Attribute '$name' in n:attr is already present in <script>.");
			}
			$res .= $attr ? ' ' . $attr : '';
		}

		return $res;
	}


	public static function formatHtmlAttribute(string $name, mixed $value, string $tag = ''): ?string
	{
		if ($value === null || $value === false) {
			return null;

		} elseif ($value === true) {
			return $name;

		} elseif (is_array($value)) {
			$tmp = null;
			foreach ($value as $k => $v) {
				if ($v != null) { // intentionally ==, skip nulls & empty string
					//  composite 'style' vs. 'others'
					$tmp[] = $v === true
						? $k
						: (is_string($k) ? $k . ':' . $v : $v);
				}
			}

			if ($tmp === null) {
				return null;
			}

			$value = implode($name === 'style' || !strncmp($name, 'on', 2) ? ';' : ' ', $tmp);

		} else {
			$value = (string) $value;
		}

		if (HtmlHelpers::isUrlAttribute($tag, $name)) {
			$value = Latte\Essential\Filters::checkUrl($value);
		}

		return $name . '="' . Filters::escapeHtmlAttr($value) . '"';
	}


	public static function formatXmlAttribute(string $name, mixed $value): ?string
	{
		if ($value === null || $value === false) {
			return null;

		} elseif ($value === true) {
			return $name . '="' . $name . '"';

		} elseif (is_array($value)) {
			$value = array_filter($value); // intentionally ==, skip nulls & empty string
			if (!$value) {
				return null;
			}

			$value = implode(' ', $value);

		} else {
			$value = (string) $value;
		}

		return $name . '="' . Filters::escapeXmlAttr($value) . '"';
	}


	public function &getIterator(): \Generator
	{
		yield $this->args;
	}
}
