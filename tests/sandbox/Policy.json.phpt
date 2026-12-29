<?php declare(strict_types=1);

/**
 * Test: encoding to JSON in the sandbox reads only what the policy allows to read.
 */

use Latte\ContentType;
use Latte\Runtime\Html;
use Latte\Sandbox\SecurityPolicy;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


class Account
{
	public $name = 'john';
	public $password = 'secret';
	protected $protected = 'secret';
	private $private = 'secret';
}


class Opaque
{
	protected $protected = 'secret';
	private $private = 'secret';
}


class Label
{
	public $password = 'secret';


	public function __toString(): string
	{
		return 'label';
	}
}


class Collection implements Countable, IteratorAggregate
{
	public $password = 'secret';


	public function count(): int
	{
		return 2;
	}


	public function getIterator(): Iterator
	{
		return new ArrayIterator([1, 2]);
	}
}


class Exported implements JsonSerializable
{
	public $password = 'secret';


	public function __construct(
		private mixed $data = 'exported',
	) {
	}


	public function jsonSerialize(): mixed
	{
		return $this->data;
	}
}


enum Suit: string
{
	case Hearts = 'H';
}


enum ExportedSuit: string implements JsonSerializable
{
	case Hearts = 'H';


	public function jsonSerialize(): mixed
	{
		return 'exported';
	}
}


/** The safe policy with the filter |json, which formats a dynamic attribute as JSON. */
function createPolicy(): SecurityPolicy
{
	return SecurityPolicy::createSafePolicy()->allowFilters(['json']);
}


function createSandbox(?Latte\Policy $policy = null, string $contentType = ContentType::Html): Latte\Engine
{
	$latte = createLatte();
	$latte->setPolicy($policy ?? createPolicy());
	$latte->setSandboxMode();
	$latte->setContentType($contentType);
	return $latte;
}


function createPlain(string $contentType = ContentType::Html): Latte\Engine
{
	$latte = createLatte();
	$latte->setContentType($contentType);
	return $latte;
}


/** Asserts that the sandbox renders the templates like the engine outside of it. */
function assertLikePlain(Latte\Policy $policy, array $templates, mixed $value): void
{
	foreach ([ContentType::Html, ContentType::JavaScript] as $contentType) {
		$sandbox = createSandbox($policy, $contentType);
		$plain = createPlain($contentType);
		foreach ($templates[$contentType] as $template) {
			Assert::same(
				$plain->renderToString($template, ['v' => $value]),
				$sandbox->renderToString($template, ['v' => $value]),
				$template,
			);
		}
	}
}


/** Asserts that rendering each template in the sandbox throws the exception. */
function assertViolation(Latte\Policy $policy, array $templates, mixed $value, string $message): void
{
	foreach ([ContentType::Html, ContentType::JavaScript] as $contentType) {
		$sandbox = createSandbox($policy, $contentType);
		foreach ($templates[$contentType] as $template) {
			Assert::exception(
				fn() => $sandbox->renderToString($template, ['v' => $value]),
				Latte\SecurityViolationException::class,
				$message,
			);
		}
	}
}


// every place that encodes a value to JSON
$templates = [
	ContentType::Html => [
		'<script>var a = {$v};</script>',
		'<script type="application/json">{$v}</script>',
		'<a onclick="f({$v})"></a>',
		'<div data-x={[$v]}></div>',
		'<div title={$v|json}></div>',
		'<div n:attr="data-x: [$v]"></div>',
		'<div n:attr="[data-x => [$v]]"></div>',
		'<script>{=[1, [2, [$v]]]}</script>',
		'<div data-x={[1, [2, [$v]]]}></div>',
		'<script>{=[$v]|first}</script>',
	],
	ContentType::JavaScript => ['{$v}'],
];


test('an object whose property is not allowed is not encoded', function () use ($templates) {
	assertViolation(
		createPolicy(),
		$templates,
		new Account,
		"Access to 'name' property on a Account object is not allowed.",
	);
});


test('an object is encoded when the policy allows its properties', function () use ($templates) {
	$policy = createPolicy();
	$policy->allowProperties(Account::class, $policy::All);
	assertLikePlain($policy, $templates, new Account);
	Assert::same(
		'<script>{"name":"john","password":"secret"}</script>',
		createSandbox($policy)->renderToString('<script>{$v}</script>', ['v' => new Account]),
	);
});


test('every property is checked', function () use ($templates) {
	$policy = createPolicy();
	$policy->allowProperties(Account::class, ['name']);
	assertViolation($policy, $templates, new Account, "Access to 'password' property on a Account object is not allowed.");
});


test('values of properties are checked', function () use ($templates) {
	$policy = createPolicy();
	$policy->allowProperties(stdClass::class, $policy::All);
	$value = (object) ['list' => [1, (object) ['account' => new Account]]];
	assertViolation($policy, $templates, $value, "Access to 'name' property on a Account object is not allowed.");

	$policy->allowProperties(Account::class, $policy::All);
	assertLikePlain($policy, $templates, $value);
});


