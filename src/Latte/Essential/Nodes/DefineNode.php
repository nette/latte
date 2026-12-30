<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Essential\Nodes;

use Latte\Compiler\{Block, PrintContext, Tag, TemplateParser, Token};
use Latte\Compiler\Nodes\{AreaNode, StatementNode};
use Latte\Compiler\Nodes\Php\Expression\{AssignNode, VariableNode};
use Latte\Compiler\Nodes\Php\{ParameterNode, Scalar};
use Latte\Runtime\Template;
use function is_string;


/**
 * {define name($params)} ... {/define}
 * Defines reusable block with parameters.
 */
class DefineNode extends StatementNode
{
	public Block $block;
	public AreaNode $content;


	/** @return \Generator<int, ?list<string>, array{AreaNode, ?Tag}, static> */
	public static function create(Tag $tag, TemplateParser $parser): \Generator
	{
		$tag->expectArguments();
		$layer = $tag->parser->tryConsumeTokenBeforeUnquotedString('local')
			? Template::LayerLocal
			: $parser->blockLayer;
		$tag->parser->stream->tryConsume('#');
		$name = $tag->parser->parseUnquotedStringOrExpression();

		$node = $tag->node = new static;
		$node->block = new Block($name, $layer, $tag);
		if (!$node->block->isDynamic()) {
			$parser->checkBlockIsUnique($node->block);
			$tag->parser->stream->tryConsume(',');
			$node->block->parameters = self::parseParameters($tag);
		}

		[$node->content, $endTag] = yield;
		if ($endTag && $name instanceof Scalar\StringNode) {
			$endTag->parser->stream->tryConsume($name->value);
		}

		return $node;
	}


	/** @return ParameterNode[] */
	private static function parseParameters(Tag $tag): array
	{
		$stream = $tag->parser->stream;
		$params = [];
		while (!$stream->is(Token::End)) {
			$type = $tag->parser->parseType();

			$save = $stream->getIndex();
			$expr = $stream->is(Token::Php_Variable) ? $tag->parser->parseExpression() : null;
			if ($expr instanceof VariableNode && is_string($expr->name)) {
				$params[] = new ParameterNode($expr, new Scalar\NullNode, $type);
			} elseif (
				$expr instanceof AssignNode
				&& $expr->var instanceof VariableNode
				&& is_string($expr->var->name)
			) {
				$params[] = new ParameterNode($expr->var, $expr->expr, $type);
			} else {
				$stream->seek($save);
				$stream->throwUnexpectedException(addendum: ' in ' . $tag->getNotation());
			}

			if (!$stream->tryConsume(',')) {
				break;
			}
		}

		return $params;
	}


	public function print(PrintContext $context): string
	{
		return $this->block->isDynamic()
			? $this->printDynamic($context)
			: $this->printStatic($context);
	}


	private function printStatic(PrintContext $context): string
	{
		$context->addBlock($this->block);
		$this->block->content = $this->content->print($context); // must be compiled after is added
		return '';
	}


	private function printDynamic(PrintContext $context): string
	{
		$context->addBlock($this->block);
		$this->block->content = $this->content->print($context); // must be compiled after is added

		return $context->format(
			'$this->addBlock(%raw, %dump, [$this->%raw(...)], %dump) %line;',
			$context->ensureString($this->block->name, 'Block name'),
			$context->getEscaper()->export(),
			$this->block->method,
			$this->block->layer,
			$this->position,
		);
	}


	public function &getIterator(): \Generator
	{
		yield $this->block->name;
		foreach (self::walk($this->block->parameters, fn(ParameterNode ...$parameters) => null) as &$param) {
			yield $param;
		}

		yield $this->content;
	}
}
