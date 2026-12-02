<?php declare(strict_types=1);

/**
 * Test: Latte\Essential\Filters::checkUrl()
 */

use Latte\Essential\Filters;
use Latte\Runtime\TrustedUrl;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


Assert::same('', Filters::checkUrl(''));
Assert::same('', Filters::checkUrl('http://'));
Assert::same('http://x', Filters::checkUrl('http://x'));
Assert::same('http://x:80', Filters::checkUrl('http://x:80'));
Assert::same('', Filters::checkUrl('http://nette.org@1572395127'));
Assert::same('https://x', Filters::checkUrl('https://x'));
Assert::same('ftp://x', Filters::checkUrl('ftp://x'));
Assert::same('mailto:x', Filters::checkUrl('mailto:x'));
Assert::same('/', Filters::checkUrl('/'));
Assert::same('/a:b', Filters::checkUrl('/a:b'));
Assert::same('//x', Filters::checkUrl('//x'));
Assert::same('#aa:b', Filters::checkUrl('#aa:b'));
Assert::same('', Filters::checkUrl('data:'));
Assert::same('', Filters::checkUrl('javascript:'));
Assert::same('', Filters::checkUrl(' javascript:'));
Assert::same('javascript', Filters::checkUrl('javascript'));


// values that are not string or Stringable are left to the formatter
$obj = new stdClass;
Assert::same(null, Filters::checkUrl(null));
Assert::same(1, Filters::checkUrl(1));
Assert::same(true, Filters::checkUrl(true));
Assert::same(false, Filters::checkUrl(false));
Assert::same([1, 2], Filters::checkUrl([1, 2]));
Assert::same($obj, Filters::checkUrl($obj));


// TrustedUrl is not checked
Assert::same('javascript:alert(1)', Filters::checkUrl(new TrustedUrl('javascript:alert(1)')));
Assert::same('data:text/html,<b>', Filters::checkUrl(new TrustedUrl('data:text/html,<b>')));
Assert::same('app://x', Filters::checkUrl(new TrustedUrl('app://x')));
Assert::same('', Filters::checkUrl(new TrustedUrl(null)));

Assert::same('', Filters::checkUrl('javascript:alert(1)'));
Assert::same('', Filters::checkUrl('data:text/html,<b>'));
Assert::same('', Filters::checkUrl('app://x'));