test('properties are read as JSON reads them', function () use ($templates) {
	assertViolation(
		createPolicy(),
		$templates,
		new ArrayObject(['password' => 'secret']),
		"Access to 'password' property on a ArrayObject object is not allowed.",
	);
	assertLikePlain(createPolicy(), $templates, new Opaque);
	assertLikePlain(createPolicy(), $templates, new stdClass);
	assertLikePlain(createPolicy(), $templates, fn() => null);
});


test('JsonSerializable is encoded only when the policy allows jsonSerialize()', function () use ($templates) {
	assertViolation(
		createPolicy(),
		$templates,
		new Exported,
		'Calling Exported::jsonSerialize() is not allowed.',
	);

	$policy = createPolicy();
	$policy->allowMethods(Exported::class, ['jsonSerialize']);
	assertLikePlain($policy, $templates, new Exported);
	assertLikePlain($policy, $templates, new Exported(['a' => [1, 2]]));
	Assert::same(
		'<script>"exported"</script>',
		createSandbox($policy)->renderToString('<script>{$v}</script>', ['v' => new Exported]),
	);
});


test('the value returned by jsonSerialize() is checked', function () use ($templates) {
	$policy = createPolicy();
	$policy->allowMethods(Exported::class, ['jsonSerialize']);
	$value = new Exported(['account' => new Account]);
	assertViolation($policy, $templates, $value, "Access to 'name' property on a Account object is not allowed.");

	$policy->allowProperties(Account::class, $policy::All);
	assertLikePlain($policy, $templates, $value);
});


test('jsonSerialize() returning the object itself reads its properties', function () use ($templates) {
	$policy = createPolicy();
	$policy->allowMethods(Exported::class, ['jsonSerialize']);
	$value = new Exported;
	(fn() => $this->data = $this)->call($value);
	assertViolation($policy, $templates, $value, "Access to 'password' property on a Exported object is not allowed.");

	$policy->allowProperties(Exported::class, $policy::All);
	assertLikePlain($policy, $templates, $value);
});


test('enums', function () use ($templates) {
	assertLikePlain(createPolicy(), $templates, Suit::Hearts);
});


test('a recursive structure fails like outside the sandbox', function () {
	$policy = createPolicy();
	$policy->allowProperties(stdClass::class, $policy::All);
	$value = new stdClass;
	$value->self = $value;
	Assert::exception(
		fn() => createSandbox($policy)->renderToString('<script>{$v}</script>', ['v' => $value]),
		JsonException::class,
	);
});


test('a top-level object in data-* is not encoded, as outside the sandbox', function () {
	$policy = createPolicy();
	$policy->allowMethods(Exported::class, ['jsonSerialize']);
	$sandbox = createSandbox($policy);
	$plain = createPlain();
	foreach (['<div data-x={$v}></div>', '<div n:attr="data-x: $v"></div>'] as $template) {
		foreach ([new Label, new Exported] as $value) {
			$expected = @$plain->renderToString($template, ['v' => $value]); // @ - invalid value of the attribute
			$actual = @$sandbox->renderToString($template, ['v' => $value]); // @ - invalid value of the attribute
			Assert::same($expected, $actual);
		}
	}
});


test('other values are encoded as outside the sandbox', function () use ($templates) {
	$templates[ContentType::Html][] = '<div data-x={$v}></div>';
	$templates[ContentType::Html][] = '<div n:attr="data-x: $v"></div>';
	$values = ['a"\'</script>&', 1, 1.5, true, false, null, [], [1, 'a'], ['k' => [1, [2, null]]]];
	foreach ($values as $value) {
		assertLikePlain(createPolicy(), $templates, $value);
	}

	$sandbox = createSandbox();
	$plain = createPlain();
	foreach (['<a onclick={$v}></a>', '<div n:attr="onclick: $v"></div>'] as $template) {
		foreach (['a"\'</script>&', 1, 1.5, null] as $value) {
			Assert::same($plain->renderToString($template, ['v' => $value]), $sandbox->renderToString($template, ['v' => $value]));
		}
	}
});


test('n:attr follows the content types of attributes registered by extensions', function () {
	$extension = new class extends Latte\Extension {
		public function getAttributeContentTypes(): array
		{
			return ['data-code' => ContentType::JavaScript];
		}
	};
	$sandbox = createSandbox();
	$sandbox->addExtension($extension);
	$plain = createPlain();
	$plain->addExtension($extension);
	$template = '<div n:attr="data-code: $code, data-x: $v"></div>';
	$params = ['code' => [new Account], 'v' => [1]];
	$expected = @$plain->renderToString($template, $params); // @ - an array is invalid in a JavaScript attribute
	$actual = @$sandbox->renderToString($template, $params); // @ - an array is invalid in a JavaScript attribute
	Assert::same($expected, $actual);
	Assert::exception(
		fn() => $sandbox->renderToString($template, ['v' => [new Account]] + $params),
		Latte\SecurityViolationException::class,
		"Access to 'name' property on a Account object is not allowed.",
	);
});


