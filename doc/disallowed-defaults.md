# Disallowed-calls defaults — full catalogue

All entries live in `extension.neon` under `parameters:` and are evaluated
by `spaze/phpstan-disallowed-calls` (pulled in as a require of this
package — consumers must **not** list it directly, or versions may
conflict).

`allowIn` globs are relative to the consumer project root and assume the
skeleton-bundle layout. `tests/**` is allowed almost everywhere: test code
legitimately dumps, exits, and touches infrastructure directly.

## disallowedFunctionCalls

### Debug noise

Debug output must never reach committed code. All five allowed only in
`tests/**`.

| Function | Message (what consumers see) |
|----------|------------------------------|
| `var_dump()` | debug noise; remove or use `Psr\Log\LoggerInterface` |
| `print_r()` | debug noise; remove or use `Psr\Log\LoggerInterface` |
| `var_export()` | debug noise; remove or use `Psr\Log\LoggerInterface` |
| `dump()` | debug noise (symfony/var-dumper); remove |
| `dd()` | debug noise (symfony/var-dumper); remove |

> `print_r`/`var_export` with a literal `$return = true` (positional or named) are allowed
> anywhere: they only format a value, for an exception message or a generated PHP file.
> A `$return` that is not the literal `true` is still flagged.

### Logging boundary

| Function | Message | allowIn |
|----------|---------|---------|
| `error_log()` | inject `Psr\Log\LoggerInterface` and call `->error()` instead | `tests/**` |

Rationale: `error_log()` bypasses the Monolog channel/handler stack —
output lands wherever `error_log` ini points, invisible to the
application's structured logging.

### Hard exits

| Function | Message | allowIn |
|----------|---------|---------|
| `exit()` | throw an exception or return a Response; do not call exit() | `tests/**` |
| `die()` | throw an exception or return a Response; do not call die() | `tests/**` |

Rationale: hard exits skip Symfony's kernel terminate events (so
`kernel.terminate` listeners, profiler, post-response jobs never run) and
abort PHPUnit's reporting mid-suite.

### Weak / surprising randomness

No `allowIn` — there is no layer where these are legitimate.

| Function | Message |
|----------|---------|
| `rand()` | use `random_int()` for cryptographic randomness, or `mt_rand()` if non-secret |
| `uniqid()` | `uniqid()` is not cryptographically secure; use `Symfony\Component\Uid\Uuid` or `random_bytes()` |

Rationale: `rand()` is a weak PRNG and a frequent source of
security-sensitive misuse; `uniqid()` is time-based and predictable —
collision-prone under concurrency and guessable when used as a token.

## disallowedClasses

A disallowed *class* flags every usage of the type — type hints, `new`,
static calls, `instanceof` — outside `allowIn`.

### Doctrine ORM / ODM / DBAL leak

The persistence layer is a driven adapter. Outside `Infrastructure/`,
depend on `Domain\Repository` interfaces; the Doctrine implementation
lives behind them.

| Class | allowIn |
|-------|---------|
| `Doctrine\ORM\EntityManagerInterface` | `src/Infrastructure/**`, `tests/**` |
| `Doctrine\ORM\EntityManager` | `src/Infrastructure/**`, `tests/**` |
| `Doctrine\DBAL\Connection` | `src/Infrastructure/**`, `tests/**` |
| `Doctrine\ODM\MongoDB\DocumentManager` | `src/Infrastructure/**`, `tests/**` |

Typical violation: an Application use-case injecting `EntityManagerInterface`
"just to flush". The fix is a repository `save()` method (or a
Unit-of-Work port) on the Domain interface.

### Driving-adapter leak — HTTP Request

| Class | allowIn |
|-------|---------|
| `Symfony\Component\HttpFoundation\Request` | `src/Presentation/**`, `src/ApiPlatform/**`, `src/Framework/**`, `tests/**` |

Rationale: the HTTP Request is a driving-adapter concept. Converting it to
a Command/Query DTO **is** the layer boundary. A use-case that accepts
`Request` is untestable without HTTP and unusable from CLI/message
consumers.

### Driving-adapter leak — current identity

| Class | allowIn |
|-------|---------|
| `Symfony\Bundle\SecurityBundle\Security` | `src/Presentation/**`, `src/ApiPlatform/**`, `src/Framework/**`, `tests/**` |
| `Symfony\Component\Security\Core\Security` (legacy) | same |

Rationale: the Security helper exposes "current user" globally — the
service-locator anti-pattern applied to authentication. Use cases must
receive identity explicitly as part of their input DTO; otherwise the same
use-case silently behaves differently per ambient context, and testing
requires booting the security system.

### Service Locator anti-pattern

| Class | allowIn |
|-------|---------|
| `Symfony\Component\DependencyInjection\ContainerInterface` | `src/DependencyInjection/**`, `src/*Bundle.php`, `tests/**` |
| `Psr\Container\ContainerInterface` | `src/DependencyInjection/**`, `tests/**` |

Rationale: pulling services from the container hides dependencies from the
constructor signature, defeats compile-time wiring checks, and couples the
class to the container. The `DependencyInjection/` exception exists because
bundle Extension classes legitimately receive a `ContainerBuilder`; the bundle class
wires the container as well (`AbstractBundle::loadExtension()`, `boot()`). A keyed locator
of a few services is typed `Symfony\Contracts\Service\ServiceProviderInterface<T>`: it
names what it holds, and the full container does not satisfy it.

## Override mechanics (consumer side)

`spaze/phpstan-disallowed-calls` merges config with **last definition
wins** per `function:`/`class:` key. To widen an `allowIn`, redeclare the
full entry in the consumer's `phpstan-ci.neon`:

```neon
parameters:
    disallowedClasses:
        -
            class: 'Doctrine\ORM\EntityManagerInterface'
            message: 'allowed for this legacy adapter only'
            allowIn:
                - 'src/Infrastructure/**'
                - 'src/Legacy/Bridge/**'
                - 'tests/**'
```

Note the redeclared entry **replaces** the default — repeat the default
`allowIn` paths you still want, plus your additions. See
[use-cases.md](use-cases.md) for full scenarios.
