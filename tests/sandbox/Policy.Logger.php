<?php declare(strict_types=1);

class PolicyLogger implements Latte\Policy
{
	public $log = [];


	public function isTagAllowed(string $macro): bool
	{
		$this->log['tags'][] = $macro;
		return true;
	}


	public function isFilterAllowed(string $filter): bool
	{
		$this->log['filters'][] = $filter;
		return true;
	}


	public function isFunctionAllowed(string $function): bool
	{
		$this->log['functions'][] = $function;
		return true;
	}


	public function isMethodAllowed(string $class, string $method): bool
	{
		$this->log['methods'][] = [$class, $method];
		return true;
	}


	public function isPropertyAllowed(string $class, string $property): bool
	{
		$this->log['properties'][] = [$class, $property];
		return true;
	}


	public function isConstantAllowed(?string $class, string $constant): bool
	{
		$this->log['constants'][] = [$class, $constant];
		return true;
	}


	public function getCacheSignature(): mixed
	{
		return null;
	}
}
