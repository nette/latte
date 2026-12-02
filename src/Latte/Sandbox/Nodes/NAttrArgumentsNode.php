<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox\Nodes;

use Latte\Compiler\Nodes\Php\Expression\ArrayNode;
use Latte\Compiler\{PhpHelpers, PrintContext};
use Latte\ContentType;
use Latte\Runtime\HtmlHelpers;


/**
 * Arguments of n:attr whose data-* attributes are checked by the sandbox security policy.
 */
class NAttrArgumentsNode extends ArrayNode
{
	public function __construct(ArrayNode $from)
	{
		parent::__construct($from->items, $from->position, $from->end);
	}


	public function print(PrintContext $context): string
	{
		$escaper = $context->getEscaper();
		if ($escaper->getContentType() === ContentType::Xml) {
			return parent::print($context);
		}

		$contentTypes = $escaper->getAttributeContentTypes();
		return '$this->global->sandbox->attrs(' . parent::print($context)
			. ($contentTypes === HtmlHelpers::AttributeContentTypes ? '' : ', ' . PhpHelpers::dump($contentTypes))
			. ')';
	}
}
