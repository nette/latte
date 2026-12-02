<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Compiler\Nodes\Html;

use Latte\Compiler\Nodes\AreaNode;
use Latte\Compiler\Nodes\Php\{ExpressionNode, ModifierNode};
use Latte\Compiler\{Position, PrintContext};
use Latte\{ContentType, Feature, Runtime as LR};


/**
 * Dynamic HTML attribute generated from expression.
 */
class ExpressionAttributeNode extends AreaNode
{
	public function __construct(
		public string $name,
		public ExpressionNode $value,
		public ModifierNode $modifier,
		public ?string $indentation = null,
		public ?Position $position = null,
		public ?Position $end = null,
	) {
	}


	public function print(PrintContext $context): string
	{
		$modifier = clone $this->modifier;
		$escaper = $context->getEscaper();
		$type = null;
		if ($escaper->getContentType() === ContentType::Html) {
			$type = match (true) {
				$modifier->removeFilter('toggle') !== null => 'bool',
				$modifier->filters && end($modifier->filters)->name->name === 'json' && $modifier->removeFilter('json') => 'json',
				default => LR\HtmlHelpers::classifyAttributeType($this->name, $escaper->getAttributeContentTypes()),
			};
			$method = 'LR\HtmlHelpers::format' . ucfirst($type) . 'Attribute';
		} else {
			$method = 'LR\XmlHelpers::formatAttribute';
		}
		$migrationWarnings = !$modifier->removeFilter('accept') && $context->hasFeature(Feature::MigrationWarnings);
		return $context->format(
			'echo %raw(%dump, %raw, %dump?) %line;',
			$method,
			$this->indentation . $this->name,
			$this->printValue($context, $modifier, $type),
			$migrationWarnings ?: null,
			$this->value->position,
		);
	}


	/**
	 * Prints the value passed to the formatter of the attribute type (null in XML).
	 */
	protected function printValue(PrintContext $context, ModifierNode $modifier, ?string $type): string
	{
		return $context->format('%modify(%node)', $modifier, $this->value);
	}


	public function &getIterator(): \Generator
	{
		yield $this->value;
		yield $this->modifier;
	}
}
