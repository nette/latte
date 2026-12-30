<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Essential;

use Latte\{CompileException, ContentType, Engine};
use Latte\Compiler\{Node, NodeHelpers, NodeTraverser, PrintContext};
use Latte\Compiler\Nodes\{AreaNode, AuxiliaryNode, FragmentNode, Php, PrintNode, TemplateNode, TextNode};
use Latte\Compiler\Nodes\Html\{AttributeNode, ElementNode};
use Latte\Compiler\Nodes\Php\Expression;
use Latte\Compiler\Nodes\Php\Expression\VariableNode;
use Latte\Essential\Nodes\NAttrNode;
use Latte\Runtime\{FunctionExecutor, HtmlHelpers};
use function is_string;


final class Passes
{
	public function __construct(
		private Engine $engine,
	) {
	}


	/**
	 * Enable custom functions.
	 */
	public function customFunctionsPass(TemplateNode $node): void
	{
		$functions = $this->engine->getFunctions();
		$names = array_keys($functions);
		$names = array_combine(array_map('strtolower', $names), $names);

		(new NodeTraverser)->traverse($node, function (Node $node) use ($functions, $names) {
			if (($node instanceof Expression\FunctionCallNode || $node instanceof Expression\FunctionCallableNode)
				&& $node->name instanceof Php\NameNode
				&& ($orig = $names[strtolower((string) $node->name)] ?? null)
			) {
				if ((string) $node->name !== $orig) {
					trigger_error("Case mismatch on function name '{$node->name}', correct name is '$orig'.", E_USER_WARNING);
				}

				if ($node instanceof Expression\FunctionCallableNode) {
					return new Expression\AuxiliaryNode(
						FunctionExecutor::isTemplateAware($functions[$orig])
							? fn() => '(fn(...$ʟ_args) => ($this->global->fn->' . $orig . ')($this, ...$ʟ_args))'
							: fn() => '\Closure::fromCallable($this->global->fn->getAll()[\'' . $orig . '\'])', // a wrapper would lose references
					);
				}

				return new Expression\AuxiliaryNode(
					fn(PrintContext $context, ...$args) => '($this->global->fn->' . $orig . ')($this, ' . $context->implode($args) . ')',
					$node->args,
				);
			}
		});
	}


	/**
	 * $ʟ_xxx, $GLOBALS and $this are forbidden
	 */
	public function forbiddenVariablesPass(TemplateNode $node): void
	{
		$forbidden = $this->engine->isStrictParsing() ? ['GLOBALS', 'this'] : ['GLOBALS'];
		(new NodeTraverser)->traverse($node, function (Node $node) use ($forbidden) {
			if ($node instanceof VariableNode
				&& is_string($node->name)
				&& (str_starts_with($node->name, 'ʟ_') || in_array($node->name, $forbidden, true))
			) {
				throw new CompileException("Forbidden variable \$$node->name.", $node->position);
			}
		});
	}


	/**
	 * Validate PrintNode inside <script> - prevent quotes after PrintNode
	 */
	public function scriptTagQuotesPass(TemplateNode $node): void
	{
		if ($node->contentType !== ContentType::Html) {
			return;
		}
		(new NodeTraverser)->traverse($node, function (Node $node) {
			if ($node instanceof ElementNode && $node->is('script')
				&& (!is_string($type = $node->getAttribute('type')) || HtmlHelpers::classifyScriptType($type) === ContentType::JavaScript)
			) {
				$prev = null;
				foreach ($node->content ?? [] as $child) {
					if ($prev instanceof PrintNode && $child instanceof TextNode) {
						if (preg_match('/^["\']/', $child->content)) {
							throw new CompileException('Do not place print statement {...} inside quotes in JavaScript.', $prev->position);
						}
					}
					$prev = $child;
				}
			}
		});
	}


	/**
	 * Forbids a second attribute type in <script>: browsers use the first one, which may differ from the one
	 * the content is escaped by.
	 */
	public function scriptTypePass(TemplateNode $node): void
	{
		if ($node->contentType !== ContentType::Html) {
			return;
		}

		$isType = fn(Node $node): bool => $node instanceof AttributeNode
			&& strtolower(NodeHelpers::toText($node->name) ?? '') === 'type';

		foreach (NodeHelpers::find($node, fn(Node $node) => $node instanceof ElementNode) as $elem) {
			if (!$elem->is('script') || $elem->getAttribute('type') === null) {
				continue;
			}

			$types = NodeHelpers::find($elem->attributes, $isType);
			if (isset($types[1])) {
				throw new CompileException('Attribute type is used multiple times in <script>.', $types[1]->position);
			}

			foreach (NodeHelpers::find($elem->attributes, fn(Node $node) => $node instanceof NAttrNode) as $attr) {
				$attr->usedNames[] = 'type';
			}
		}
	}


	/**
	 * Validates and secures potentially dangerous URLs attributes in HTML elements.
	 */
	public function checkUrlsPass(TemplateNode $node): void
	{
		if ($node->contentType !== ContentType::Html) {
			return;
		}

		$elem = null;
		(new NodeTraverser)->traverse($node, function (Node $node) use (&$elem) {
			if ($node instanceof ElementNode) {
				$elem = $node;

			} elseif ($node instanceof AttributeNode
				&& $elem && $node->value && $node->name instanceof TextNode
				&& HtmlHelpers::isUrlAttribute($elem->name, $node->name->content)
			) {
				self::checkUrlScheme($node);
			}
		});
	}


	/**
	 * Adds the check to all prints that can form the scheme of a URL composed of several parts.
	 * Content inserted by other tags is checked when it is converted to the context, unless the tag has |nocheck.
	 * Returns true if the scheme cannot continue behind the node.
	 */
	private static function checkUrlScheme(Node &$node, bool $ended = false): bool
	{
		if ($node instanceof TextNode) {
			return $ended || HtmlHelpers::endsUrlScheme($node->content);
		}

		$modifier = $node->modifier ?? null;
		$noCheck = $modifier instanceof Php\ModifierNode && self::isUrlUnchecked($modifier);

		if ($node instanceof PrintNode) {
			if (!$ended && !$noCheck) {
				$node->modifier->filters[] = new Php\FilterNode(new Php\IdentifierNode('checkUrl'));
			}
		} else {
			foreach ($node as &$child) {
				$res = self::checkUrlScheme($child, $ended);
				if ($node instanceof FragmentNode) { // content of a {tag} may not be printed
					$ended = $res;
				}
			}
		}

		if ($noCheck && $node instanceof AreaNode) {
			$node = new AuxiliaryNode(
				fn(PrintContext $context, AreaNode $node) => self::printInOrdinaryAttribute($context, $node),
				[$node],
			);
		}
		return $ended;
	}


	/**
	 * Is the value exempt from the check? Removes |nocheck, which is not a filter to be called.
	 */
	private static function isUrlUnchecked(Php\ModifierNode $modifier): bool
	{
		return $modifier->removeFilter('nocheck')
			|| $modifier->removeFilter('noCheck')
			|| $modifier->hasFilter('datastream')
			|| $modifier->hasFilter('dataStream');
	}


	private static function printInOrdinaryAttribute(PrintContext $context, AreaNode $node): string
	{
		$context->beginEscape()->enterHtmlAttribute();
		$res = $node->print($context);
		$context->restoreEscape();
		return $res;
	}
}
