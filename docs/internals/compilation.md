# Compilation pipeline

Source → `TemplateLexer` → `TemplateParser`(+`TemplateParserHtml`, `TagParser`) →
AST → passes → `TemplateGenerator` → PHP class. In-tag content is tokenized by a
separate `TagLexer`, and `TagParser` is a generated LALR parser driven by
`TagParserData` — do not look for a hand-written recursive-descent expression
parser.

## The lexer is a state machine the *parser* drives

`TemplateLexer` is a stack of states, each a `state<Name>()` method with a single
PCRE; `states[0]` is current and dispatch is by dynamic method name. **The lexer does
not switch state by content — the parser does**, via `setState`/`pushState`/
`popState` (mostly in `TemplateParserHtml`: opening a tag → `StateHtmlTag`, a quoted
attribute → `StateHtmlQuotedValue`, a comment → `StateHtmlComment`).

Two facts worth pinning down:

- **Raw-text at the lexer level is only `script` and `style`** (`ElementNode::isRawText`
  = HTML content type and `script`/`style`). `textarea`/`pre` are **not** lexer
  raw-text — they only matter to the runtime whitespace minifier. Do not write
  "script/style/textarea" for the lexer.
- **UTF-8 is assumed and enforced — but only in `TemplateLexer`.** Its tokenizing
  PCREs carry the `u` modifier, and `normalize()` strips the BOM, converts `\r\n` to
  `\n`, and throws on invalid UTF-8 or a control character. `TagLexer` (the
  PHP-expression tokenizer) is **deliberately byte-oriented** (`[\x80-\xff]` label
  classes, no `u` anywhere) — safe because `normalize()` has already validated the
  input; do not "fix" it by adding `u`.

## Code generation: `PrintContext::format`

`format()` assembles PHP from placeholders: `%node` (calls the node's `print()`,
parenthesizing sub-assignment-precedence operators), `%dump` (export a value),
`%raw` (verbatim string), `%args` (an `ArrayNode` as call arguments), `%line`
(a `/* pos X:Y */` comment, by which an error on that line of the generated code
is reported at the tag in the template), and `%escape(...)`/`%modify(...)`/`%modifyContent(...)`.
Positional references (`%0.node`, `%2.raw`) select arguments by index; note `%escape`
is special-cased to always mean `%0.escape`. A trailing `?` (`%node?`) drops the
argument *together with its adjacent comma or plus* when it prints as `''`/`[]`/
`null` — useful in call-argument lists.

Temporary PHP variables use the **`$ʟ_` prefix** (a Unicode char users won't collide
with), and `generateId()` returns a per-`PrintContext` counter for unique names when
tags nest. The sandbox relies on a template never setting them:
`forbiddenVariablesPass` refuses such a variable, and
`PrintContext::ensureArguments()` such a key among the arguments passed to another
template or block, which end up in `extract()` (an unpacked or computed key is checked
at runtime). A tag passing arguments of the template on must print them through it.
Parameters given to `Engine::render*()` are not refused but silently dropped, `this`
included (`Helpers::resolveParams()`), because their names may come from a URL. The check
cannot move to `Engine::createTemplate()`: related templates go through it too and get
`get_defined_vars()` with the internal variables. Numeric names are dropped as well, because
`{parameters}` looks for a value by position first, so `?0=x` would win over a parameter
passed by name. Only when a single block is rendered do they stay, as its positional
arguments; an application must not pass parameters of a URL there.

## Printed code never returns to the mask

`PrintContext::format()` expands placeholders in the mask only. Code printed from the
template (filters of `%modify`, the value of `%escape`) holds strings of its author, so it
is kept among the arguments and inserted last; searched again, `'%1.node'` in a string
would turn into the code of another expression and break out of its quotes. For the same
reason a node must not put printed code into the mask itself, `%raw` is for that.

## A name is printed only through a check

The lexer gives an unquoted string like `foo-bar` or `foo.bar` the same token as a name, so
`null.include['x']` or `$obj->/**/counter.system(1)` reaches the AST with a "name" that PHP
reads as an expression. Names therefore go to PHP code only through
`PrintContext::checkName()` (`IdentifierNode::print()`, `NameNode::print()` and
`objectProperty()` use it), never by casting the node to string; as a quoted string, i.e.
by `memberAsString()` or as an array key, they are harmless.

## `getIterator()` must yield references — a hard invariant

`Node::&getIterator(): \Generator` declares the **reference return in the abstract
signature**, so every node must `yield` its children by reference. `NodeTraverser`
relies on it:

