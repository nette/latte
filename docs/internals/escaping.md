# Context-sensitive escaping

Latte's automatic escaping depends on **where** the output lands (HTML text vs an
attribute vs `<script>` vs `<style>` vs a URL), and it is implemented across **two
layers that must stay in sync**.

## The two-place invariant

- **Compile time** — `Compiler/Escaper.php` runs a context state machine
  (`enterHtmlText`/`Tag`/`Attribute`/`Comment`/`Raw`/`BogusTag`, plus
  `enterContentType` used by `{contentType}`) and, per
  `(contentType, state, subType)`, emits a string that **calls** a runtime escaping
  function (e.g. `LR\HtmlHelpers::escapeText(...)`, `LR\Helpers::escapeCss(...)`;
  plain-text output goes through the `escape` filter instead). The subType is not
  purely state-derived: `enterHtmlAttribute` takes `js`, `css` or `html` from the
  attribute content type table (`on*`, `style`, `srcdoc` and custom attributes, see below)
  and `url` for URL attributes, and `enterHtmlText` classifies a
  `<script>` by its `type` attribute and gives the content of `<textarea>` and `<title>`
  (also nested elements in them, but not `<title>` in SVG) the subType `rcdata`. `export()` serializes the state as a composite string
  (`'html/attr/js'`) — the key format used for block escaping and the convertor
  table below.
- **Runtime** — the actual escaping functions live in `Runtime\Helpers` (JS / CSS /
  iCal) and `Runtime\HtmlHelpers` / `XmlHelpers` (HTML / XML; note XML is not
  self-contained — XML comments and mandatory attribute escaping route to
  `HtmlHelpers`). The routines are single-source there, but the **context→function
  mapping exists twice** inside `Compiler\Escaper`: the
  `escape()`/`escapeMandatory()` match tables drive compile-time escaping, while
  the separate `Convertors` constant behind `Escaper::getConvertor` drives the
  runtime content-type conversion (`Helpers::convertTo`) and serves
  `Runtime\Template` both when including into an incompatible target type and as
  the block content-type compatibility predicate (`Escaper::canBeOverridden()`, which
  leaves out the `JsLiterals` table of convertors into a JS string literal) — `escape()` does not consult
  `getConvertor`. The two tables even use **different key spaces** (state constants
  vs. `export()`-style composite strings), which is exactly how they can silently
  diverge.

**Therefore: changing escaping in only one layer is a silent hole.** A new content
type or a changed escaping rule must be reflected in *both* `Compiler\Escaper` and the
`Runtime\*` helpers, or generated templates will call an escaper that behaves
differently than the compiler assumed. HTML or text included into JS (`<script>`, `on*`,
a JS template) becomes a JS string literal, never code, like a value printed inside it
(`f({$x})`). The whole value of a dynamic attribute (`onclick={$x}`) is code by design,
but `{include}` cannot tell it forms one. CSS has no such literal, so text and HTML
cannot be included into `<style>` or `style` at all.

In the sandbox `json_encode()` may read only what the policy allows (see
[sandbox-and-passes.md](sandbox-and-passes.md)), so every place that encodes a value to
JSON passes it through `RuntimeChecker::json()` first: the JavaScript escapers of
`Escaper::escape()`, the `data` and `json` formatters chosen by `ExpressionAttributeNode`,
and `data-*` in `NAttrNode`. The sandbox pass places the check through variants of these
nodes; `Escaper::encodesJson()` names the contexts of `escape()` that encode to JSON and
must change with them. Code printed by `%escape` gets no check.

## Characters written as codes in JS and CSS

A value in JS or CSS has two readers: first the one that looks for the end of the code (the
HTML parser, or JavaScript looking for the end of a string), then the one that decodes the
literal. A character that means something to the first one is therefore written as a code
(`\u003C`, in CSS `\3C `), which only the second one understands, so the value stays the same.

