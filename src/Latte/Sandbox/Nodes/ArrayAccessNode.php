<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox\Nodes;

use Latte\Compiler\Nodes\Php;
use Latte\Compiler\Nodes\Php\Expression;
use Latte\Compiler\PrintContext;


/**
 * Element access routed through sandbox security policy, as on an object it calls offsetGet() or offsetSet().
 */
class ArrayAccessNode extends Expression\ArrayAccessNode
{
	public const
		Read = 'read',
		ReadQuietly = 'readQuietly', // inside isset(), empty() and ??
		ReadToWrite = 'readToWrite', // $a['x'] in $a['x']['y'] = 1
		Write = 'write',
		ReadWrite = 'readWrite';


	public function __construct(
		Expression\ArrayAccessNode $from,
		private string $mode = self::Read,
	) {
		parent::__construct($from->expr, $from->index, $from->position);
		if ($mode !== self::Read && $this->expr instanceof Expression\ArrayAccessNode) {
			$this->expr = new self($this->expr, $mode === self::ReadQuietly ? $mode : self::ReadToWrite);
		}
	}


	public function print(PrintContext $context): string
	{
		if ($this->mode === self::ReadQuietly) {
			$expr = new Expression\BinaryOpNode($this->expr, '??', new Php\Scalar\NullNode);
			return '$this->global->sandbox->offset(' . $expr->print($context) . ')' . $this->printIndex($context);

		} elseif ($this->mode !== self::Read) {
			return $this->printWritable($context);

		} elseif ($this->isInNullsafeChain()) { // short-circuiting of a nullsafe chain ends at the check
			$var = '$ʟ_offset' . $context->generateId();
			return "(($var = \$this->global->sandbox->offset(" . $this->expr->print($context) . ')) === null ? null : '
				. $var . $this->printIndex($context) . ')';
		}

		return '$this->global->sandbox->offset(' . $this->expr->print($context) . ')' . $this->printIndex($context);
	}


	/**
	 * Prints the element to be written to. Indexes and the assigned value are evaluated before the first check,
	 * otherwise they could replace the checked array with an object, and before missing elements are created.
	 */
	public function printWritable(PrintContext $context, ?string $value = null): string
	{
		[$indexes, $before] = $this->printIndexes($context);
		$root = $this->getRoot();
		return $this->printWrite($root->print($context), $root->isVariable(), $indexes, [...$before, ...(array) $value]);
	}


	/**
	 * Prints operator ??=, whose right side is evaluated only when needed.
	 */
	public function printCoalesceAssign(PrintContext $context, string $value): string
	{
		[$indexes, $before] = $this->printIndexes($context);
		$id = $context->generateId();
		$root = $this->getRoot();
		if ($root instanceof Expression\VariableNode) {
			$read = $write = $root->print($context);
		} else { // is evaluated once
			[$object, $access] = $root instanceof PropertyFetchNode || $root instanceof StaticPropertyFetchNode
				? $root->printParts($context)
				: [$context->format('%node', $root), ''];
			$read = "(\$ʟ_root$id = $object)$access";
			$write = "\$ʟ_root$id$access";
		}

		return '(' . $this->printRead($read, $indexes, $before)
			. ' ?? (' . $this->printWrite($write, true, $indexes, ["\$ʟ_value$id = $value"]) . " = \$ʟ_value$id))";
	}


	/**
	 * @param  string[]  $indexes
	 * @param  string[]  $before  expressions evaluated before the first check
	 */
	private function printWrite(string $root, bool $byRef, array $indexes, array $before): string
	{
		$index = array_pop($indexes);
		if ($this->expr instanceof self) {
			$root = $this->expr->printWrite($root, $byRef, $indexes, $before);
			$byRef = true;
			$before = [];
		}

		$args = [
			$root,
			$this->mode === self::Write ? 'false' : 'true',
			$this->mode === self::ReadToWrite ? 'false' : 'true',
			...$before,
		];
		return '$this->global->sandbox->' . ($byRef ? 'offsetRef' : 'offset') . '(' . implode(', ', $args) . ')' . $index;
	}


	/**
	 * Prints reading of the element that is going to be written to.
	 * @param  string[]  $indexes
	 * @param  string[]  $before
	 */
	private function printRead(string $root, array $indexes, array $before): string
	{
		$index = array_pop($indexes);
		if ($this->expr instanceof self) {
			$root = $this->expr->printRead($root, $indexes, $before);
			$before = [];
		}

		$args = ["$root ?? null", 'true', $this->mode === self::ReadToWrite ? 'false' : 'true', ...$before];
		return '$this->global->sandbox->offset(' . implode(', ', $args) . ')' . $index;
	}


	private function getRoot(): Php\ExpressionNode
	{
		return $this->expr instanceof self
			? $this->expr->getRoot()
			: $this->expr;
	}


	/** @return array{string[], string[]}  indexes from the inner one and expressions that have to be evaluated before they are used */
	private function printIndexes(PrintContext $context): array
	{
		[$indexes, $before] = $this->expr instanceof self
			? $this->expr->printIndexes($context)
			: [[], []];
		if (
			$this->index === null
			|| $this->index instanceof Expression\VariableNode
			|| ($this->index instanceof Php\ScalarNode && !$this->index instanceof Php\Scalar\InterpolatedStringNode)
		) {
			$indexes[] = $this->printIndex($context);
		} else {
			$var = '$ʟ_index' . $context->generateId();
			$indexes[] = "[$var]";
			$before[] = "$var = " . $context->format('%node', $this->index);
		}

		return [$indexes, $before];
	}


	private function printIndex(PrintContext $context): string
	{
		return '[' . $this->index?->print($context) . ']';
	}


	private function isInNullsafeChain(): bool
	{
		$node = $this->expr;
		while ($node instanceof Expression\ArrayAccessNode) {
			$node = $node->expr;
		}

		return ($node instanceof Expression\PropertyFetchNode || $node instanceof Expression\MethodCallNode) && $node->nullsafe;
	}
}