```php
foreach ($node as &$subnode) {
    $subnode = $this->traverseNode($subnode);
}
```

The write-back replaces or removes a child *only* because the child was yielded by
reference. **A node that yields by value makes every replace/remove pass silently a
no-op on its children** — including the sandbox pass. This is the single easiest way
to introduce a security-relevant hole while writing a custom tag.

PHP yields a `readonly` property holding a node by value, silently, even one of another
object (`Block::$name`), so a child must not live in one. A node that refers to another
node (`IterateWhileNode` to its `ForeachNode`) does not yield it and reads its children
only when printing; a copy taken at parse time would print what the passes never saw.
`tests/common/Node.getIterator.phpt` checks every node class, given a template using it.

## `AuxiliaryNode` hides generated code from passes

`AuxiliaryNode` (area and expression variants) carries a **closure** as its
`print`, whose body is opaque to compiler passes — passes cannot see or rewrite the
PHP it emits. Its input nodes are passed **separately** and *are* traversable via
`&getIterator`. The sandbox itself uses this to wrap already-checked call arguments
so the generated calling code is not re-visited by its own pass. The trap: anything
you build inside an `AuxiliaryNode` closure is invisible to security passes, so route
any user expression through the separate `$nodes` list, never bake it into the
closure body.

## Grammar limitation: `{include expr (args)}`

Because Latte expressions are full PHP expressions, `{include $name (args)}` parses
`$name (args)` as a plain **invocation**, gluing the arguments into the expression so
the include's own parameters vanish. This is not a bug but a direct consequence of
the grammar; the comma before include parameters is optional, so the rule is: when
the template name is an expression, **always** separate parameters with a comma
(`{include $name, arg: 1}`). For new tags,
`TagParser::consumeCommaBeforeArguments()` is the canonical way to require (or
soft-deprecate the absence of) that comma — but note it cannot *prevent* the gluing:
the expression parser eats `(args)` before the comma check ever runs, so the method
only bites when arguments survive the expression.

## Feature flags act at three different stages

The `Feature` enum (`StrictTypes` — on by default, `StrictParsing`,
`MigrationWarnings`, `ScopedLoopVariables`, `Dedent`, toggled via
`Engine::setFeature`) is the one channel for opt-in behavior changes, but each flag
hooks into a *different* stage:

- **parse time** — `Engine` copies `StrictParsing`/`Dedent` onto the parser
  (`$parser->strict`, `$parser->dedent`).
- **pass time** — `ScopedLoopVariables` also decides whether `CoreExtension` skips
  the `overwrittenVariables` pass, so it acts at *two* stages.
- **print time** — nodes ask `PrintContext::hasFeature()`; this is where
  `MigrationWarnings` is consulted and where `ForeachNode` checks
  `ScopedLoopVariables`; the flags travel into `PrintContext` as a constructor
  argument.
- **class generation** — `StrictTypes` is consumed by `generateCode()` (emits
  `declare(strict_types=1)`).

Every flag is part of the configuration signature (below), so toggling one
automatically compiles into a different cache file — no manual invalidation needed.

## The compiled-template cache: two signatures with different jobs

`Runtime/Cache.php` + `Engine` implement caching with **two separate signatures**;
confusing them is the main trap:

- The **configuration hash** (`Engine::generateConfigurationSignature`: Latte version,
  contentType, features, syntax, and each extension's `getCacheKey`) is baked into the
  template **class name and cache file path**. Different configurations therefore coexist
  as different files, and an upgrade of Latte never runs code compiled by the previous
  version, even with `autoRefresh` off. **An extension that changes generated code must
  reflect that in `getCacheKey`**, or a stale cache silently survives the configuration change.
- The **refresh signature** (`Cache::generateRefreshSignature`: the template's
  *source content* and the mtimes of extension class files) is checked
  only when `autoRefresh` is on — and it is stored **inside the `.lock` file**, which
  is a data carrier, not just a lock.

Atomicity is platform-split (documented in the source): on Linux the cache file may
be included *without* a shared lock — but only when `autoRefresh` is off (with the
default `autoRefresh = true`, the shared lock is acquired on Linux too, because the
signature lives in the `.lock` file) — so it must appear atomically via `rename()`
of a `.tmp` file; on Windows a file cannot be renamed over while open, so the lock
is always acquired there. After writing, `opcache_invalidate` is called. With no
cache directory set, the compiled code runs through `eval` on every request instead.
