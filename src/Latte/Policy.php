<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte;


/**
 * Security policy for sandbox mode. Tags, filters and functions are checked at compile time, so an implementation
 * should also have method getCacheSignature(): mixed returning a value that identifies its rules.
 * @method bool isConstantAllowed(?string $class, string $constant)  will be required, null means a global constant
 */
interface Policy
{
	function isTagAllowed(string $tag): bool;

	function isFilterAllowed(string $filter): bool;

	function isFunctionAllowed(string $function): bool;

	function isMethodAllowed(string $class, string $method): bool;

	function isPropertyAllowed(string $class, string $property): bool;
}
