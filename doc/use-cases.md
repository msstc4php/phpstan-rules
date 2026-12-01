# Use Cases

End-to-end scenarios from the consumer's perspective, plus maintainer
scenarios. "Consumer" = a Symfony bundle built from
the skeleton-bundle layer layout (or any project following the same layout).

---

## UC-1: Install into a bundle

**Actor:** bundle developer. **Goal:** activate the shared rule set.

```bash
composer require --dev msstc4php/phpstan-rules
```

Preconditions:
- `phpstan/extension-installer` is installed and allowed
  (`config.allow-plugins`) in the consumer — skeleton-bundle projects have
  this out of the box.
- The consumer does **not** list `spaze/phpstan-disallowed-calls` in its
  own composer.json (it arrives transitively; double-listing risks a
  version conflict).

Result: on the next `vendor/bin/phpstan analyse`, the custom rules and all
disallowed defaults are active. No config edits needed.

**Verification:**

```bash
# Should list this package's extension.neon among included files:
vendor/bin/phpstan analyse --debug -v 2>&1 | grep msstc4php
```

Or drop a `var_dump('x');` into any `src/` file and confirm the analysis
flags it.

---

## UC-2: First run on an existing codebase produces failures

**Actor:** bundle developer adopting the package on legacy code.

Expected: new errors of two kinds — `disallowed.*` (from the defaults) and
`msstc4php.*` (from custom rules).

Decision tree per error:

1. **Fix it** (preferred): move the call/dependency where it belongs.
2. **Legitimate architectural exception** for a whole path → widen
   `allowIn` (UC-3).
3. **Legacy that will be fixed later** → baseline it:

```bash
vendor/bin/phpstan analyse --generate-baseline
```

Baseline only on adoption; never grow the baseline for new code.

---

## UC-3: Widen `allowIn` for one entry

**Actor:** bundle developer. **Goal:** allow `EntityManagerInterface` in a
legacy bridge path without losing the rest of the protection.

In the consumer's `phpstan-ci.neon` (or `phpstan.neon`):

```neon
parameters:
    disallowedClasses:
        -
            class: 'Doctrine\ORM\EntityManagerInterface'
            message: 'allowed for the legacy bridge only'
            allowIn:
                - 'src/Infrastructure/**'   # keep the default
                - 'src/Legacy/Bridge/**'    # the widening
                - 'tests/**'                # keep the default
```

Key points:
- The redeclaration **replaces** the package default for that
  `class:` key — repeat the default paths you still want.
- Other entries (e.g. `EntityManager`, `Connection`) remain at defaults.
- Keep the override in the file your CI uses, so local and CI agree.

---

## UC-4: Suppress a custom-rule finding

**Actor:** bundle developer. **Goal:** silence
`msstc4php.presentationCannotCallDomainMutators` for one known-good file.

```neon
parameters:
    ignoreErrors:
        -
            identifier: msstc4php.presentationCannotCallDomainMutators
            path: src/Presentation/Legacy/OldController.php
```

Custom rules expose no parameters — identifier-pinned `ignoreErrors` is
the only suppression mechanism. Scope by `path`; avoid global ignores.

---

## UC-5: Non-standard layer layout

**Actor:** a project that uses, say, `src/UI/` instead of
`src/Presentation/`.

Impact matrix:

| Mechanism | Behaviour with renamed layers |
|-----------|-------------------------------|
| Disallowed `allowIn` globs | **Over-strict**: `src/UI/**` is not in any `allowIn`, so e.g. `Request` usage in controllers gets flagged. Fix: redeclare affected entries with your paths (UC-3). |
| Custom rule namespace fragments | **Under-strict**: a class in `App\UI\Controller` does not match `\Presentation\`, so the mutator rule is silent there. No consumer-side fix exists today — the fragments are constants. |

Recommendation: keep the skeleton-bundle layer names. If you cannot, treat
the custom rules as inactive for the renamed layers and enforce the
boundary in review.

---

## UC-6: CI integration

**Actor:** bundle developer. **Goal:** the rules gate merges.

```yaml
# .github/workflows/ci.yml (fragment)
- run: composer install --no-interaction --no-progress
- run: vendor/bin/phpstan analyse -c phpstan-ci.neon --memory-limit=512M --no-progress
```

Recommendations:
- Use a dedicated `phpstan-ci.neon` with
  `reportUnmatchedIgnoredErrors: true` so stale baseline/ignore entries
  fail the build.
- Pin this package with `^x.y` (caret). Minor releases may add rules —
  i.e. **a `composer update` may introduce new CI failures by design**.
  Update deliberately, not in the same PR as feature work.

---

## UC-7: Upgrading the package

**Actor:** bundle developer.

| Bump | What to expect | Action |
|------|----------------|--------|
| patch | no new errors | update freely |
| minor | possibly new errors (new rule / new disallowed entry / tightened default) | dedicated PR: update, run analysis, fix or consciously override new findings |
| major | removed/renamed rules or identifiers; `extension.neon` shape changes | read release notes; ignores pinned to renamed identifiers become unmatched (and fail under `reportUnmatchedIgnoredErrors`) |

---

## UC-8 (maintainer): Add a new rule to the package

Four steps, all in one change — see [development.md](development.md):
rule class → fixture → `RuleTestCase` test → `extension.neon`
registration. Ship as a minor release.

## UC-9 (maintainer): Add a disallowed entry

Edit `extension.neon`: required `message` (why + what instead),
appropriate `allowIn`, grouped near same-rationale entries. Ship as a
minor release. See [domain-model.md](domain-model.md) for entry
invariants.
