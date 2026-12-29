<?php declare(strict_types=1);

/**
 * Test: constants are read only when the policy allows them.
 */

use Latte\Sandbox\SecurityPolicy;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


const GlobalSecret = 'global secret';
define('ALLOWED_CONST', 'global');
define('SECRET_CONST', 'global secret');


class Config
{
	public const Allowed = 'allowed';
	public const Secret = 'secret';
}


class SubConfig extends Config
{
}


enum Suit: string
{
	case Hearts = 'H';
	case Spades = 'S';
}


function render(string $template, ?Latte\Policy $policy = null): string
{
	$latte = createLatte();
	$latte->setPolicy($policy ?? SecurityPolicy::createSafePolicy()
		->allowConstants(null, ['ALLOWED_CONST'])
		->allowConstants(Config::class, ['Allowed']));
	$latte->setSandboxMode();
	return $latte->renderToString($template, ['obj' => new SubConfig, 'class' => 'Config', 'name' => 'Secret']);
}


function assertForbidden(string $constant, string $template, ?Latte\Policy $policy = null): void
{
	Assert::exception(
		fn() => render($template, $policy),
		Latte\SecurityViolationException::class,
		"Constant $constant is not allowed%A?%",
	);
}


test('global constants', function () {
	Assert::same('global', render('{=\ALLOWED_CONST}'));
	assertForbidden('SECRET_CONST', '{=\SECRET_CONST}');
	assertForbidden('PHP_VERSION', '{=\PHP_VERSION}');
	assertForbidden('SECRET_CONST', '{if false}{=\SECRET_CONST}{/if}');
	assertForbidden('Foo\SECRET_CONST', '{=\Foo\SECRET_CONST}');
});


test('class constants', function () {
	Assert::same('allowed', render('{=Config::Allowed}'));
	Assert::same('allowed', render('{=\Config::Allowed}'));
	Assert::same('allowed', render('{=SubConfig::Allowed}'));
	assertForbidden('Config::Secret', '{=Config::Secret}');
	assertForbidden('Config::Secret', '{=\Config::Secret}');
	assertForbidden('Config::allowed', '{=Config::allowed}'); // constants are case-sensitive
	assertForbidden('PDO::ATTR_ERRMODE', '{=\PDO::ATTR_ERRMODE}');
});


test('class known at runtime', function () {
	Assert::same('allowed', render('{=$obj::Allowed}'));
	Assert::same('allowed', render('{=$class::Allowed}'));
	assertForbidden('SubConfig::Secret', '{=$obj::Secret}');
	assertForbidden('Config::Secret', '{=$class::Secret}');
});


if (PHP_VERSION_ID >= 80300) {
	test('name known at runtime', function () {
		Assert::same('allowed', render('{=Config::{"Allowed"}}'));
		assertForbidden('Config::Secret', '{=Config::{$name}}');
		assertForbidden('Config::Secret', '{var $i = 0}{=Config::{[Secret, Allowed][$i++]}}');
	});
}


test('class name, line and keywords are not constants', function () {
	Assert::same('Config SubConfig 1', render('{=Config::class} {=$obj::class} {=__LINE__}'));
	Assert::same('yes', render('{if true && !false && null === null}yes{/if}'));
	Assert::same('yes', render('{if \true && !\FALSE && \null === null}yes{/if}'));
	assertForbidden('__FILE__', '{=__FILE__}');
	assertForbidden('__DIR__', '{=__DIR__}');
});


test('compile-time translation', function () {
	foreach (['{_Config::Secret}', '{_hello, Config::Secret}', '{translate Config::Secret}hello{/translate}'] as $template) {
		$latte = createLatte();
		$latte->addExtension(new Latte\Essential\TranslatorExtension(fn(...$args) => implode(' ', $args), 'en'));
		$latte->setPolicy(SecurityPolicy::createSafePolicy()->allowTags(['_', 'translate'])->allowFilters(['translate']));
		$latte->setSandboxMode();
		Assert::exception(
			fn() => $latte->compile($template),
			Latte\SecurityViolationException::class,
			'Constant Config::Secret is not allowed%A?%',
		);
	}
});


test('enum', function () {
	assertForbidden('Suit::Hearts', '{=Suit::Hearts->name}');
	$policy = SecurityPolicy::createSafePolicy()
		->allowConstants(Suit::class, SecurityPolicy::All)
		->allowProperties(Suit::class, ['name']);
	Assert::same('Hearts', render('{=Suit::Hearts->name}', $policy));
});


test('policy', function () {
	$policy = new SecurityPolicy;
	Assert::false($policy->isConstantAllowed(null, 'A'));
	Assert::same($policy, $policy->allowConstants(null, ['A']));
	$policy->allowConstants(null, ['B']);
	$policy->allowConstants(Config::class, ['A']);
	Assert::true($policy->isConstantAllowed(null, 'A'));
	Assert::true($policy->isConstantAllowed(null, 'B'));
	Assert::false($policy->isConstantAllowed(null, 'C'));
	Assert::true($policy->isConstantAllowed(SubConfig::class, 'A'));
	Assert::false($policy->isConstantAllowed(Config::class, 'B'));
	Assert::notSame((new SecurityPolicy)->getCacheSignature(), $policy->getCacheSignature());
	Assert::exception(
		fn() => $policy->allowConstants(null, SecurityPolicy::All),
		InvalidArgumentException::class,
		'Allowing all global constants is not possible, list only those templates need.',
	);
});


test('policy that does not know constants', function () {
	$policy = new class implements Latte\Policy {
		public function isTagAllowed(string $tag): bool
		{
			return true;
		}


		public function isFilterAllowed(string $filter): bool
		{
			return true;
		}


		public function isFunctionAllowed(string $function): bool
		{
			return true;
		}


		public function isMethodAllowed(string $class, string $method): bool
		{
			return true;
		}


		public function isPropertyAllowed(string $class, string $property): bool
		{
			return true;
		}


		public function getCacheSignature(): mixed
		{
			return null;
		}
	};
	Assert::error(
		fn() => Assert::same('secret secret secret', render('{=Config::Secret} {=$obj::Secret} {=$class::Secret}', $policy)),
		E_USER_DEPRECATED,
		'%a% should implement isConstantAllowed(), without it templates can read all constants.',
	);
	Assert::same('no constants', render('no constants', $policy));
});
