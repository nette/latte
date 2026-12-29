# Sandbox & the pass pipeline

## The sandbox pass

`Policy` is a five-method interface (`isTagAllowed`/`isFilterAllowed`/
`isFunctionAllowed`/`isMethodAllowed`/`isPropertyAllowed`). The `SandboxExtension`
registers a pass **only when a policy is set**, ordered `before: '*'` (before every
other pass), that traverses the AST in the **`leave`** phase and:

- statically forbids `$this`, the superglobals (`$_GET`, `$_SESSION`, …) and
  variable-variables, `|noescape`, and `new`;
- statically checks function and filter names against the policy — but even
  *allowed* functions and filters get their arguments rewritten through a runtime
  guard (`args()`, `functionArgs()`, `filterArgs()`, see Callbacks);
- **replaces** property/method fetches and calls with `Sandbox\Nodes\*` wrappers that
  emit a **runtime** `RuntimeChecker` call (`method`/`prop`/`call`; a partial
  application, first-class callable syntax included, emits `closure()` and applies
  the placeholders to the closure it returns) — so method/property access is enforced at
  render time, not compile time;
- rewrites the pipe `$a |> $b`, which calls any callable, to a runtime `pipe()`;
- refuses `(array)` of an object at runtime (`castToArray`);
- checks what `{foreach}` and `...` iterate (`iterable`, see Iterating and counting);
- turns a property name in `by`/`byKey` of `|sort` and `|group`, which would be read inside
  the filter, unseen, into a closure that reads the property through `prop()`
  (`filterArgs()`). `RuntimeChecker::FilterPropertyParams` is the one place that knows
  these filters.

The pass can guard only what is a node, and only by replacing it. `getIterator()` of
every node must therefore yield each child **by reference to its slot**: a child that is
not yielded, yielded by value (a `readonly` property is, silently) or kept as a copy in
another node is printed as the parser left it, unchecked. `tests/common/Node.getIterator.phpt`
verifies it for every node class.

`method()` and `prop()` only check and return the receiver; the access itself stays a
native `->` or `?->`, so null handling and errors are PHP's own. Two traps follow.
A dynamic name is evaluated once into a temporary by `SandboxExtension::printCheckedMember()`:
PHP reads the name of a write only after the right-hand side, so a second evaluation
would check one name and write another. The name of a property is also converted to
string there, once: `prop()` checks the string, and a `Stringable` name converted again
for the access could name another property. And PHP ends nullsafe short-circuiting at the
argument of the check, so every link after a `?->` is printed as `?->` too.

## Callbacks

**The type of the parameter decides.** An argument for a parameter whose type contains
`callable` is checked like a call written in the template, whoever is called: a PHP or a
registered function, a filter, a method, a closure. Any other argument is data, so
`implode(',', ['a', 'b'])` is not mistaken for a method call. In a union type only a value
that really is callable is checked.

- **A callback is passed on as a `Closure`**, and when it takes a callback itself, the
  closure checks its arguments. Otherwise a forbidden name would get through inside data:
  `array_map('array_map', ['exec'], …)`. So `closure()` is emitted for `array_map(...)` too.
- **A name in a string means the same as in the template**: a registered function takes
  precedence over the PHP one (`resolveCallable()`), whatever case the name is written in. A
  `Stringable` is converted before the check, PHP would do it after. A function taking the `Template` is not
  callable by a string, only as `name(...)`.
- **A filter that would call the filtered value** is refused, no argument carries that
  value (`checkFilter()`, for a filter from a loader at runtime).
- PHP functions that have no place in a template and hide the callback in an untyped
  parameter or an array, or only pass a call on (`filter_var`, `array_udiff`,
  `call_user_func`, …), are refused even when the policy allows them:
  `RuntimeChecker::ForbiddenFunctions`, checked at compile time and for a name in a string
  at runtime. A registered function of such a name works.

## Checks placed when printing

Two things the pass cannot guard, because they are not nodes: code a tag generates by
itself, and the escaping context, which is known only when printing.

