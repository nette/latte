<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Essential\Nodes;

use Latte\Compiler\Nodes\{AreaNode, StatementNode};
use Latte\Compiler\Nodes\Php\Expression\ArrayNode;
use Latte\Compiler\{PrintContext, Tag};


/**
 * {ifchanged [$var]} ... {/ifchanged}
 * Renders content only when value changes between iterations.
 */
class IfChangedNode extends StatementNode
{
	public ArrayNode $conditions;
	public AreaNode $then;
	public ?AreaNode $else = null;


	/** @return \Generator<int, ?list<string>, array{AreaNode, ?Tag}, static> */
	public static function create(Tag $tag): \Generator
	{
		$node = $tag->node = new static;
		$node->conditions = $tag->parser->parseArguments();

		[$node->then, $nextTag] = yield ['else'];
		if ($nextTag?->name === 'else') {
			[$node->else] = yield;
		}

		return $node;
	}


	public function print(PrintContext $context): string
	{
		return $this->conditions->items
			? $this->printExpression($context)
			: $this->printCapturing($context);
	}


	private function printExpression(PrintContext $context): string
	{
		return $this->else
			? $context->format(
				<<<'XX'
					if (($ʟ_loc[%dump] ?? null) !== ($ʟ_tmp = %node)) %line {
						$ʟ_loc[%0.dump] = $ʟ_tmp;
						%node
					} else %line {
						%node
					}


					XX,
				$context->generateId(),
				$this->conditions,
				$this->position,
				$this->then,
				$this->tagRanges[1] ?? null,
				$this->else,
			)
			: $context->format(
				<<<'XX'
					if (($ʟ_loc[%dump] ?? null) !== ($ʟ_tmp = %node)) %line {
						$ʟ_loc[%0.dump] = $ʟ_tmp;
						%node
					}


					XX,
				$context->generateId(),
				$this->conditions,
				$this->position,
				$this->then,
			);
	}


	private function printCapturing(PrintContext $context): string
	{
		return $this->else
			? $context->format(
				<<<'XX'
					ob_start(fn() => '');
					try %line {
						%node
					} finally { $ʟ_tmp = ob_get_clean(); }
					if (($ʟ_loc[%dump] ?? null) !== $ʟ_tmp) {
						echo $ʟ_loc[%2.dump] = $ʟ_tmp;
					} else %line {
						%node
					}


					XX,
				$this->position,
				$this->then,
				$context->generateId(),
				$this->tagRanges[1] ?? null,
				$this->else,
			)
			: $context->format(
				<<<'XX'
					ob_start(fn() => '');
					try %line {
						%node
					} finally { $ʟ_tmp = ob_get_clean(); }
					if (($ʟ_loc[%dump] ?? null) !== $ʟ_tmp) {
						echo $ʟ_loc[%2.dump] = $ʟ_tmp;
					}


					XX,
				$this->position,
				$this->then,
				$context->generateId(),
			);
	}


	public function &getIterator(): \Generator
	{
		yield $this->conditions;
		yield $this->then;
		if ($this->else) {
			yield $this->else;
		}
	}
}
