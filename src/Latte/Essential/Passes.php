<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Essential;

use Latte\{CompileException, ContentType, Engine, Feature, Helpers};
use Latte\Compiler\{Node, NodeHelpers, NodeTraverser, PrintContext};
use Latte\Compiler\Nodes\{AreaNode, AuxiliaryNode, FragmentNode, Php, PrintNode, TemplateNode, TextNode};
use Latte\Compiler\Nodes\Html\{AttributeNode, ElementNode, ExpressionAttributeNode};
use Latte\Compiler\Nodes\Php\Expression;
use Latte\Compiler\Nodes\Php\Expression\VariableNode;
use Latte\Essential\Nodes\NAttrNode;
use Latte\Runtime\{FunctionExecutor, HtmlHelpers};
use function count, is_string;
use const PHP_VERSION_ID;


/**
 * Built-in compiler passes.
 */
final readonly class Passes
{
	public function __construct(
		private Engine $engine,
	) {
	}


	/**
	 * Replaces calls to registered functions with CustomFunctionCallNode wrappers.
	 */
	public function customFunctionsPass(TemplateNode $node): void
	{
		$functions = $this->engine->getFunctions();
		(new NodeTraverser)->traverse($node, function (Node $node) use ($functions) {
			if (($node instanceof Expression\FunctionCallNode)
				&& $node->name instanceof Php\NameNode
				&& isset($functions[$node->name->name])
			) {
				$name = $node->name->name;
				if (
					count($node->args) === 1
					&& $node->args[0] instanceof Php\VariadicPlaceholderNode
					&& !FunctionExecutor::isTemplateAware($functions[$name])
				) {
					return new Expression\AuxiliaryNode( // the function itself, a wrapper would lose references
						fn(PrintContext $context) => '($this->global->fn->getAll()[' . $context->encodeString($name) . '])(...)',
					);

				} elseif ($node->isPartialApplication() && PHP_VERSION_ID < 80600) {
					throw new CompileException(
						"Partial application of custom function '$name' requires PHP 8.6.",
						$node->position,
					);
				}

				return new Nodes\CustomFunctionCallNode($node->name, $node->args, $node->position);
			}
		});
	}


	/**
	 * Forbids use of internal Latte variables ($ʟ_xxx), $GLOBALS, and $this in templates.
	 */
	public function forbiddenVariablesPass(TemplateNode $node): void
	{
		(new NodeTraverser)->traverse($node, function (Node $node) {
			if ($node instanceof VariableNode
				&& is_string($node->name)
				&& (preg_match('/ʟ_|__|GLOBALS$|this$/A', $node->name))
			) {
				if (preg_match('/__|this$/A', $node->name) && !$this->engine->hasFeature(Feature::StrictParsing)) {
					$position = Helpers::guessTemplatePosition($node->position);
					trigger_error("Using the \$$node->name variable in the template is deprecated ($position)", E_USER_DEPRECATED);
					return;
				}
				throw new CompileException("Forbidden variable \$$node->name.", $node->position);
			}
		});
	}


	/**
	 * Detects print statements immediately followed by quotes inside <script> and throws an error.
	 */
	public function scriptTagQuotesPass(TemplateNode $node): void
	{
		if ($node->contentType !== ContentType::Html) {
			return;
		}
		(new NodeTraverser)->traverse($node, function (Node $node) {
			if ($node instanceof ElementNode && $node->is('script')) {
				$type = $node->getAttribute('type');
				if ((is_string($type) || $type === null)
					&& HtmlHelpers::classifyScriptType((string) $type) === ContentType::JavaScript
				) {
					$prev = null;
					foreach ($node->content ?? [] as $child) {
						if ($prev instanceof PrintNode && $child instanceof TextNode) {
							if (preg_match('/^["\']/', $child->content)) {
								throw new CompileException(
									'Do not place print statement {...} inside quotes in JavaScript.',
									$prev->position,
								);
							}
						}
						$prev = $child;
					}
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

		$isType = fn(Node $node): bool => strtolower(match (true) {
			$node instanceof AttributeNode => NodeHelpers::toText($node->name) ?? '',
			$node instanceof ExpressionAttributeNode => $node->name,
			default => '',
		}) === 'type';

		foreach (NodeHelpers::find($node, ElementNode::class) as $elem) {
			if (!$elem->is('script') || $elem->getAttribute('type') === null) {
				continue;
			}

			$types = NodeHelpers::find($elem->attributes, $isType);
			if (isset($types[1])) {
				throw new CompileException('Attribute type is used multiple times in <script>.', $types[1]->position);
			}

			foreach (NodeHelpers::find($elem->attributes, NAttrNode::class) as $attr) {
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

			} elseif ($node instanceof ExpressionAttributeNode) {
				if ($elem && HtmlHelpers::isUrlAttribute($elem->name, $node->name) && !self::isUrlUnchecked($node->modifier)) {
					self::addUrlCheck($node->modifier);
				}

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
				self::addUrlCheck($node->modifier);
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
			$node = new AuxiliaryNode(self::printInOrdinaryAttribute(...), [$node]);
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


	private static function addUrlCheck(Php\ModifierNode $modifier): void
	{
		$modifier->filters[] = new Php\FilterNode(new Php\IdentifierNode('checkUrl'), nullsafe: true); // null drops the attribute
	}


	private static function printInOrdinaryAttribute(PrintContext $context, AreaNode $node): string
	{
		$context->beginEscape()->enterHtmlAttribute();
		$res = $node->print($context);
		$context->restoreEscape();
		return $res;
	}
}