Generated code calls methods only on its own `$ʟ_` variables, which a template cannot
set (see `compilation.md`). So `{first}`, `{last}`, `{sep}`, `{skipIf}`, `{iterateWhile}`
and `{else}` of `{foreach}` call `$ʟ_it`, never `$iterator`, an ordinary variable a
template can overwrite with a host object. Where generated code handles a value of the
template, the pass replaces the node by a `Sandbox\Nodes` variant that emits the runtime
check itself; a third-party tag that needs one registers its own pass when
`Engine::getPolicy(effective: true)` returns a policy, as `SandboxExtension` does:

- **`json()`**: `json_encode()` reads every public property of an object and calls
  `jsonSerialize()`. Where a value is encoded to JSON, each property must be allowed by the
  policy and a `JsonSerializable` must be allowed `jsonSerialize()`, recursively through
  arrays, property values and what `jsonSerialize()` returns. The checker calls it itself
  and returns the checked structure, objects as `stdClass`, which encodes to the same JSON.
  The properties are those JSON reads, from the `(array)` cast (the storage of
  `ArrayObject` counts). HTML printed in JavaScript as a string
  (`jsLiteral()`) and enums pass unchanged. The check wraps the value after its filters, the one that is encoded:
  `Nodes\ModifierNode` where `Escaper::encodesJson()`, `Nodes\ExpressionAttributeNode` for
  the `data` and `json` formatters, and `Nodes\NAttrArgumentsNode` for the `data-*` names
  of `n:attr`, known only at runtime (`attrs()`). A `data-*` attribute encodes only an
  array or `stdClass`, which `dataAttribute()` follows.

`Essential\CachingIterator` defines `__call` for the same reason the policy exists:
SPL would otherwise forward an unknown method called on `$iterator` to the inner
iterator, past a policy that allows all methods of `CachingIterator`.

An element access (`$obj['key']`) is checked as the method PHP calls for it: reading,
`isset()`, `empty()` and `??` need `offsetGet`, writing needs `offsetSet`, `+=`, `++` and a
reference need both. A nested write (`$obj['a']['b'] = 1`) only reads from `$obj` and is
checked as a write on what it returns. When that is an array returned by reference, as
`ArrayObject` does, the content of `$obj` changes with `offsetGet` alone; PHP does not call
`offsetSet()` there either.
`accessVisitor()` marks the mode before the children are visited, any other element is read.
Destructuring reads elements too, so `Nodes\ListNode` takes nested lists out to variables,
assigning item by item to keep the order of PHP. A
list as the target of a loop is printed as a variable and destructured by the statement of
`ListNode::printAfterAssign()`, which `{foreach}` and `{iterateWhile}` put behind the assignment.

The trap is **the order of evaluation**: a write is checked on a reference to the variable,
and `$v['x'] = ($v = $obj)` would replace the checked array with an object. The indexes and the
assigned value are therefore printed as extra arguments of the innermost `offsetRef()`,
evaluated before it checks and before any missing element is created, as PHP does it. `??=`
evaluates its right side only when needed, so it reads first and then writes, with a check each.

Constants go through the duck-typed `isConstantAllowed()`, with a `null` class for global
ones: at compile time when both the class and the name are written in the template,
otherwise at runtime (`constant()`). `Foo::class` and `__LINE__` reveal nothing and are not
checked, enum cases are class constants. Under a policy without the method all constants
stay readable and a deprecation is triggered. A tag must not evaluate a constant while it is
being parsed (`toValue(constants: true)`), the sandbox pass comes too late for that.

Tags, filters, functions and constants are checked at compile time, so the template cache must
tell policies apart: `SandboxExtension::getCacheKey()` uses the duck-typed
`getCacheSignature()` and triggers a deprecation for a policy without it. The key also holds
the types of the filtered values, because they decide whether `filterValue()` is printed.

Tags are gated separately (`isTagAllowed` in the parser), and the runtime checker is
exposed as the `sandbox` provider at `beforeRender`.

## Iterating and counting

