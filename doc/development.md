# Development Guide

How to work on this package itself (not on a consumer project).

## Repository layout

```
phpstan-rules/
├── composer.json            # type: phpstan-extension; extra.phpstan.includes → extension.neon
├── extension.neon           # THE deliverable: rule registrations + disallowed defaults
├── phpstan.dist.neon        # internal self-analysis config (level 9) — consumers never use it
├── phpunit.xml.dist         # internal test config
├── README.md                # consumer-facing quick start
├── doc/                     # this documentation
├── src/
│   └── Rules/               # custom rule classes (MSSTC4PHP\PHPStanRules\Rules\)
└── tests/
    └── unit/
        └── Rules/
            ├── *RuleTest.php       # one RuleTestCase per rule
            └── Fixture/            # analysed-but-excluded fixture files
```

## Environment & commands

Requirements: PHP ≥ 8.2 (`phpVersion` 80200–80499 in self-analysis).

```bash
composer install
vendor/bin/phpunit                              # unit tests
vendor/bin/phpstan analyse --memory-limit=512M  # self-analysis, level 9
```

There are no composer scripts and no CI in this repo (yet). PHP-CS-Fixer
is installed as a dev dependency but **no config is wired up** — do not
assume a `cs-fix` step exists.

## Code conventions

- `declare(strict_types=1);` in every PHP file.
- `#[\Override]` on every method overriding a parent/interface method.
- PSR-12 otherwise.
- Rule classes are `final`, stateless, dependency-free.
- Comments are minimal and English-only; document *why*, not *what*.

## Adding a new rule — the 4-step procedure

All four steps land in the **same change**. (A project skill
`add-phpstan-rule` automates the scaffolding.)

### Step 1 — Rule class

`src/Rules/<Name>Rule.php`, namespace `MSSTC4PHP\PHPStanRules\Rules`:

```php
/**
 * One-paragraph intent + rationale. Document known limitations explicitly
 * (uncovered node types, evasion paths) — they are part of the contract.
 *
 * @implements Rule<MethodCall>
 */
final class MyNewRule implements Rule
{
    #[\Override]
    public function getNodeType(): string { /* node class FQN */ }

    #[\Override]
    public function processNode(Node $node, Scope $scope): array
    {
        // Build errors via RuleErrorBuilder; ALWAYS set a stable identifier:
        // ->identifier('msstc4php.myNewRule')
    }
}
```

Layer detection: follow the existing strategy — namespace-fragment check
(`\<Layer>\`), wrapping the FQN in backslashes before `str_contains` (see
`PresentationCannotCallDomainMutatorsRule::namespaceMatches()`). The
wrapping prevents `App\MyPresentation\…` from matching `\Presentation\`.

### Step 2 — Fixture

`tests/unit/Rules/Fixture/<rule_snake_case>.php` — a **single file with
multiple `namespace { ... }` blocks** simulating cross-layer code:

```php
<?php

declare(strict_types=1);

namespace ...\Fixture\Domain\Entity { /* target classes */ }
namespace ...\Fixture\Application\Service { /* allowed-caller cases */ }
namespace ...\Fixture\Presentation\Controller { /* violating + allowed cases */ }
```

Include **both** violating and allowed cases, with inline comments marking
which is which and why. Cover the tricky shapes (e.g. `setup()` vs
`setStatus()` for prefix-based regexes).

Fixture files are *analysed by the rule under test* but **excluded from
self-analysis** (`phpstan.dist.neon` `excludePaths: tests/unit/Rules/Fixture/*`)
because they intentionally violate rules. Never add fixture paths to the
main analysis.

### Step 3 — Test

`tests/unit/Rules/<Name>RuleTest.php` extending
`PHPStan\Testing\RuleTestCase` — **not** `PHPUnit\Framework\TestCase`:

```php
/**
 * @extends RuleTestCase<MyNewRule>
 */
final class MyNewRuleTest extends RuleTestCase
{
    #[\Override]
    protected function getRule(): Rule
    {
        return new MyNewRule();
    }

    public function testX(): void
    {
        $this->analyse(
            [__DIR__ . '/Fixture/my_new_rule.php'],
            [
                ['<exact expected message>', 42], // message + fixture line number
            ],
        );
    }
}
```

Caveats:
- Expected errors are pinned to **fixture line numbers** — any edit above
  a violation shifts them. Keep violations grouped and stable.
- `RuleTestCase::analyse()` asserts the *complete* error list: allowed
  cases are verified implicitly by absence. Still, structure the fixture
  so every "must stay silent" branch (other layers, other targets,
  allowed names) is present in the file.

### Step 4 — Register in `extension.neon`

```neon
services:
    -
        class: MSSTC4PHP\PHPStanRules\Rules\MyNewRule
        tags:
            - phpstan.rules.rule
```

Without the tag, the consumer never runs the rule.

### Definition of done for a new rule

- [ ] All 4 artefacts in one change
- [ ] `vendor/bin/phpunit` green
- [ ] `vendor/bin/phpstan analyse --memory-limit=512M` clean (the rule
      class itself must pass level 9)
- [ ] Class docblock documents intent, rationale, and limitations
- [ ] `README.md` "What's inside" updated
- [ ] [rules.md](rules.md) deep-dive section added
- [ ] Minor version bump planned ([deployment.md](deployment.md))

## Adding a disallowed entry

Edit `extension.neon` directly. Mandatory per entry:

- `message:` — why forbidden + what to do instead (consumer-facing).
- `allowIn:` — where a legitimate exception exists, using skeleton-bundle
  paths; omit entirely when there is no legitimate layer.
- Place next to existing entries of the same rationale category.

Then update [disallowed-defaults.md](disallowed-defaults.md) and the
README list. Minor version bump.

## Testing notes

- The PHPUnit constraint is currently open-ended (`>=10.5`); local
  installs may resolve to newer majors. If a fresh `composer install`
  changes PHPUnit behaviour, that is constraint drift, not your change.
- `RuleTestCase` boots a real PHPStan container per test — the suite is
  slow per-test (~2 s) but tiny.
