<?php declare(strict_types=1);

/**
 * Test: {foreach} + {continueIf}, {breakIf}, {skipIf}
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$latte = createLatte();

Assert::exception(
	fn() => $latte->compile('{breakIf true}'),
	Latte\CompileException::class,
	'Tag {breakIf} is unexpected here (on line 1 at column 1)',
);

Assert::exception(
	fn() => $latte->compile('{foreach $a as $b}{block}{breakIf true}{/block}{/foreach}'),
	Latte\CompileException::class,
	'Tag {breakIf} is unexpected here (on line 1 at column 26)',
);

Assert::exception(
	fn() => $latte->compile('{foreach $a as $b}{else}{if $a}{continueIf true}{/if}{/foreach}'),
	Latte\CompileException::class,
	'Tag {continueIf} is unexpected here (on line 1 at column 32)',
);

Assert::exception(
	fn() => $latte->compile('{breakIf}'),
	Latte\CompileException::class,
	'Missing arguments in {breakIf} (on line 1 at column 1)',
);

Assert::noError(fn() => $latte->compile('{foreach $a as $b}{if $a}{breakIf true}{/if}{/foreach}'));
Assert::noError(fn() => $latte->compile('{foreach $a as $b}{if $a}{else}{breakIf true}{/if}{/foreach}'));
Assert::noError(fn() => $latte->compile('{foreach $a as $b}{ifset $a}{breakIf true}{/ifset}{/foreach}'));
Assert::noError(fn() => $latte->compile('{for ;;}{if true}{breakIf true}{/if}{/for}'));


$template = <<<'EOD'

	{foreach [0, 1, 2, 3] as $item}
		{continueIf $item % 2}
		{$iterator->counter}. item
	{/foreach}

	---

	{foreach [0, 1, 2, 3] as $item}
		{skipIf $item % 2}
		{$iterator->counter}. item
	{/foreach}

	---

	{foreach [0, 1, 2, 3] as $item}
		{breakIf $item % 2}
		{$iterator->counter}. item
	{/foreach}


	EOD;

Assert::matchFile(
	__DIR__ . '/expected/foreach.breaking.php',
	$latte->compile($template),
);

Assert::match(
	<<<'XX'

			1. item
			3. item

		---

			1. item
			2. item

		---

			1. item

		XX,
	$latte->renderToString($template),
);


$template = <<<'EOD'

	<ul title="foreach break">
		<li n:foreach="[0, 1, 2, 3] as $i">{$i}{breakIf true}</li>
	</ul>

	<ul title="foreach continue">
		<li n:foreach="[0, 1, 2, 3] as $i">{$i}{continueIf true}</li>
	</ul>

	<ul title="foreach skip">
		<li n:foreach="[0, 1, 2, 3] as $i">{$i}{skipIf true}</li>
	</ul>


	<ul title="inner foreach break">
		<li n:inner-foreach="[0, 1, 2, 3] as $i">{$i}{breakIf true}</li>
	</ul>

	<ul title="inner foreach continue">
		<li n:inner-foreach="[0, 1, 2, 3] as $i">{$i}{continueIf true}</li>
	</ul>

	<ul title="inner foreach skip">
		<li n:inner-foreach="[0, 1, 2, 3] as $i">{$i}{skipIf true}</li>
	</ul>

	EOD;

Assert::matchFile(
	__DIR__ . '/expected/foreach.breaking.attr.php',
	$latte->compile($template),
);

Assert::match(
	<<<'XX'

		<ul title="foreach break">
			<li>0</li></ul>

		<ul title="foreach continue">
			<li>0</li>	<li>1</li>	<li>2</li>	<li>3</li></ul>

		<ul title="foreach skip">
			<li>0</li>	<li>1</li>	<li>2</li>	<li>3</li></ul>


		<ul title="inner foreach break">
			<li>0</li>
		</ul>

		<ul title="inner foreach continue">
			<li>0123</li>
		</ul>

		<ul title="inner foreach skip">
			<li>0123</li>
		</ul>

		XX,
	$latte->renderToString($template),
);


$template = <<<'EOD'
	{foreach [0, 1] as $i}
	<div>
		<span>{breakIf true}</span>
	</div>
	{/foreach}

	<div>
		{foreach [0, 1] as $i}
			<span>{breakIf true}</span>
		{/foreach}
	</div>

	EOD;

Assert::matchFile(
	__DIR__ . '/expected/foreach.breaking.tags.php',
	$latte->compile($template),
);

Assert::match(
	<<<'XX'
		<div>
			<span></span></div>
		<div>
				<span></span></div>

		XX,
	$latte->renderToString($template),
);


// {else} is not a part of the loop, so the tags concern the loop around it
$items = '{foreach [] as $item}{else}';
Assert::same(
	'1<p>x</p>2<p></p>3<p>x</p>',
	$latte->renderToString('{foreach [1, 2, 3] as $i}{$iterator->counter}<p>' . $items . '{continueIf $i === 2}{/foreach}x</p>{/foreach}'),
);

Assert::same(
	'1<p>x</p>2<p></p>2<p>x</p>',
	$latte->renderToString('{foreach [1, 2, 3] as $i}{$iterator->counter}<p>' . $items . '{skipIf $i === 2}{/foreach}x</p>{/foreach}'),
);

Assert::same(
	'1<p>x</p>2<p></p>[1]1<p>x</p>2<p></p>[2]',
	$latte->renderToString(
		'{foreach [1, 2] as $j}{foreach [1, 2, 3] as $i}{$iterator->counter}<p>'
		. $items
		. '{breakIf $i === 2}{/foreach}x</p>{/foreach}[{$iterator->counter}]{/foreach}',
	),
);

Assert::same(
	'0x12x',
	$latte->renderToString('{for $i = 0; $i < 3; $i++}{$i}' . $items . $items . '{if true}{continueIf $i === 1}{/if}{/foreach}{/foreach}x{/for}'),
);