| Character | Where it would do harm |
|---|---|
| `<` `>` | `</script>`, `<!--` followed by `<script>`, any tag inside `<svg>`, `]]>` in CDATA |
| `&` | an entity inside `<svg>`, where `&quot;` would end the string |
| `'` `` ` `` `$` | safeguard: a print the author put into quotes or into a template literal |
| `*/` | safeguard: a print in a comment |

The first two rows are needed for correctness: inside `<svg>` and `<math>` the browser reads
the content of `<script>` and `<style>` as markup. Writing codes is right there, in an HTML
`<script>` and in CDATA alike, so a value needs neither a second pass nor to know where it
is. The safeguards only soften a mistake, quotes around a print stay forbidden: in
`"a {$x} b"` the first quote of the literal ends the string, and a print in a regular
expression is not covered either. CSS writes `<` and `&` as codes, other characters stay
behind a backslash.

### Finished code inside `<svg>`

Code printed by `|noescape` or included from a JS or CSS template cannot be written as
codes, `<` in it may be an operator. In an HTML `<script>` it is enough to break `</script`;
inside `<svg>` and `<math>` `<` and `&` become entities, which the browser decodes there.
`Escaper::isForeign()` finds out by the ancestors and enters the state `html/foreign`
instead of `html/raw`, except for `text/html`, whose values are escaped with quotes in both. Some elements
lead back to HTML, but only in their own language: `<title>` in SVG, not in MathML. `<annotation-xml>` does so
only with a certain `encoding`, so it counts as MathML, which is safe. When everything the element prints is wrapped in one
`<![CDATA[ ]]>`, the state is `html/cdata`: entities do not work there and only `]]>` is split.
It can arise from two outputs too, so a value is also separated from its neighbours when it ends
with `]` or starts with `>` or `]>`; the content stays the same. When Latte cannot tell that a print
is inside the section (`Escaper::isCdata()`), the state is `html/foreign`, which is safe, but the
code in the section would get entities. An `<svg>` in another template than its `<script>` is not
recognized, so such finished code is not protected; values are, by their codes.

## XML shares the HTML states but not their names

The XML escaper runs the same state machine as HTML (`$state` is `HtmlText`,
`HtmlAttribute`, …), but `export()` names those states after XML: `xml`, `xml/attr`,
`xml/comment`. Anything comparing an exported type against `html` therefore misses XML;
code that means "markup" (`FilterExecutor` unwrapping `HtmlStringable`, `{capture}`
wrapping its output back into `Html`, `|indent`) accepts both, and `{capture}` compares
against `Escaper::getContentType()` rather than a constant.

Exporting XML as `html` used to make XML and HTML convert into each other like HTML into
HTML (and XML into XML failed). `getConvertor` keeps those conversions working through
`getXmlHtmlConvertor`, which maps the XML side to its HTML twin (XML text to `html/rcdata`,
since neither separates braces) and triggers
`E_USER_DEPRECATED` as soon as such a convertor is looked up, so that overriding a
block (`Template::addBlock()` only asks whether one exists) is reported too. Conversions within XML, and from text, JS or CSS into
XML, have their own `Convertors` entries and use the XML escapers.

## `srcdoc` is escaped twice

The value of `srcdoc` is an HTML document: the browser attribute-decodes it and then
parses the result as HTML. Escaping it only as an attribute is therefore an XSS —
`&lt;script&gt;` decodes to a live `<script>`, and an iframe without `sandbox` shares
the parent's origin. `HtmlHelpers::escapeHtmlAttr` escapes a value twice as an attribute
value: Latte does not parse the document, so the value may land in its text as well as in
one of its attributes, where an unescaped quote would let it add an event handler. An
`Html` object is markup and is encoded only once, so trusted HTML keeps its tags, and so
is a value printed with `|noescape` (`escapeMandatory()`). All three places route
`srcdoc` through it: the `html/attr/html` state in `escape()` and in the
`Convertors`, and `formatSrcdocAttribute` for dynamic attributes and `n:attr`. A block
defined there becomes HTML by one attribute decoding (`convertHtmlAttrToHtml`), which
`getConvertor()` applies before converting it as HTML anywhere else.

With `Feature::MigrationWarnings`, `formatSrcdocAttribute` warns about a plain value
whose document differs from its text (it contains a tag or a character reference),
i.e. one that used to render as markup. Only the formatter paths warn: a mixed value
like `srcdoc="<p>{$x}</p>"` is escaped by code `Escaper::escape()` emits, and
`Escaper` has no access to feature flags.

## Braces are separated by a comment

Frameworks that compile templates from the DOM (Vue, petite-vue, AngularJS) read the
text after the browser has decoded entities, so `&#123;&#123;` is no protection against
`{{ }}` injection. `escapeText` (and `convertAttrToHtml`, `convertHtmlAttrToHtml`, `convertRcDataToHtml`) insert
`<!-- -->` after each `{` followed by another one or ending the string, and before a
leading one, so `{{` cannot form even from two adjacent outputs. An attribute cannot hold
a comment: the `&#123;` of `escapeAttr` does not stop AngularJS, which interpolates
attributes. Where Latte cannot tell text from an attribute (the content of
`<script type="text/template">` and of `srcdoc`), the value is escaped as an attribute:
Vue 3 compiles a template string before decoding entities, so `&#123;` protects there,
while Vue 2 decodes them first.

