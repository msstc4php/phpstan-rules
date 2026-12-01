# Custom Rules — deep dive

## PresentationCannotCallDomainMutatorsRule

**Source:** `src/Rules/PresentationCannotCallDomainMutatorsRule.php`
**Node type:** `PhpParser\Node\Expr\MethodCall`
**Identifier:** `msstc4php.presentationCannotCallDomainMutators`

### Intent

Forbids `Presentation/` and `ApiPlatform/` code from invoking
state-changing methods on `Domain/Entity/` and `Domain/Document/` classes.

The `Presentation → Domain` dependency edge is *intentionally allowed* in
the skeleton-bundle deptrac config — controllers and templates legitimately
read entity state (`$order->getStatus()`). But a rich domain entity also
exposes mutators (`$order->place()`, `$order->cancel()`), and those must
only be invoked through an Application use-case. deptrac sees both as the
same dependency edge; this rule distinguishes them by **method name shape**.

### Detection algorithm

For every `$expr->method()` call in the analysed codebase:

1. **Caller check** — the enclosing class's FQN must contain
   `\Presentation\` or `\ApiPlatform\` (FQN is wrapped in backslashes
   first, so `App\MyPresentation\X` does not match). Code outside those
   layers → rule silent.
2. **Method-name check** — dynamic method names
   (`$entity->{$name}()`) are skipped (not an `Identifier` node). Names
   matching the allowed regex → rule silent.
3. **Target check** — the receiver expression's resolved type is asked
   for its object class names; if **any** of them contains
   `\Domain\Entity\` or `\Domain\Document\` → error.

### Allowed method-name shapes

```
/^(get|is|has|set)([A-Z_].*)?$|^__(toString|get)$/
```

| Name | Allowed? | Why |
|------|----------|-----|
| `getStatus`, `get` | ✅ | canonical getter; bare prefix also passes |
| `isPlaced`, `hasItems` | ✅ | boolean accessors |
| `setStatus` | ✅ | canonical setter — allowed by design (see Rationale below) |
| `set_internal` | ✅ | `_` counts as the upper-case suffix class |
| `__toString`, `__get` | ✅ | read-only magic |
| `setup` | ❌ | lowercase suffix — looks like `set…` but is a mutator |
| `getsby` | ❌ | same trap for `get…` |
| `place`, `cancel`, `withdraw` | ❌ | domain operations |
| `__set`, `__call`, `__invoke` | ❌ | can mutate state arbitrarily |

**Why are `set*` setters allowed?** The rule's job is to push *domain
operations* (transitions with invariants) into Application. Plain
anemic setters are a separate concern, handled by entity design
conventions (no setters on rich entities), not by this rule. If an
entity has no `setX()` methods, the allowance is moot.

### Examples

```php
// src/Presentation/Controller/OrderController.php
namespace App\Presentation\Controller;

use App\Domain\Entity\Order;

final class OrderController
{
    public function bad(Order $order): void
    {
        $order->place();   // ❌ msstc4php.presentationCannotCallDomainMutators
        $order->cancel();  // ❌
        $order->setup();   // ❌ — "set" + lowercase is NOT a setter
    }

    public function good(Order $order): string
    {
        $order->isPlaced();          // ✅ is*
        $order->setStatus('placed'); // ✅ set* (canonical setter shape)
        return $order->getStatus();  // ✅ get*
    }
}
```

```php
// src/Application/UseCase/PlaceOrder/Action.php — rule silent here:
// Application IS the layer that drives domain state changes.
$order->place(); // ✅
```

Value objects (`Domain\ValueObject\`) and domain services are deliberately
**not** targets — `$money->add($other)` from Presentation is fine (VOs are
immutable; "mutator" has no meaning for them).

### Error message

```
Presentation layer must not call domain mutator "App\Domain\Entity\Order::place()".
Only getter-/setter-like methods (get*, is*, has*, set*) are allowed;
route state changes through an Application use-case.
```

### Limitations and known evasion paths

These are **documented, accepted gaps** — the rule is a guard-rail, not a
security boundary:

| Gap | Example | Status |
|-----|---------|--------|
| Nullsafe calls not checked | `$order?->place()` | not covered — only `Expr\MethodCall` is analysed; `NullsafeMethodCall` is a distinct node type |
| Static calls not checked | `Order::create()` | not covered (named constructors from Presentation are arguably legitimate anyway) |
| Direct property writes not checked | `$order->status = 'x'` | rely on `public private(set)` / property hooks (PHP 8.4) to block at language level |
| Prefix-named mutators pass | `getOrCreate()`, `setAside()` | inherent to name-shape detection; entity naming conventions are the real fix |
| Dynamic method names pass | `$order->{$method}()` | name not statically resolvable |
| Calls via intermediate variable of non-Domain declared type | `$thing` typed as interface outside `Domain\Entity\` | rule checks the *resolved* type's class names; pure-interface types outside the target namespaces pass |

Closing the nullsafe gap is a candidate **minor**-release improvement
(additive: more code flagged). Tightening the regex would also be minor,
per the versioning policy (stricter default = minor).

### Consumer-side suppression

Targeted, identifier-pinned ignore in the consumer's PHPStan config:

```neon
parameters:
    ignoreErrors:
        -
            identifier: msstc4php.presentationCannotCallDomainMutators
            path: src/Presentation/Legacy/OldController.php
```

Prefer path-scoped ignores over global ones; prefer fixing the call (move
it into a use-case) over ignoring.
