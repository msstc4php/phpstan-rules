# Domain Model — the package's product entities

This package has no runtime domain in the business sense; its "product"
is static-analysis configuration. Still, it has a precise conceptual
model, and every entity below is part of the **public contract** that the
semver policy protects.

## Entity map

```mermaid
graph TD
    EXT[extension.neon] -->|services:| RULE[Custom Rule]
    EXT -->|parameters:| DFC[DisallowedFunctionCall entry]
    EXT -->|parameters:| DCL[DisallowedClass entry]
    RULE -->|emits| ERR[RuleError + identifier]
    RULE -->|detects layers via| NSF[Namespace Fragment]
    DFC -->|scoped by| AIG[allowIn glob]
    DCL -->|scoped by| AIG
    NSF -.->|encodes| LAYOUT[Skeleton-bundle layer layout]
    AIG -.->|encodes| LAYOUT
```

## 1. Custom Rule

A `final` class in `src/Rules/` under namespace
`MSSTC4PHP\PHPStanRules\Rules\`, implementing `PHPStan\Rules\Rule` with an
`@implements Rule<NodeType>` PHPDoc.

**Invariants (enforced by convention + review):**

- Registered in `extension.neon` under `services:` with tag
  `phpstan.rules.rule` — a rule class not registered there is dead code.
- Emits errors via `RuleErrorBuilder` with a stable
  `->identifier('msstc4php.<camelCaseRuleName>')`.
- Stateless: no constructor dependencies, no mutable properties. A rule is
  a pure function `(Node, Scope) → list<IdentifierRuleError>`.
- Layer detection is namespace-fragment-based (see below), never
  file-path-based, so the rule works regardless of where the consumer
  mounts its `src/`.

**Current inventory:**

| Rule | Node type | Identifier |
|------|-----------|------------|
| `PresentationCannotCallDomainMutatorsRule` | `Expr\MethodCall` | `msstc4php.presentationCannotCallDomainMutators` |

Full semantics: [rules.md](rules.md).

## 2. Disallowed entry

An item of `disallowedFunctionCalls` or `disallowedClasses` in
`extension.neon` `parameters:` — the configuration vocabulary of
`spaze/phpstan-disallowed-calls` v4.

**Shape of a function entry:**

```neon
-
    function: 'var_dump()'                      # exact function, () required
    message: 'debug noise; remove or use ...'   # what consumers see + remedy
    allowIn: ['tests/**']                       # path globs where allowed
```

**Shape of a class entry:**

```neon
-
    class: 'Doctrine\ORM\EntityManagerInterface'
    message: 'EntityManager is an Infrastructure concern; ...'
    allowIn:
        - 'src/Infrastructure/**'
        - 'tests/**'
```

**Invariants (mandated by this repo's CLAUDE.md):**

- `message` is **required** and must explain *why* the call is forbidden
  AND *what to use instead* — it is the only thing a consumer developer
  sees when the check fires.
- `allowIn` uses skeleton-bundle layer paths where an exception is
  legitimate; entries with no legitimate exception (e.g. `rand()`,
  `uniqid()`) carry no `allowIn` at all.
- New entries are grouped next to existing entries sharing the same
  rationale category.

**Rationale categories (current grouping in `extension.neon`):**

| Category | Entries |
|----------|---------|
| Debug noise | `var_dump`, `print_r`, `var_export`, `dump`, `dd` |
| Logging boundary | `error_log` |
| Hard exits | `exit`, `die` |
| Weak randomness | `rand`, `uniqid` |
| ORM/ODM leak | `EntityManagerInterface`, `EntityManager`, `DBAL\Connection`, `DocumentManager` |
| Driving-adapter leak | `HttpFoundation\Request`, both Symfony `Security` helpers |
| Service Locator | Symfony `ContainerInterface`, `Psr\Container\ContainerInterface` |

Full catalogue with per-entry rationale:
[disallowed-defaults.md](disallowed-defaults.md).

## 3. Layer / Namespace Fragment

The skeleton-bundle layer is the unit both detection mechanisms refer to:

| Mechanism | Representation | Used by |
|-----------|----------------|---------|
| Namespace fragment | `'\\Presentation\\'`, `'\\Domain\\Entity\\'` | custom rules (caller & target detection) |
| Path glob | `'src/Presentation/**'` | `allowIn` of disallowed entries |

The two are intentionally redundant encodings of the same layout. A
consumer that renames a layer breaks **both** and must override on both
axes (which, for custom rules, currently means ignoring by identifier —
rules expose no parameters).

## 4. RuleError + identifier

The error message format and the identifier are public API:

- **Message** — human-facing; wording may be refined in a minor release.
- **Identifier** (`msstc4php.*`) — machine-facing; consumers pin
  `ignoreErrors` to it. Renaming an identifier is a **major** change.

## 5. Operations on the model

The package supports exactly three "write operations", all performed by
maintainers in this repository (consumers never mutate the model — they
override locally):

| Operation | Procedure | Semver impact |
|-----------|-----------|---------------|
| Add a custom rule | 4-step procedure in [development.md](development.md) | minor |
| Add/tighten a disallowed entry | edit `extension.neon` following entry invariants | minor |
| Remove/rename a rule or entry, change identifier | — | major |

Consumer-side operations (read-only with local override):

| Operation | Where | Doc |
|-----------|-------|-----|
| Widen `allowIn` for one entry | consumer `phpstan-ci.neon`, redeclare entry | [use-cases.md](use-cases.md) |
| Ignore a rule finding | `ignoreErrors` with `identifier:` | [use-cases.md](use-cases.md) |
