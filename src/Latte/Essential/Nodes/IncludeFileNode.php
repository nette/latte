<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Essential\Nodes;

use Latte\Compiler\Nodes\Php\Expression\ArrayNode;
use Latte\Compiler\Nodes\Php\{ExpressionNode, ModifierNode};
use Latte\Compiler\Nodes\StatementNode;
use Latte\Compiler\{PhpHelpers, PrintContext, Tag};
use function count;


/**
 * {include [file] "file" [with blocks] [,] [params]}
 */
class IncludeFileNode extends StatementNode
{
	public ExpressionNode $file;
	public ArrayNode $args;
	public ModifierNode $modifier;
	public string $mode;


	public static function create(Tag $tag): static
	{
		$tag->outputMode = $tag::OutputRemoveIndentation;

		$tag->expectArguments();
		$node = new static;
		$tag->parser->tryConsumeTokenBeforeUnquotedString('file');
		$node->file = $tag->parser->parseUnquotedStringOrExpression();
		$node->mode = 'include';

		$stream = $tag->parser->stream;
		if ($stream->tryConsume('with')) {
			$stream->consume('blocks');
			$node->mode = 'includeblock';
		}

		$stream->tryConsume(',');
		$node->args = $tag->parser->parseArguments();
		$node->modifier = $tag->parser->parseModifier();
		$node->modifier->escape = (bool) $node->modifier->filters;
		return $node;
	}


	public function print(PrintContext $context): string
	{
		$escaper = $context->getEscaper();
		$noEscape = $this->modifier->hasFilter('noescape');
		$content = count($this->modifier->filters) > (int) $noEscape
			? $context->format('%modifyContent($s)', $this->modifier)
			: '$s';
		$content = $noEscape ? $escaper->escapeMandatory($content) : $content;
		return $context->format(
			'$this->createTemplate(%raw, %raw? + $this->params, %dump)->renderToContentType(%raw) %line;',
			$context->ensureString($this->file, 'Template name'),
			$context->ensureArguments($this->args),
			$this->mode,
			$content === '$s'
				? PhpHelpers::dump($noEscape ? null : $escaper->export())
				: $context->format('function ($s, $type) { $ʟ_fi = new LR\FilterInfo($type); return %raw; }', $content),
			$this->position,
		);
	}


	public function &getIterator(): \Generator
	{
		yield $this->file;
		yield $this->args;
		yield $this->modifier;
	}
}
