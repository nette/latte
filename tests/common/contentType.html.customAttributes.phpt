<?php declare(strict_types=1);

/**
 * Test: content types of custom attributes registered by Extension::getAttributeContentTypes()
 */

use Latte\ContentType;
use Latte\Runtime\Html;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';


class AttributeContentTypesExtension extends Latte\Extension
{
	public function getAttributeContentTypes(): array
	{
		return [
			'data-tippy-content' => ContentType::Html,
			'x-on:*' => ContentType::JavaScript,
			'x-style' => ContentType::Css,
		];
	}
}


$latte = createLatte();
$latte->addExtension(new AttributeContentTypesExtension);
$params = [
	'x' => '<b>"a" & {</b>',
	'html' => new Html('<b>x</b>'),
	'arr' => ['a' => 1],
];

// JavaScript, like onclick
Assert::same(
	'<a onclick="f(&quot;\u003Cb\u003E\&quot;a\&quot; \u0026 &#123;\u003C/b\u003E&quot;)" x-on:click="f(&quot;\u003Cb\u003E\&quot;a\&quot; \u0026 &#123;\u003C/b\u003E&quot;)" X-ON:Click="f(&quot;\u003Cb\u003E\&quot;a\&quot; \u0026 &#123;\u003C/b\u003E&quot;)">',
	$latte->renderToString('<a onclick="f({$x})" x-on:click="f({$x})" X-ON:Click="f({$x})">', $params),
);

// prefix does not match the attribute without it
Assert::same(
	'<a x-on="f(&lt;b&gt;&quot;a&quot; &amp; &#123;&lt;/b&gt;)" data-foo="f(&lt;b&gt;&quot;a&quot; &amp; &#123;&lt;/b&gt;)">',
	$latte->renderToString('<a x-on="f({$x})" data-foo="f({$x})">', $params),
);

// CSS, like style
Assert::same(
	'<a style="a:\3C b\&gt;\&quot;a\&quot; \26  \&#123;\3C \/b\&gt;" x-style="a:\3C b\&gt;\&quot;a\&quot; \26  \&#123;\3C \/b\&gt;">',
	$latte->renderToString('<a style="a:{$x}" x-style="a:{$x}">', $params),
);

// HTML, like srcdoc
Assert::same(
	'<a srcdoc="<p>&amp;lt;b&amp;gt;&amp;quot;a&amp;quot; &amp;amp; &amp;#123;&amp;lt;/b&amp;gt;" data-tippy-content="<p>&amp;lt;b&amp;gt;&amp;quot;a&amp;quot; &amp;amp; &amp;#123;&amp;lt;/b&amp;gt;" data-tippy-content="<p>&lt;b&gt;x&lt;/b&gt;">',
	$latte->renderToString('<a srcdoc="<p>{$x}" data-tippy-content="<p>{$x}" data-tippy-content="<p>{$html}">', $params),
);

// dynamic attribute
Assert::same(
	'<a onclick="&lt;b&gt;&quot;a&quot; &amp; &#123;&lt;/b&gt;" x-on:click="&lt;b&gt;&quot;a&quot; &amp; &#123;&lt;/b&gt;" data-tippy-content="&amp;lt;b&amp;gt;&amp;quot;a&amp;quot; &amp;amp; &amp;#123;&amp;lt;/b&amp;gt;" data-tippy-content="&lt;b&gt;x&lt;/b&gt;" x-style="a: 1" data-foo=\'{"a":1}\'>',
	$latte->renderToString(
		'<a onclick={$x} x-on:click={$x} data-tippy-content={$x} data-tippy-content={$html} x-style={$arr} data-foo={$arr}>',
		$params,
	),
);

// n:attr
Assert::same(
	'<a x-on:click="&lt;b&gt;&quot;a&quot; &amp; &#123;&lt;/b&gt;" data-tippy-content="&amp;lt;b&amp;gt;&amp;quot;a&amp;quot; &amp;amp; &amp;#123;&amp;lt;/b&amp;gt;" x-style="a: 1" data-foo=\'{"a":1}\'>',
	$latte->renderToString(
		'<a n:attr="\'x-on:click\' => $x, \'data-tippy-content\' => $x, \'x-style\' => $arr, \'data-foo\' => $arr">',
		$params,
	),
);

Assert::contains(
	"NAttrNode::attrs(\$ʟ_tmp, false, contentTypes: ['on*' => 'js', 'style' => 'css', 'srcdoc' => 'html', 'data-tippy-content' => 'html', 'x-on:*' => 'js', 'x-style' => 'css'], tag: 'a')",
	$latte->compile('<a n:attr="a => 1">'),
);
Assert::contains('NAttrNode::attrs($ʟ_tmp, false, tag: \'a\')', createLatte()->compile('<a n:attr="a => 1">')); // built-in content types are the default

// blocks
Assert::same(
	'<a onclick="f(&quot;\u003Ci\u003E\u0026lt;b\u0026gt;\&quot;a\&quot; \u0026amp; &#123;\u0026lt;/b\u0026gt;\u003C/i\u003E&quot;)" x-on:click="f(&quot;\u003Ci\u003E\u0026lt;b\u0026gt;\&quot;a\&quot; \u0026amp; &#123;\u0026lt;/b\u0026gt;\u003C/i\u003E&quot;)" data-tippy-content="<p>&lt;i&gt;&amp;lt;b&amp;gt;&quot;a&quot; &amp;amp; &#123;&amp;lt;/b&amp;gt;&lt;/i&gt;">',
	$latte->renderToString(
		'{define b}<i>{$x}</i>{/define}<a onclick="f({include b})" x-on:click="f({include b})" data-tippy-content="<p>{include b}">',
		$params,
	),
);

// XML has no attribute content types
Assert::same(
	'<a x-on:click="f(&lt;b&gt;&quot;a&quot; &amp; {&lt;/b&gt;)" data-tippy-content="&lt;p&gt;&lt;b&gt;&quot;a&quot; &amp; {&lt;/b&gt;" x-style="&lt;b&gt;&quot;a&quot; &amp; {&lt;/b&gt;">',
	$latte->renderToString(
		'{contentType xml}<a x-on:click="f({$x})" data-tippy-content="{=\'<p>\'}{$x}" n:attr="\'x-style\' => $x">',
		$params,
	),
);
