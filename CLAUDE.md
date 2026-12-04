# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this package is

A PHPStan extension (`type: phpstan-extension`) shipping custom rules plus curated `spaze/phpstan-disallowed-calls` defaults for Symfony bundles with the skeleton-bundle hexagonal layer layout. It is consumed as a `require-dev` dependency; `phpstan/extension-installer` auto-loads `extension.neon` in the consumer project. There is no application runtime — this repo only produces static-analysis configuration.

## Commands

```bash
vendor/bin/phpunit                              # unit tests
vendor/bin/phpstan analyse --memory-limit=512M  # self-analysis (uses phpstan.dist.neon, level 9)
```

No composer scripts are defined. CI (`.github/workflows/ci.yml`) runs `composer validate`, PHPUnit and PHPStan on PHP 8.2–8.5 (highest) and 8.2 (lowest). No formatter is wired up despite `friendsofphp/php-cs-fixer` being installed — do not assume a `cs-fix` step exists.

## PHP requirements

- Minimum PHP **8.2** (`composer.json` `"php": ">=8.2"`, `phpVersion` 80200–80499 (the lowest PHPStan 2.1 rejects 80599) in `phpstan.dist.neon`): the bundle family supports PHP 8.2. `#[\Override]` is only an attribute on 8.2, so it is safe; no 8.3+ syntax (typed class constants, property hooks).
- Every PHP file: `declare(strict_types=1);`.
- Every method overriding a parent or interface method: `#[\Override]` attribute.
- Otherwise PSR-12.

## Adding a new PHPStan rule

Always do all four in the same change:

1. Rule class in `src/Rules/` under namespace `MSSTC4PHP\PHPStanRules\Rules\`. Implement `PHPStan\Rules\Rule` with `@implements Rule<NodeType>` PHPDoc. Build errors via `RuleErrorBuilder` and set a stable `->identifier('msstc4php.<camelCaseRuleName>')`.
2. Fixture in `tests/unit/Rules/Fixture/<rule_snake_case>.php`. Pattern: a single file with **multiple `namespace { ... }` blocks** to simulate cross-layer code (see `tests/unit/Rules/Fixture/presentation_calls.php`). Include both violating and allowed cases.
3. Test extending `PHPStan\Testing\RuleTestCase` (NOT `PHPUnit\Framework\TestCase`) in `tests/unit/Rules/`. Override `getRule()`. Drive assertions via `$this->analyse([...fixture path...], [[message, line], ...])`.
4. Register the rule in `extension.neon` under `services:` with tag `phpstan.rules.rule`. Consumers receive it automatically via `phpstan/extension-installer`.

**Fixtures are excluded from `phpstan.dist.neon` self-analysis** (`excludePaths: tests/unit/Rules/Fixture/*`) because they intentionally contain violations. Do not add fixture paths to the main analysis.

## Editing `disallowedFunctionCalls` / `disallowedClasses` in `extension.neon`

Every new entry MUST include:

- `message:` — a short rationale in the established style (e.g., "debug noise; remove or use Psr\\Log\\LoggerInterface", "Service Locator anti-pattern; inject specific services via the constructor"). The message is what consumer developers see when the check fires, so it must explain *why* and *what to do instead*.
- `allowIn:` — where appropriate, using the skeleton-bundle layer layout (`src/Infrastructure/**`, `src/Presentation/**`, `src/ApiPlatform/**`, `src/Framework/**`, `src/DependencyInjection/**`, `tests/**`). Consumers can override `allowIn` selectively in their own `phpstan-ci.neon` if they deviate from this layout.

Group new entries near existing ones that share the same rationale category (debug noise, weak randomness, ORM-leak, service-locator, etc.).

## Layer conventions assumed by this package

The skeleton-bundle layer layout this extension targets: `Domain`, `DomainService`, `Application`, `Infrastructure`, `Presentation`, `ApiPlatform`, `Framework`, `DependencyInjection`. Rules and disallowed lists encode these names directly. When adding a new rule that crosses layers, match an existing rule's strategy for detecting the layer (namespace fragment check via `\\<Layer>\\`, as in `PresentationCannotCallDomainMutatorsRule`).
