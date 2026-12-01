# Documentation — msstc4php/phpstan-rules

Detailed documentation for the `msstc4php/phpstan-rules` package — a PHPStan
extension shipping custom architectural rules and curated
`spaze/phpstan-disallowed-calls` defaults for Symfony bundles that follow
a hexagonal layer layout (`Domain`, `DomainService`, `Application`, `Infrastructure`, `Presentation`, `ApiPlatform`, `Framework`, `DependencyInjection`). The docs call it the "skeleton-bundle layout".

For the quick start, see the top-level [README.md](../README.md).

## Contents

| Document | Audience | What it covers |
|----------|----------|----------------|
| [overview.md](overview.md) | Everyone | What the package is, the problem it solves, core concepts, how it plugs into a consumer project |
| [domain-model.md](domain-model.md) | Developers, contributors | The package's "product entities": rules, disallowed entries, layer model, error identifiers, the public contract |
| [rules.md](rules.md) | Consumers, contributors | Deep dive into every custom rule — semantics, detection algorithm, allowed/forbidden examples, limitations, evasion paths |
| [disallowed-defaults.md](disallowed-defaults.md) | Consumers | Full catalogue of `disallowedFunctionCalls` / `disallowedClasses` defaults with rationale and `allowIn` scoping |
| [use-cases.md](use-cases.md) | Consumers | End-to-end scenarios: install, first run, widening `allowIn`, disabling an entry, CI integration, monorepo, non-standard layout |
| [development.md](development.md) | Contributors | Repository layout, adding a new rule (4-step procedure), fixture conventions, testing, self-analysis |
| [deployment.md](deployment.md) | Maintainers | Release process: semver policy, what ships in the Packagist tarball, `export-ignore` mechanics, tagging, publishing checklist |

## Reading paths

- **"I want to use this in my bundle"** → [overview.md](overview.md) → [use-cases.md](use-cases.md) → [disallowed-defaults.md](disallowed-defaults.md)
- **"A check fired in my project and I don't understand why"** → [rules.md](rules.md) or [disallowed-defaults.md](disallowed-defaults.md), then [use-cases.md](use-cases.md) § Overriding
- **"I want to add a rule to this package"** → [domain-model.md](domain-model.md) → [development.md](development.md)
- **"I'm cutting a release"** → [deployment.md](deployment.md)
