<?php declare(strict_types=1);

/**
 * Test: access to an element of an object is allowed as its methods offsetGet() and offsetSet().
 */

use Latte\Sandbox\SecurityPolicy;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


class Bag extends ArrayObject
{
}


class Holder
{
	public array $list = ['x' => 'value'];
	public ?Bag $bag = null;
}


function render(string $template, array $params = [], ?array $allowed = null, ?Closure $setup = null): string
{
	$latte = createLatte();
	if ($allowed !== null) {
		$latte->setPolicy($policy = SecurityPolicy::createSafePolicy()
			->allowTags(SecurityPolicy::All)
			->allowFunctions(['json_encode', 'count'])
			->allowProperties(Holder::class, SecurityPolicy::All)
			->allowMethods(Bag::class, $allowed));
		$setup && $setup($policy);
		$latte->setSandboxMode();
	}
	return $latte->renderToString('{contentType text}' . $template, $params);
}


/** The template needs exactly the $methods. */
function assertNeeds(array $methods, string $template, ?string $expected = null): void
{
	$params = fn() => ['o' => new Bag(['x' => 'value', 'n' => 1, 'arr' => ['y' => 1]]), 'list' => [new Bag(['x' => 'value'])]];
	$res = render($template, $params(), $methods);
	Assert::same($expected ?? render($template, $params()), $res);
	foreach ($methods as $method) {
		Assert::exception(
			fn() => render($template, $params(), array_diff($methods, [$method])),
			Latte\SecurityViolationException::class,
			"Calling Bag::$method() is not allowed.",
		);
	}
}


test('reading', function () {
	foreach ([
		'{$o[x]}', '{$o["arr"]["y"]}', '{="$o[x]"}', '{isset($o[x]) ? yes}',
		'{empty($o[x]) ? yes : no}', '{$o[x] ?? none}', '{$o[none] ?? none}',
		'{ifset $o[x]}yes{/ifset}', '{isset($o[arr][y]) ? yes}', '{foreach $o[arr] as $v}{$v}{/foreach}',
		'{var $f = fn($a) => $a[x]}{$f($o)}',
	] as $template) {
		assertNeeds(['offsetGet'], $template);
	}
});


test('writing', function () {
	foreach ([
		'{do $o[x] = 5}', '{do $o[] = 5}', '{var $o[x] = 5}', '{do [$o[x]] = [5]}', '{do [[$o[x]]] = [[5]]}',
		'{foreach [1, 2] as $o[x]}{/foreach}', '{foreach [1, 2] as $o[x] => $v}{/foreach}', '{foreach [[1], [2]] as [$o[x]]}{/foreach}',
		'{capture $o[x]}text{/capture}',
	] as $template) {
		assertNeeds(['offsetSet'], $template);
	}
});


test('reading and writing', function () {
	foreach ([
		'{do $o[n] += 5}', '{do $o[n]++}', '{=--$o[n]}', '{do $o[n] ??= 5}', '{do $o[none] ??= 5}',
		'{var $r = [&$o[arr]]}', '{do $r = &$o[arr]}',
		'{foreach $o[arr] as &$v}{/foreach}',
	] as $template) {
		assertNeeds(['offsetGet', 'offsetSet'], $template);
	}
});


test('nested writing', function () {
	foreach (['{do $o[arr][y] = 5}', '{do $o[arr][] = 5}', '{do $o[arr][y]++}', '{do $o[arr][y] ??= 5}'] as $template) {
		assertNeeds(['offsetGet'], $template);
	}

	assertNeeds(['offsetSet'], '{do $list[0][x] = 5}');
	Assert::exception(
		fn() => render('{do $o[inner][x] = 5}', ['o' => new Bag(['inner' => new Bag])], ['offsetGet']),
		Latte\SecurityViolationException::class,
		'Calling Bag::offsetSet() is not allowed.',
	);
});


