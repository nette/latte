<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Sandbox;

use Latte;
use function is_bool;


/**
 * Default-deny security policy. Allowlist permitted tags, filters, functions, methods, and properties.
 */
class SecurityPolicy implements Latte\Policy
{
	public const All = ['*'];
	public const ALL = self::All;

	/** @var array<string, int> */
	private array $tags = [];

	/** @var array<string, int> */
	private array $filters = [];

	/** @var array<string, int> */
	private array $functions = [];

	/** @var array<string, array<string, int>> */
	private array $methods = [];

	/** @var array<string, array<string, int>> */
	private array $properties = [];

	/** @var array<string, array<string, int>>  global constants have the key '' */
	private array $constants = [];

	/** @var array<string, array<string, bool>> */
	private array $methodCache = [];

	/** @var array<string, array<string, bool>> */
	private array $propertyCache = [];


	/**
	 * Creates policy with safe defaults for user-generated templates.
	 */
	public static function createSafePolicy(): self
	{
		$policy = new self;

		// does not include: contentType, debugbreak, dump, extends, import, include, layout,
		// php (but 'do' is allowed), sandbox, snippet, snippetArea, templatePrint, varPrint, embed
		$policy->allowTags([
			'_', '=', 'attr', 'block', 'breakIf', 'capture', 'case', 'class', 'continueIf', 'default',
			'define', 'do', 'else', 'elseif', 'elseifset', 'first', 'for', 'foreach', 'if', 'ifchanged',
			'ifcontent', 'iterateWhile', 'ifset', 'l', 'last', 'r', 'rollback', 'sep', 'skipIf', 'spaceless',
			'switch', 'templateType', 'translate', 'try', 'var', 'varType', 'while',
		]);

		// does not include: dataStream, escapeJs, noEscape, noCheck, query
		$policy->allowFilters([
			'batch', 'breaklines', 'breakLines', 'bytes', 'capitalize', 'ceil', 'clamp', 'date', 'escapeCss', 'escapeHtml',
			'escapeHtmlComment', 'escapeICal', 'escapeUrl', 'escapeXml', 'explode', 'first',
			'firstUpper', 'floor', 'checkUrl', 'implode', 'indent', 'join', 'last', 'length', 'lower',
			'limit', 'number', 'padLeft', 'padRight', 'random', 'repeat', 'replace', 'replaceRe', 'reverse',
			'round', 'slice', 'sort', 'spaceless', 'split', 'strip', 'striphtml', 'stripHtml', 'striptags', 'stripTags', 'substr',
			'trim', 'truncate', 'upper', 'webalize',
		]);

		$policy->allowFunctions(['clamp', 'divisibleBy', 'even', 'first', 'last', 'odd', 'slice']);

		$policy->allowMethods(Latte\Essential\CachingIterator::class, self::All);
		$policy->allowProperties(Latte\Essential\CachingIterator::class, self::All);

		return $policy;
	}


	/**
	 * @param  string[]  $tags
	 */
	public function allowTags(array $tags): self
	{
		$this->tags += array_flip(array_map(strtolower(...), $tags));
		return $this;
	}


	/**
	 * @param  string[]  $filters
	 */
	public function allowFilters(array $filters): self
	{
		$this->filters += array_flip(array_map(strtolower(...), $filters));
		return $this;
	}


	/**
	 * Adds functions to the allowlist. Allowing all of them is deprecated, it gives the template full access to PHP.
	 * @param  string[]  $functions
	 */
	public function allowFunctions(array $functions): self
	{
		if (in_array('*', $functions, true)) {
			trigger_error(
				'Never allow all functions in the sandbox: a template can then run system commands and read or delete any file.'
				. ' List only the functions templates need, SecurityPolicy::All will be refused here.',
				E_USER_DEPRECATED,
			);
		}

		$this->functions += array_flip(array_map(strtolower(...), $functions));
		return $this;
	}


	/**
	 * Adds methods of the given class (or its subclasses) to the allowlist.
	 * Use SecurityPolicy::All to allow all methods.
	 * @param  string[]  $methods
	 */
	public function allowMethods(string $class, array $methods): self
	{
		$this->methodCache = [];
		$this->methods[$class] = array_flip(array_map(strtolower(...), $methods));
		return $this;
	}


	/**
	 * Adds properties of the given class (or its subclasses) to the allowlist.
	 * Use SecurityPolicy::All to allow all properties.
	 * @param  string[]  $properties
	 */
	public function allowProperties(string $class, array $properties): self
	{
		$this->propertyCache = [];
		$this->properties[$class] = array_flip($properties);
		return $this;
	}


	/**
	 * Adds constants of the given class (or its subclasses) to the allowlist, or global ones when the class is null.
	 * Use SecurityPolicy::All to allow all constants of the class.
	 * @param  string[]  $constants
	 */
	public function allowConstants(?string $class, array $constants): self
	{
		if ($class === null && in_array('*', $constants, true)) {
			throw new \InvalidArgumentException('Allowing all global constants is not possible, list only those templates need.');
		}

		$this->constants += [$class ?? '' => []];
		$this->constants[$class ?? ''] += array_flip($constants);
		return $this;
	}


	/**
	 * Returns a value representing the policy rules. When it changes, cached templates compiled
	 * under this policy are invalidated, because part of the sandbox enforcement happens at compile time.
	 */
	public function getCacheSignature(): mixed
	{
		return [$this->tags, $this->filters, $this->functions, $this->methods, $this->properties, $this->constants];
	}


	public function isTagAllowed(string $tag): bool
	{
		return isset($this->tags[strtolower($tag)]) || isset($this->tags['*']);
	}


	public function isFilterAllowed(string $filter): bool
	{
		return isset($this->filters[strtolower($filter)]) || isset($this->filters['*']);
	}


	public function isFunctionAllowed(string $function): bool
	{
		return isset($this->functions[strtolower($function)]) || isset($this->functions['*']);
	}


	public function isMethodAllowed(string $class, string $method): bool
	{
		$method = strtolower($method);
		$res = &$this->methodCache[$class][$method];
		assert(is_bool($res) || $res === null);
		if (isset($res)) {
			return $res;
		}

		foreach ($this->methods as $c => $methods) {
			if (is_a($class, $c, allow_string: true) && (isset($methods[$method]) || isset($methods['*']))) {
				return $res = true;
			}
		}

		return $res = false;
	}


	public function isPropertyAllowed(string $class, string $property): bool
	{
		$res = &$this->propertyCache[$class][$property];
		assert(is_bool($res) || $res === null);
		if (isset($res)) {
			return $res;
		}

		foreach ($this->properties as $c => $properties) {
			if (is_a($class, $c, allow_string: true) && (isset($properties[$property]) || isset($properties['*']))) {
				return $res = true;
			}
		}

		return $res = false;
	}


	public function isConstantAllowed(?string $class, string $constant): bool
	{
		if ($class === null) {
			return isset($this->constants[''][$constant]);
		}

		foreach ($this->constants as $c => $constants) {
			if ($c !== '' && is_a($class, $c, allow_string: true) && (isset($constants[$constant]) || isset($constants['*']))) {
				return true;
			}
		}

		return false;
	}
}