An object is iterated only when the policy allows its `getIterator()`, or `current()` of an
`Iterator`, which has no such method, and counted only when it allows `count()`. Otherwise
`{foreach $row}` would reveal what `$row->password` refuses. Unlike the conversion to string,
this can be guarded completely, because PHP iterates objects only by:

- `foreach`, in a template only `ForeachNode` (by reference through `iterableByRef()`, which
  keeps the reference);
- `...`, always an `ArgumentNode` or `ArrayItemNode` with `unpack`;
- `yield from`, which a template cannot write;
- a function, filter or method, recognized like a callback by the type of the parameter:
  `iterable`, `Traversable`, `Iterator`, `IteratorAggregate` or `Countable`
  (`RuntimeChecker::checkReading()`). When the type offers both counting and iterating, as
  in `|length`, counting is enough.

The filtered value is not among the arguments, so `Nodes\FilterNode` passes it through
`filterValue()`. **A new filter or function that iterates its parameter must have one of
those types**, `mixed` would open the hole again; so would a new tag that iterates a value
without `iterable()`.

A `Generator` passes, it has nothing but the items, and so does `AuxiliaryIterator`, the
result of a filter whose source has been checked. `stdClass` is iterated like an array and
needs all its public properties allowed. Other objects cannot be iterated at all.

## The known gap: implicit `__toString` coercion

The sandbox blocks an explicit `{$obj->__toString()}`, but **implicit
object-to-string coercion is not guarded** — `{$obj}`, concatenation, interpolation, a
`(string)` cast, filters, and loose comparison all run `__toString()` even when the
method is not allowed. There is no branch for it in the sandbox visitor and no
`__toString` handling in `RuntimeChecker`. This is a **deliberate, documented** hole
(see the public `sandbox-tostring-coercion` decision): a partial compile-time fix
would break legitimate uses (printing a value object) while an attacker just switches
to a filter, and the surface shifts with `Feature::StrictTypes`. The protection is
the host rule "do not expose a dangerous `__toString`", not code. Do not "fix" this by
blanket-wrapping coerced operands.

## Other boundaries of the sandbox

Like `__toString`, these are outside the policy by design and documented in the manual;
the protection is what the host passes to the template and what its policy allows:

- **An object in a parameter without the type `iterable`, `Traversable` or `Countable` may be
  iterated or counted** by the function, filter or method of the host, the same as with
  callbacks below. A parameter of the type of a particular class is not checked either.
- **A callback in a parameter without the type `callable` is not checked.** It cannot be told
  from data, so a function, filter or method of the host that takes it that way (no type,
  `mixed`, inside an array) calls whatever the template names. The host adds the type or
  does not allow it. `createSafePolicy()` allows no function or filter taking a callback
  (`|filter`, `|map`, `|group`; `|sort` accepts only a `Closure`). Keep it that way when
  adding filters or functions to it.
- **Every `Closure` passes `checkCallable()`.** A template cannot create one from a
  forbidden callable (first-class callables go through `closure()`, `|>` through
  `pipe()`), so a `Closure` it holds was handed over by the host and is treated as a
  granted capability.
- **A filter or function that reads the state of an object by itself is not checked.**
  `|query` and `|escapeJs` serialize an object with all its public properties,
  `|column` and the function `group()` read a property by its name. `createSafePolicy()`
  allows none of them; only `|sort` and the filter `|group` are guarded, through
  `filterArgs()`. Keep it that way when adding filters or functions to it.

## Extension & pass ordering

`Extension::order($subject, before:, after:)` returns a marker `{subject, before,
after}`. The two collections order differently:

- **Passes are topologically sorted** (`Helpers::sortBeforeAfter`, Kahn) across all
  extensions, with `'*'` meaning "relative to all others" — this is what lets the
  sandbox run `before: '*'`.
- **Tags are last-registered-wins.** `TemplateParser::addTags` simply overwrites the
  entry for a tag name, so if two extensions define the same tag, the later-registered
  extension's tag takes effect — a common surprise; `before`/`after` never decides
  which registration wins. For `{tag}` parsers the markers are dropped entirely; for
  **n:attributes** they are honored, but only to sort the order in which one
  element's attributes are processed (`completeAttrParsers`).
