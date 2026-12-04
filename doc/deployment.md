# Deployment & Release

This package has **no runtime deployment** — nothing runs in production.
"Deployment" here means: publishing a version that consumers install via
Composer. The deliverable is a git tag whose archive lands in every
consumer's `vendor/msstc4php/phpstan-rules/`.

## Distribution pipeline

```
git tag vX.Y.Z ──push──▶ GitHub ──webhook──▶ Packagist
                                                │
consumer: composer require --dev msstc4php/phpstan-rules
                                                │
                              dist download = `git archive` of the tag
                              (`.gitattributes` export-ignore applied)
                                                │
              consumer's phpstan/extension-installer auto-includes
              extension.neon (via composer.json extra.phpstan.includes)
```

Two consequences worth internalising:

1. **Everything tracked in git ships to consumers** unless excluded via
   `export-ignore` in `.gitattributes`. There is no separate "build" step
   that could filter files.
2. **`extension.neon` activates automatically and immediately** in every
   consumer on update — a broken or accidentally-tightened
   `extension.neon` breaks consumer CI with no opt-in step. Treat the file
   as production code.

## What ships vs. what stays

Controlled by `.gitattributes` `export-ignore` lines (a `composer install`
from a dist/tag never contains the ignored paths).

**Must ship:**

| Path | Why |
|------|-----|
| `composer.json` | package metadata; `extra.phpstan.includes` is the activation hook |
| `extension.neon` | the deliverable itself |
| `src/` | rule classes, autoloaded `MSSTC4PHP\PHPStanRules\` |
| `README.md` | consumer-facing docs |
| `doc/` | this documentation |
| `LICENSE` | required for a public MIT package |

**Must NOT ship (export-ignore):**

| Path | Why excluded |
|------|--------------|
| `tests/` | dev-only; fixtures contain intentional violations |
| `phpunit.xml.dist` | dev-only |
| `phpstan.dist.neon` | internal self-analysis config; README explicitly tells consumers not to use it |
| `.gitattributes`, `.gitignore` | git plumbing |
| `.phpunit.cache`, `.php-cs-fixer.cache` | local caches |
| `.idea/`, `.claude/`, `CLAUDE.md` | developer-local IDE / agent state — never belongs in a published artefact |

> ⚠️ **Known gap (as of 2026-06-12):** `.idea/`, `.claude/`, `CLAUDE.md`
> and `phpstan.dist.neon` are tracked but **not** export-ignored — they
> currently leak into the release archive. Fix before tagging the next
> release: add the four `export-ignore` lines (better: untrack `.idea/`
> and `.claude/` entirely). Also missing: a `LICENSE` file
> (`composer.json` claims MIT but ships no license text) and
> `authors`/`support` blocks in `composer.json`.

**Verification** (run before every tag):

```bash
git archive HEAD | tar -t | sort
```

The listing must contain exactly the "must ship" set.

Line endings: `.gitattributes` forces LF for `*.php`, `*.json`, `*.neon`,
`*.md` in archives, so downstream installs are byte-deterministic.

## Versioning policy

Semver, interpreted for a static-analysis package whose "behaviour" is
*which errors consumers see*:

| Change | Bump | Consumer impact |
|--------|------|-----------------|
| Bug fix that cannot add new errors (message wording, internal refactor) | **patch** | none — safe to auto-update |
| New rule | **minor** | new errors possible |
| New disallowed entry | **minor** | new errors possible |
| Tightened default (narrower `allowIn`, stricter regex) | **minor** | new errors possible |
| Widened default (more `allowIn`) | **patch** | fewer errors — safe |
| Removed rule / removed entry | **major** | consumer ignores become unmatched (fail under `reportUnmatchedIgnoredErrors`) |
| Renamed error identifier | **major** | pinned `ignoreErrors` break |
| Changed `extension.neon` structure / parameter names | **major** | consumer overrides break |
| Raised PHP / PHPStan version floor | **major** | install conflicts |

Hard rule: **a patch release never tightens existing rules.** Consumers
must be able to take patches blindly.

## Dependency floors (the compatibility contract)

| Constraint | Why this floor |
|------------|----------------|
| `php >= 8.2` | language baseline for the bundle family; the rules must run on 8.2, while the property-write gap is left to consumers on 8.4 (`private(set)`) |
| `phpstan/phpstan ^2.1` | rule API (`IdentifierRuleError`, `RuleErrorBuilder` chain) is the 2.x surface |
| `spaze/phpstan-disallowed-calls ^4.0` | `disallowedFunctionCalls`/`disallowedClasses` config shape is the 4.x schema |

Raising any floor is a major release. The disallowed-calls plugin arrives
transitively — consumers must not require it directly.

## Release checklist

1. Working tree clean, all changes merged to `main`.
2. `vendor/bin/phpunit` — green.
3. `vendor/bin/phpstan analyse --memory-limit=512M` — clean (level 9).
4. `git archive HEAD | tar -t` — only the "must ship" set (see above).
5. Docs in sync: `README.md` + `doc/` reflect the rule/entry inventory.
6. Decide the bump from the table above; when in doubt between patch and
   minor, pick minor.
7. Tag and push:

   ```bash
   git tag vX.Y.Z
   git push origin main vX.Y.Z
   ```

8. Packagist picks the tag up via webhook (or trigger a manual update on
   the package page).
9. Smoke-test from a consumer: `composer update msstc4php/phpstan-rules`
   in one skeleton-bundle project, run its PHPStan, confirm expected
   behaviour (and *only* expected new errors, for a minor).

## Rolling back a bad release

You cannot delete a version consumers may already have. Procedure:

1. Tag a new patch that reverts the offending change.
2. If the bad tag is fundamentally broken (e.g. invalid neon that crashes
   PHPStan), additionally mark it abandoned-equivalent by documenting it
   in the release notes; consumers' lockfiles pin them to whatever they
   resolved, so a fast follow-up patch is the real mitigation.
3. Never force-move a published tag — Packagist caches dists and checksum
   mismatches will break consumer installs.

## CI (current state)

There is **no CI in this repository** yet. The release checklist above is
manual. When CI is added, the natural gate is: phpunit + phpstan
self-analysis + a `git archive` content assertion (step 4 automated).
