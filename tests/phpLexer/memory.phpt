<?php declare(strict_types=1);

// memory taken by a long input

use Latte\Compiler\TagLexer;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


function getPeakMemory(string $code): int
{
	memory_reset_peak_usage();
	$before = memory_get_usage();
	(new TagLexer)->tokenize($code);
	return memory_get_peak_usage() - $before;
}


Assert::true(getPeakMemory(str_repeat('(1,', 5000)) < 10_000_000); // 15 000 tokens
Assert::true(getPeakMemory('"' . str_repeat('a', 50_000) . '"') < 1_000_000); // a single token
