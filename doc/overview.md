# Overview

## What this package is

`msstc4php/phpstan-rules` is a **PHPStan extension** (`composer.json`
`"type": "phpstan-extension"`). It contains no application runtime — its
only output is static-analysis configuration that activates inside a
*consumer* project's PHPStan run:

1. **Custom PHPStan rules** (`src/Rules/`) — architectural checks that
   neither PHPStan core nor `deptrac` can express.
2. **Curated defaults for `spaze/phpstan-disallowed-calls`**
   (`extension.neon` `parameters:`) — a shared deny-list of functions and
   classes with layer-aware `allowIn` exceptions.

The package is consumed as a `require-dev` dependency by Symfony bundles
that follow the skeleton-bundle layer layout. One package, many bundles —
the rules stay consistent across the whole bundle family and are upgraded
by a single `composer update`.

## The problem it solves

The skeleton-bundle family uses a hexagonal/DDD layer layout. Two classes
of architectural constraints need enforcement:

| Constraint class | Tool | Example |
|------------------|------|---------|
| "Layer A must not *depend on* layer B" | `deptrac` (consumer-side) | `Domain` must not import `Infrastructure` |
| "Layer A may *see* B but must not *do X with it*" | **this package** | `Presentation` may read a `Domain` entity but must not call its mutators |
| "Nobody anywhere calls function/class Y (except layer Z)" | **this package** (disallowed-calls defaults) | `var_dump()` nowhere; `EntityManagerInterface` only in `Infrastructure` |

`deptrac` works on the dependency graph — it cannot distinguish *reading*
an entity from *mutating* it, and it has no concept of "forbidden function".
This package fills exactly that gap.

## How it activates in a consumer

```
consumer project
└── composer require --dev msstc4php/phpstan-rules
        │
        ├── pulls phpstan/phpstan          (^2.1)
        ├── pulls spaze/phpstan-disallowed-calls (^4.0)   ← transitive, do not list directly
        │
        └── consumer's phpstan/extension-installer reads
            composer.json "extra.phpstan.includes" of every
            installed phpstan-extension package
                │
                └── auto-includes this package's extension.neon
                        ├── services:   registers custom rules (tag phpstan.rules.rule)
                        └── parameters: merges disallowedFunctionCalls / disallowedClasses
```

No consumer-side configuration is needed for the defaults to apply. The
consumer's own `phpstan.neon` / `phpstan-ci.neon` can *override* individual
entries (last definition wins — see [use-cases.md](use-cases.md)).

> Note: `phpstan/extension-installer` is listed in this repo's `require-dev`
> for self-testing only. The *consumer* must have it installed (skeleton-bundle
> projects do) — otherwise the consumer must include
> `vendor/msstc4php/phpstan-rules/extension.neon` manually.

## Core concepts

### Layer layout (the assumed contract)

All `allowIn` globs and namespace checks in this package encode the
skeleton-bundle layer names:

| Layer | Path | Role in hexagon |
|-------|------|-----------------|
| `Domain` | `src/Domain/**` | Entities, documents, value objects, repository interfaces — the model |
| `DomainService` | `src/DomainService/**` | Stateless domain operations spanning multiple aggregates |
| `Application` | `src/Application/**` | Use cases; the only layer allowed to drive domain state changes |
| `Infrastructure` | `src/Infrastructure/**` | Driven adapters: Doctrine, HTTP clients, message brokers |
| `Presentation` | `src/Presentation/**` | Driving adapters: controllers, CLI commands, Twig |
| `ApiPlatform` | `src/ApiPlatform/**` | API Platform state providers/processors — treated like Presentation |
| `Framework` | `src/Framework/**` | Symfony glue (kernel events, listeners) |
| `DependencyInjection` | `src/DependencyInjection/**` | Bundle extension/configuration classes |

A consumer that deviates from this layout must override `allowIn`
selectively in its own PHPStan config — the package's defaults are not
configurable per-consumer beyond that override mechanism.

### Layer detection strategy

Custom rules detect layers by **namespace fragment**, not by file path:
a class belongs to `Presentation` if its FQN contains `\Presentation\`.
The fragment check wraps the FQN in backslashes (`\FQN\`) before matching,
so `App\MyPresentation\Foo` does **not** match `\Presentation\`.
The disallowed-calls defaults, by contrast, scope via **file-path globs**
(`allowIn: ['src/Infrastructure/**']`) because that is what
`spaze/phpstan-disallowed-calls` supports.

### Error identifiers

Every custom rule emits a stable error identifier in the form
`msstc4php.<camelCaseRuleName>`, e.g.
`msstc4php.presentationCannotCallDomainMutators`. Consumers can target it
in `ignoreErrors` with `identifier:` — the identifier is part of the
public contract and only changes with a major version bump.

## Versioning policy (summary)

Semver, interpreted for a static-analysis package:

| Change | Bump |
|--------|------|
| Fix that does not produce new errors in consumers | patch |
| New rule, new disallowed entry, stricter default | **minor** (consumers may see new CI failures — by design) |
| Removed rule, renamed identifier, changed `extension.neon` shape | **major** |

Patch releases never tighten existing rules. See
[deployment.md](deployment.md) for the full release procedure.
