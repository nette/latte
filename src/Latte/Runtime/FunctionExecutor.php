<?php declare(strict_types=1);

/**
 * This file is part of the Latte (https://latte.nette.org)
 * Copyright (c) 2008 David Grudl (https://davidgrudl.com)
 */

namespace Latte\Runtime;

use Latte\Helpers;


/**
 * Functions executor.
 * @internal
 */
#[\AllowDynamicProperties]
class FunctionExecutor
{
	/** @var array<string, callable> */
	private array $_list = [];

	/** @var array<string, bool> */
	private array $_aware = [];


	/**
	 * Registers run-time function.
	 */
	public function add(string $name, callable $callback): static
	{
		$this->_list[$name] = $callback;
		unset($this->$name, $this->_aware[$name]);
		return $this;
	}


	/**
	 * Returns all run-time functions.
	 * @return array<string, callable>
	 */
	public function getAll(): array
	{
		return $this->_list;
	}


	/**
	 * Returns the named function wrapped to accept or skip a Template argument based on its signature.
	 */
	public function __get(string $name): callable
	{
		$callback = $this->_list[$name] ?? null;
		if (!$callback) {
			$hint = ($t = Helpers::getSuggestion(array_keys($this->_list), $name))
				? ", did you mean '$t'?"
				: '.';
			throw new \LogicException("Function '$name' is not defined$hint");

		} elseif (!isset($this->_aware[$name])) {
			$this->_aware[$name] = self::isTemplateAware($callback);
		}

		return $this->$name = $this->_aware[$name]
			? $callback
			: fn($info, ...$args) => $callback(...$args);
	}


	/**
	 * Does the function take the template as the first argument?
	 */
	public static function isTemplateAware(callable $callback): bool
	{
		$params = (new \ReflectionFunction($callback(...)))->getParameters();
		return $params && (string) $params[0]->getType() === Template::class;
	}
}
