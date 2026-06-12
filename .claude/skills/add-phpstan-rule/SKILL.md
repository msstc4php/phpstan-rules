---
name: add-phpstan-rule
description: Scaffold a new PHPStan rule for this extension — rule class under src/Rules/, multi-namespace fixture under tests/unit/Rules/Fixture/, RuleTestCase test under tests/unit/Rules/, and registration in extension.neon. Use when the user asks to "add a rule", "create a phpstan rule", or names a new rule class.
---

# Add a new PHPStan rule

Use this skill when the user wants a new custom rule in this extension. The rule, its fixture, its test, and its `extension.neon` registration must all land in the same change. Do not stop after writing only some of them.

## Inputs to collect

Ask the user only what you cannot infer:

1. **Rule class name** (e.g. `DomainEntitiesCannotDependOnInfrastructureRule`). Suffix MUST be `Rule`.
2. **What it forbids** — one sentence of intent. Use this verbatim in the class PHPDoc and as the basis for the error message.
3. **AST node type** (e.g. `PhpParser\Node\Expr\MethodCall`, `PhpParser\Node\Stmt\Class_`, `PhpParser\Node\Expr\New_`). If unclear, propose one based on the intent and confirm.
4. **Error identifier suffix** (e.g. `domainEntitiesCannotDependOnInfrastructure`) — will be prefixed with `msstc4php.`.

## Files to create / modify

### 1. `src/Rules/<ClassName>.php`

```php
<?php

declare(strict_types=1);

namespace MSSTC4PHP\PHPStanRules\Rules;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * <One-paragraph intent, in user's words.>
 *
 * Rationale: <why deptrac/native PHP cannot enforce this on its own>.
 *
 * @implements Rule<<NodeType>>
 */
final class <ClassName> implements Rule
{
    #[\Override]
    public function getNodeType(): string
    {
        return <NodeType>::class;
    }

    #[\Override]
    public function processNode(Node $node, Scope $scope): array
    {
        // ... analysis ...
        return [];
    }

    private function buildError(/* ... */): IdentifierRuleError
    {
        return RuleErrorBuilder::message('<message>')
            ->identifier('msstc4php.<errorIdentifierSuffix>')
            ->build();
    }
}
```

Mirror conventions from `src/Rules/PresentationCannotCallDomainMutatorsRule.php`: `final` class, private helpers for namespace-fragment matching, `const` regex / fragment lists, `#[\Override]` on interface methods.

### 2. `tests/unit/Rules/Fixture/<rule_snake_case>.php`

Use **multiple `namespace { ... }` blocks in one file** to simulate cross-layer code. Include BOTH violations and allowed cases. Reference `tests/unit/Rules/Fixture/presentation_calls.php` for the pattern.

```php
<?php

declare(strict_types=1);

namespace MSSTC4PHP\PHPStanRules\Test\Unit\Rules\Fixture\<Layer>\<...> {
    final class <Fixture> { /* ... */ }
}

namespace MSSTC4PHP\PHPStanRules\Test\Unit\Rules\Fixture\<OtherLayer>\<...> {
    // violations the rule must catch — leave a comment on each violating line
}
```

### 3. `tests/unit/Rules/<ClassName>Test.php`

Extends `PHPStan\Testing\RuleTestCase` — NOT `PHPUnit\Framework\TestCase`. Drive assertions via `$this->analyse([fixture], [[message, line], ...])`.

```php
<?php

declare(strict_types=1);

namespace MSSTC4PHP\PHPStanRules\Test\Unit\Rules;

use MSSTC4PHP\PHPStanRules\Rules\<ClassName>;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<<ClassName>>
 */
final class <ClassName>Test extends RuleTestCase
{
    #[\Override]
    protected function getRule(): Rule
    {
        return new <ClassName>();
    }

    public function test<DescriptiveCase>(): void
    {
        $this->analyse(
            [__DIR__ . '/Fixture/<rule_snake_case>.php'],
            [
                ['<expected message>', <line>],
            ],
        );
    }
}
```

### 4. `extension.neon` — add under `services:`

```yaml
services:
    # ... existing rules ...
    -
        class: MSSTC4PHP\PHPStanRules\Rules\<ClassName>
        tags:
            - phpstan.rules.rule
```

Insert the new entry in alphabetical order with the others.

## Verify

After writing all four pieces, run from the repo root:

```bash
vendor/bin/phpunit --filter <ClassName>Test
vendor/bin/phpstan analyse --memory-limit=512M
```

Both MUST pass before reporting the task done. If the rule has limitations (nullsafe, static calls, magic methods), document them in the class PHPDoc the way `PresentationCannotCallDomainMutatorsRule` does — do not silently leave gaps.

## Hard rules

- All four artefacts in the same change. Never ship a rule without its fixture, test, and registration.
- Fixture path stays under `tests/unit/Rules/Fixture/` so `phpstan.dist.neon`'s `excludePaths` keeps it out of self-analysis.
- `declare(strict_types=1);` and `#[\Override]` on every overridden method.
- Error identifier prefix is `msstc4php.` — no exceptions.