test('writing to an object held by a property that cannot be written to', function () {
	class_exists('ReadOnlyHolder') || eval(str_replace('readonly', PHP_VERSION_ID < 80100 ? '' : 'readonly', 'class ReadOnlyHolder
	{
		public readonly Bag $bag;
		public readonly array $list;
		private $magic;
		public function __construct() { $this->bag = new Bag; $this->magic = new Bag; $this->list = ["x" => ["y" => 1]]; }
		public function __get($name) { return $this->magic; }
	}'));
	$allow = fn($policy) => $policy->allowProperties('ReadOnlyHolder', SecurityPolicy::All);
	foreach ([
		'{do $h->bag[x][y] = 1}{$h->bag[x][y]}',
		'{do $h->bag[x][y] ??= 1}{$h->bag[x][y]}',
		'{do $h->magic[x][] = 1}{$h->magic[x][0]}',
	] as $template) {
		Assert::same('1', render($template, ['h' => new ReadOnlyHolder], ['offsetGet', 'offsetSet'], $allow), $template);
	}
	Assert::same('1', render('{$h->list[x][y] ??= 5}', ['h' => new ReadOnlyHolder], [], $allow));
});


test('writing does not turn variables into references', function () {
	$template = '{do $a[o][x] = 1}{do $a[o][z][] = 1}{var $b = $a}{do $b[o] = 5}{=$a[o] === 5 ? shared : ok}';
	Assert::same('ok', render($template, ['a' => ['o' => new Bag]], ['offsetGet', 'offsetSet']));

	$holder = new Holder;
	$holder->bag = $bag = new Bag;
	render(
		'{do $h->bag[x] = 1}{do $h->bag[y][] = 1}{do $h->bag[z] ??= 1}{do $h->list[z] ??= 1}',
		['h' => $holder],
		['offsetGet', 'offsetSet'],
	);
	$clone = clone $holder;
	$clone->bag = null;
	$clone->list = [];
	Assert::same($bag, $holder->bag);
	Assert::same(['x' => 'value', 'z' => 1], $holder->list);
});


test('destructuring', function () {
	foreach ([
		'{do [x => $a] = $o}{$a}', '{do [arr => [y => $a]] = $o}{$a}', '{do [[x => $a]] = $list}{$a}', '{do [[[x => $a]]] = [$list]}{$a}',
		'{foreach $list as [x => $a]}{$a}{/foreach}', '{foreach [$list] as [[x => $a]]}{$a}{/foreach}',
	] as $template) {
		assertNeeds(['offsetGet'], $template);
	}

	Assert::exception(
		fn() => render('{do [&$a] = $arr}', ['arr' => [1]], []),
		Latte\SecurityViolationException::class,
		'Destructuring by reference is not allowed%a%',
	);
});


test('checked value cannot be replaced before the write', function () {
	foreach ([
		'{do $v[x] = ($v = $o)}', '{do $v[$v = $o] = 5}', '{do $v["{$z[($v = $o) ? 0 : 1]}"] = 5}',
		'{do $v[n] += ($v = $o) ? 1 : 0}', '{do $v[x] ??= ($v = $o) ? 1 : 0}',
		'{do $v[a][x] = ($v[a] = $o)}', '{do $v[a][x] ??= ($v[a] = $o) ? 1 : 0}', '{do [$v, $v[x]] = [$o, 5]}',
		'{do $v[($v = $o) ? x : y]++}', '{capture $v[x]|replace: a, ($v = $o) ? b : c}text{/capture}',
		'{do $r = &$v}{do $v[x] = ($r = $o)}',
		'{do $v[x] = &$w[($v = $o) ? 0 : 1]}',
	] as $template) {
		$o = new Bag;
		try {
			render($template, ['o' => $o, 'v' => [], 'z' => ['a']], []);
		} catch (Latte\SecurityViolationException) {
		}
		Assert::same([], $o->getArrayCopy(), $template);
	}
});


test('arrays and strings work the same as without the sandbox', function () {
	foreach ([
		'{$a[x]}{$a[y][z]}{$s[1]}{="$a[x]"}{[a, b][1]}', '{do $a[x] = 5}',
		'{do $a[] = 5}', '{do $a[add][add][] = 5}', '{do $added[x][y] = 5}',
		'{do $a[n]++}{$a[n]--}{++$a[n]}', '{do $a[n] += 5}{do $a[x] .= b}', '{=$a[n] = 5}{=$a[n] += 5}',
		'{=$a[x] ??= 5}{=$a[add] ??= 5}{=$a[add2][add] ??= 5}', '{do $b = $a}{do $a[y][z] ??= 1}{do $a[y][q] ??= 1}{do $b[y][q] = 2}',
		'{var $i = 0}{do $a[$i++] = $i}{do $a[$i++] ??= $i}{var $j = 0}{do $a[$j++] += $j}{do $a[y][$i++] ??= $i}', '{do $s[0] = Z}',
		'{do [$a[x], $a[y]] = [1, 2]}', '{do [$b, [, $c]] = [1, [2, 3]]}',
		'{=json_encode([$b, [$c]] = [1, [2, 3]])}', '{do [[$b]] = [null]}',
		'{foreach [[1, [2]], [3, [4]]] as $k => [$b, [$c]]}{$k}{$b}{$c}{$iterator->last}{/foreach}',
		'{foreach [[1, 2], [3, 4]] as $i => [$i, $v]}{$i}:{$v}{/foreach}',
		'{foreach [[1], [2]] as $a[] => [$a[]]}{/foreach}', '{var $i = 4}{foreach [[1], [2]] as $i => [$a[$i]]}{/foreach}',
		'{foreach [[[1], 2]] as $i => [[$i], $a[$i]]}{foreach [[3, 4]] as $i => [$i, $a[$i]]}{$i}{/foreach}{$i}{/foreach}',
		'{foreach [[1, 2], [3, 4], [5, 6]] as $i => [$i, $v]}{iterateWhile}{$i}:{$v}{/iterateWhile true}{/foreach}',
		'{foreach [1, 2] as $a[k] => $a[v]}{$a[k]}{/foreach}',
		'{foreach $a[y] as &$r}{do $r = 9}{/foreach}', '{do $r = &$a[y]}{do $r[z] = 9}', '{do $a[x] = &$s}{do $s = 9}',
		'{isset($a[y][z]) ? 1}{isset($a[q][z]) ? 1}{isset($none[q][z]) ? 1}{empty($none[q]) ? 1}{$none[q][z] ?? 1}',
		'{capture $a[x]}text{/capture}', '{$h->list[x]}{do $h->list[y] = 5}{do $h->list[z][] = 5}{$h->list[x] ?? 1}',
		'{$n?->list[x]}', '{$n?->list[x][y]}',
		'{foreach [a, b, c] as $x}{do $added[$x][pos] = count($added ?? [])}{/foreach}',
		'{do $a[m][] = $a}',
		'{var $i = 0}{do $a[$i][$i] = ++$i}{do $a[$i][$i + 1][$i++] = $i}{do $a[$i++][$i++] = $i}',
		'{do $a[p][q] ??= count($a)}{do $h->list[p][q] ??= count($h->list)}{var $i = 0}{do $a[$i++][$i++] ??= $i}',
		'{foreach [[1, 2], [1, 3], [2, 4]] as [$b, $c]}{$b}:{iterateWhile}{$c},{/iterateWhile $b === 1}|{/foreach}',
		'{foreach [[1, 2], [1, 3], [2, 4]] as [$b, $c]}{$b}:{iterateWhile $b === 1}{$c},{/iterateWhile}|{/foreach}',
		'{do $a[k] = (false or true)}{do $a[l] = (true and false)}{do $a[m] ??= (false or true)}{do $a[n] += (false or true)}{do $a[(false or true)] = 1}',
		'{var $i = 0}{var $w = [10, 20, 30]}{do $a[$i++] = &$w[$i]}{do $a[l][$i++][$i++] = &$w[$i - 1]}{do $w = [1, 2, 3]}',
		'{var $w = []}{do $a[k] = &$w[y]}{do $w = []}{do $b = $a}{do $b[k] = 9}',
		'{do [[$b], $b] = [[1], 2]}{do [[$c], $a[$c]] = [[1], 2]}{var $i = 0}{do [$a[$i], [$i], $a[$i]] = [0, [1], 2]}',
		'{foreach [[[1], 2]] as [[$b], $a[$b]]}{/foreach}{do [, [, $b], [k => $c]] = [1, [2, 3], [k => 4]]}{do [x => [$b], y => $a[$b]] = [y => 1, x => [2]]}',
		'{$h?->list[x]}',
	] as $template) {
		$template .= '|{json_encode([$a, $b ?? null, $c ?? null, $s, $h, $r ?? null, $added ?? null])}';
		$params = fn() => ['a' => ['x' => 'a', 'y' => ['z' => 'b'], 'n' => 1], 's' => 'str', 'h' => new Holder, 'n' => null];
		Assert::same(render($template, $params()), render($template, $params(), ['offsetGet', 'offsetSet']), $template);
	}
});