test('the check applies to the printed value, not to the input of filters', function () {
	$latte = createSandbox(createPolicy()->allowMethods(Traversable::class, ['getIterator', 'count']));
	Assert::same('<script>2</script>', $latte->renderToString('<script>{$v|length}</script>', ['v' => new Collection]));
	Assert::same('<script>1</script>', $latte->renderToString('<script>{$v|first}</script>', ['v' => new Collection]));

	$accounts = new class implements IteratorAggregate {
		public function getIterator(): Iterator
		{
			yield new Account;
		}
	};
	foreach (['<script>{$v|first}</script>', '<a onclick="f({$v|first})"></a>', '<div title={$v|first|json}></div>'] as $template) {
		Assert::exception(
			fn() => $latte->renderToString($template, ['v' => $accounts]),
			Latte\SecurityViolationException::class,
			"Access to 'name' property on a Account object is not allowed.",
		);
	}
});


test('HTML content is printed as string', function () use ($templates) {
	$sandbox = createSandbox();
	$plain = createPlain();
	$cases = [
		['<div>{$v}</div>', new Html('<b>bold</b>')],
		['<div data-x={$v}></div>', new Html('<b>bold</b>')],
		['<div>{$v}</div>', new Label],
		['<a title={$v}></a>', new Label],
		['<div n:attr="title: $v"></div>', new Label],
	];
	foreach ($cases as [$template, $value]) {
		Assert::same($plain->renderToString($template, ['v' => $value]), $sandbox->renderToString($template, ['v' => $value]));
	}

	assertLikePlain(createPolicy(), $templates, new Html('<b>bold</b>'));
});


test('HTML object inside an array or in |json is encoded as an object', function () {
	$html = new class implements Latte\Runtime\HtmlStringable {
		public $password = 'secret';


		public function __toString(): string
		{
			return '<b>bold</b>';
		}
	};
	foreach ([
		'<script>{=[$v]}</script>',
		'<div data-x={[$v]}></div>',
		'<div n:attr="data-x: [$v]"></div>',
		'<div title={$v|json}></div>',
	] as $template) {
		Assert::exception(
			fn() => createSandbox()->renderToString($template, ['v' => $html]),
			Latte\SecurityViolationException::class,
			"Access to 'password' property on a %a% object is not allowed.",
		);
	}
});


test('enum with jsonSerialize()', function () {
	Assert::exception(
		fn() => createSandbox()->renderToString('<script>{$v}</script>', ['v' => ExportedSuit::Hearts]),
		Latte\SecurityViolationException::class,
		'Calling ExportedSuit::jsonSerialize() is not allowed.',
	);
});


if (PHP_VERSION_ID >= 80400) {
	test('property hooks', function () use ($templates) {
		eval('class Hooked { public string $name = "raw" { get => strtoupper($this->name); } public string $virtual { get => "virtual"; } }');
		$policy = createPolicy()->allowProperties('Hooked', ['name']);
		assertViolation($policy, $templates, new Hooked, "Access to 'virtual' property on a Hooked object is not allowed.");
		assertLikePlain(createPolicy()->allowProperties('Hooked', ['name', 'virtual']), $templates, new Hooked);
	});


	test('lazy objects', function () {
		$class = new ReflectionClass(Account::class);
		$policy = createPolicy()->allowProperties(Account::class, SecurityPolicy::All);
		foreach ([
			$class->newLazyGhost(function (Account $obj) { $obj->name = 'jack'; }),
			$class->newLazyProxy(function () {
				$obj = new Account;
				$obj->name = 'jack';
				return $obj;
			}),
		] as $obj) {
			Assert::contains('"name":"jack"', createSandbox($policy)->renderToString('<script>{$v}</script>', ['v' => $obj]));
		}
	});
}


test('variables passed by reference are not changed', function () {
	$policy = createPolicy()->allowProperties(Account::class, SecurityPolicy::All);
	$account = new Account;
	$params = ['v' => ['data-x' => [&$account]]];
	foreach (['<script>{$v}</script>', '<div n:attr="$v"></div>'] as $template) {
		createSandbox($policy)->renderToString($template, $params);
		Assert::type(Account::class, $account);
	}
});


test('the engine outside the sandbox is not affected', function () {
	$latte = createLatte();
	$latte->setPolicy(createPolicy());
	Assert::same(
		'<script>{"name":"john","password":"secret"}</script><div data-x=\'[{"name":"john","password":"secret"}]\'></div>',
		$latte->renderToString('<script>{$v}</script><div n:attr="data-x: [$v]"></div>', ['v' => new Account]),
	);
});


test('{sandbox} included from a template outside the sandbox', function () {
	$latte = createLatte();
	$latte->setPolicy(createPolicy());
	$latte->setLoader(new Latte\Loaders\StringLoader([
		'main' => '{sandbox inc.latte, v: $v}',
		'inc.latte' => '<script>{$v}</script>',
	]));
	Assert::same('<script>[1]</script>', $latte->renderToString('main', ['v' => [1]]));
	Assert::exception(
		fn() => $latte->renderToString('main', ['v' => new Account]),
		Latte\SecurityViolationException::class,
		"Access to 'name' property on a Account object is not allowed.",
	);
});
