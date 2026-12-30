<?php declare(strict_types=1);

// Arrow function

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$test = <<<'XX'
	fn($a) => $a,
	fn($x = 42) => $x,
	fn(&$x) => $x,
	fn&($x) => $x,
	fn(): int => $x,
	fn($a, $b) => $a and $b,
	fn($a, $b) => $a && $b,
	(fn() => 1) + 2,
	-(fn() => 1),
	(fn() => 1) ? 2 : 3,
	(fn() => 1)(),
	(fn() => 1) instanceof Closure,
	$f = fn() => 1,
	1 + (fn() => 2),
	$a ? 1 : fn() => 2,
	(1 + fn() => 2) . 'x',
	1 |> (fn($a) => $a),
	XX;

$node = parseCode($test);
$code = printNode($node);

Assert::same(
	loadContent(__FILE__, __COMPILER_HALT_OFFSET__),
	$code,
);

__halt_compiler();
fn($a) => $a,
fn($x = 42) => $x,
fn(&$x) => $x,
fn&($x) => $x,
fn(): int => $x,
fn($a, $b) => $a and $b,
fn($a, $b) => $a && $b,
(fn() => 1) + 2,
-(fn() => 1),
(fn() => 1) ? 2 : 3,
(fn() => 1)(),
(fn() => 1) instanceof Closure,
$f = (fn() => 1),
1 + (fn() => 2),
$a ? 1 : (fn() => 2),
1 + (fn() => 2) . 'x',
1 |> (fn($a) => $a)
