<?php declare(strict_types=1);

/**
 * Test: CSS in HTML
 */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


$latte = createLatte();

Assert::match(
	'<style>\3C \></style>',
	$latte->renderToString('<style>{="<>"}</style>'),
);

Assert::match(
	'<style>\3C \/ \]\]\> \3C \! </style>',
	$latte->renderToString('<style>{="</"} {="]]>"} {="<!"} </style>'),
);

Assert::match(
	'<style></style>&lt;&gt;',
	$latte->renderToString('<style></style>{="<>"}'),
);

Assert::match(
	'<style>123</style>',
	$latte->renderToString('<style>{=123}</style>'),
);

Assert::match(
	'<style id="&lt;&gt;"></style>',
	$latte->renderToString('<style id="{="<>"}"></style>'),
);

Assert::match(
	'<style type="TEXT/CSS">\3C \></style>',
	$latte->renderToString('<style type="TEXT/CSS">{="<>"}</style>'),
);

Assert::match( // type is ignored
	'<style type="text/html">\3C \></style>',
	$latte->renderToString('<style type="text/html">{="<>"}</style>'),
);

Assert::match(
	'<style> a { background: url("\"") } </style>',
	$latte->renderToString('<style> a { background: url("{=\'"\'}") } </style>'),
);

// no escape
Assert::match(
	'<style><\/style></style>',
	$latte->renderToString('<style>{="</style>"|noescape}</style>'),
);