Inside `<textarea>` and `<title>` (`html/rcdata`) a comment is displayed as text and would
corrupt the value, so `escapeRcData` leaves braces alone. A block defined there is
`html/rcdata` too: filters see that type, and `Escaper::getConvertor()` converts it like
HTML text after `convertRcDataToHtml` has separated the braces, so it can be included
anywhere HTML can. A block from ordinary text included there keeps its separators, since
its output was escaped elsewhere. HTML printed or included there stays HTML, so filters
of the block still see its tags and the block included into ordinary text renders them;
`convertHtmlToRcData` therefore only neutralizes `</textarea` and `</title`, which would
end the element, also in a value printed with `|noescape`. Encoding every `<`
(`htmlspecialchars` without double encoding) would display the same in the element, but
the tags would be gone for the filters and the inclusion. Like braces, the end tag must
not form from adjacent outputs, so a `<` at the end of a value followed only by a start
of `/textarea` or `/title` is neutralized too: the `<` of an end tag split between
outputs is always in the first one.

## Elements that the browser reads as text

Latte parses the content of `<textarea>`, `<title>`, `<noscript>`, `<iframe>`, `<xmp>`,
`<noembed>` and `<noframes>` as HTML, while the browser looks there only for the end tag
(in `<noscript>` when JavaScript is on). Nothing else has a meaning for it, so neither a comment nor
the quotes of an attribute protect the content, and `escapeComment`, JSON in an attribute and
a block of data leave `<` in a value. Escaping of single values cannot solve it, because a value
often does not know where it lands: a block is escaped in the child template and the `<title>`
around it is in the layout. Only the element knows, so `ElementNode` buffers its whole content
and `HtmlHelpers::sanitizeTextContent()` neutralizes the end tag. It must be only the end tag of
that element, `<noscript><iframe></iframe></noscript>` is common. Not covered is an element whose
tags Latte does not pair: printed outside of Latte around the output of a template, or closed in
another place than opened (`{if $x}<noscript>{/if}`), which only strict parsing refuses.

The content is escaped and sanitized for the element it was written in, so `validateTagChange()`
refuses `n:tag` and a dynamic tag name that would turn an element into one of these, or one of
them into another element. The same goes for every element whose name decides about escaping:
`<object>`, whose `data` is a URL, and `<svg>`, `<math>` and the elements that lead from them back to
HTML, which decide how `<script>` inside is escaped. An element that starts to matter by its name
belongs in `HtmlHelpers::isBoundToName()`.

In a `<script>` that is not JavaScript (`html/raw/text`, `html/raw/html`) the end tag can be
composed even with the template itself (`</{$tag}>`) too, so `ElementNode` buffers the whole
content and passes it through `HtmlHelpers::sanitizeDataBlock()`, which also breaks a `<script`
inside `<!--`: the browser would ignore the next `</script>` after it. JavaScript is not buffered,
`escapeJs` leaves neither sequence in a value, and parts printed with `|noescape` are up to the
author.

The browser uses the first of duplicate attributes, while the content is escaped by the
`type` written directly in the tag, so `scriptTypePass()` refuses any other `type` in the
same `<script>`. One printed by `n:attr` is known only at runtime: the pass puts the name
into `NAttrNode::$usedNames` and `NAttrNode::attrs()` throws. Without a directly written
`type` the content is JavaScript, so `n:attr` and `{if}` may print any.

## Attribute content types

One table maps attribute names, or prefixes ending with `*`, to `js`, `css` or `html`.
Its default entries are the built-ins in `HtmlHelpers::AttributeContentTypes`
(`'on*' => js`, `'style' => css`, `'srcdoc' => html`); there are no other hard-coded
checks of these names. `Extension::getAttributeContentTypes()` adds entries (e.g.
`x-on:*`, Tippy's `data-tippy-content`), so a registered attribute behaves exactly
like its built-in counterpart. Only HTML templates use the table; the XML escaper
never reads it. No new states or convertors exist: the value becomes the attribute
subType, so `export()` yields the existing `html/attr/js|css|html`. The same double
escaping as `srcdoc` applies to `html` attributes.

- `Engine::getAttributeContentTypes()` starts from the built-ins, adds the extensions'
  entries (last registration wins), lowercases the keys and validates them.
  Overriding a built-in is an exception: rejected is a key a built-in entry already
  matches (`onfoo`, `style`, `on*`, `srcdoc*`) and a prefix that would match a
  built-in name (`o*`, `s*`, `*`). The table is part of the configuration
  signature, so extensions need not put it in `getCacheKey()`.
- `TemplateGenerator` seeds the `PrintContext` with an `Escaper` that carries the
  table; an `Escaper` created without one gets the built-ins. Clones inherit it.
- `HtmlHelpers::matchAttributeContentType` (exact name, then longest prefix) is the single
  matcher. It is used in three places:
  - `enterHtmlAttribute`, at compile time;
  - `classifyAttributeType($name, $contentTypes)`, called by `ExpressionAttributeNode`;
  - `NAttrNode::attrs()`, at runtime. The compiled call passes the table as
    `contentTypes: [...]`, but only when it differs from the built-ins, which are the
    parameter's default.

  A match wins over the bool/list/`data-`/`aria-` classification, so
  `data-tippy-content={$x}` is formatted as `srcdoc`, not JSON-encoded as `data`.

## How nodes obtain the context: the `PrintContext` escaper stack

At print time the current escaping context lives in a **stack of `Escaper`s inside
`PrintContext`** (seeded by its constructor). `%escape` in `format()` resolves
against the stack's top. The trap: **`getEscaper()` returns a *clone*** — mutating
it (calling `enter*`) does not change the ambient context. A node that needs to
switch context for its *nested* output must push/pop via
`beginEscape()`/`restoreEscape()` and mutate the escaper `beginEscape()` returns; a
statement that changes the context for its *siblings* (like `{contentType}` inside
`<script>`) must instead *replace* the stack top (`restoreEscape()` followed by
`beginEscape()`) — pushing without a matching pop would desynchronize the enclosing
element's `restoreEscape()` and leak the context past the element.

## Dynamic attributes bypass the state machine

A whole HTML attribute generated from an expression (`Html\ExpressionAttributeNode`)
is not escaped via `Escaper` at all. The node picks a
`Runtime\HtmlHelpers::format*Attribute` method at compile time — the attribute *type*
(`bool`/`tristate`/`valuedBool`/`list`/`data`/`aria`/`style`/`srcdoc`) comes from the attribute name via
`classifyAttributeType`, or is forced by an attribute modifier: `|toggle` anywhere in
the chain, `|json` only as the **last** modifier (`json` never comes from the
attribute name). Any non-HTML content type falls back to
`XmlHelpers::formatAttribute`. These formatters do their own escaping (`escapeAttr`,
JSON smart-quoting), so they are a **third place** the escaping contract lives —
audit them alongside the two layers above.

The categories are not interchangeable, because HTML resolves an *invalid* value
differently per attribute. `tristate` renders a bool as the `true`/`false` keyword,
but `valuedBool` must not: `hidden="false"` maps to the hidden state, so `false` there
has to drop the attribute instead. For the same reason `formatValuedBoolAttribute`
tests falsiness **before** treating the value as a keyword — narrowing that to
`is_string($value)` looks tidier but renders `hidden="0"` for a `'0'` coming from a
database, and the element silently disappears.

URL attributes are checked in three places. The `checkUrls` pass appends
`|checkUrl` to an `ExpressionAttributeNode`, whose name is known at compile time. In a value
composed of several parts (`href="{$url}#x"`, an `AttributeNode`) it appends the filter to
every print that can still form the scheme, i.e. up to the first literal with a character
a scheme cannot contain; a literal inside a `{tag}` does not count, as it may not be
printed. Checking each part suffices, because the part that brings the colon is refused
unless it starts with an allowed scheme or is the scheme alone (`https://` in `{$proto}{$host}`).
The price is that a path like `a:b` in `{$base}{$path}` or a host with a port in
`{$proto}{$host}` is refused too. Checking the composed value instead would lose
`|nocheck` and `|dataStream` of the single parts.

Content from elsewhere (`{include}`, `{sandbox}`, `{embed}`, a block overridden by a child
template) is checked by its conversion into the context `html/attr/url`, so a tag that
converts its content by `Escaper::export()` needs nothing special. The context lasts only
while the scheme can be formed: `FragmentNode` leaves it behind a text that ends the scheme.
It has to be the fragment and not `TextNode`, because a text inside `{if}` may not be printed
and must not affect what follows `{/if}`. A block printed in its own place is not converted,
so a scheme its author wrote in it stays. `|nocheck` makes the pass print the tag in the
context of an ordinary attribute. The conversion calls `checkUrl()` directly, a registered
filter of that name does not affect it. Not covered are a colon written in the template right
after a print (`{$scheme}:…`) and tags that only escape a value (`%escape`).

Names in `n:attr` come at runtime, so `NAttrNode::formatHtmlAttribute()` calls `checkUrl()`
itself, and the compiled call carries the element name (`tag: 'a'`), because `data` is
a URL only in `<object>`. `n:attr` has no counterpart of `|nocheck`. `checkUrl()` checks
only a string or `Stringable` and returns any other value unchanged for the formatter to
decide about, which is why both forms treat it alike.

## `ContentType` and contextual filters

`ContentType` is **not a PHP enum** — it is a `final class` of string constants
(`Html='html'`, `Text='text'`, `JavaScript`, `Css`, `Xml`, `ICal`). A **contextual
filter** takes a `FilterInfo` first parameter (a strict, non-nullable typehint — that
is how `FilterExecutor` detects it) and may set `$info->contentType`; that is how a
filter declares "my output is already HTML" (which disables further auto-escaping)
or asserts what input type it accepts (`FilterInfo::validate`). Filters applied to a
`{block}` should be contextual so the block's content type flows through them — but
the enforcement is **runtime, not compile time**: a classic filter is accepted when
the incoming content type is `text`, and throws only otherwise.
