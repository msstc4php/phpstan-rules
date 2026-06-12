<?php

declare(strict_types=1);

namespace MSSTC4PHP\PHPStanRules\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Forbids Presentation/ApiPlatform code from invoking state-changing methods
 * on Domain Entities/Documents. Only getter-/setter-like methods are allowed
 * (get*, is*, has*, set*, plus a small whitelist of magic methods).
 *
 * Rationale: domain operations (place, cancel, withdraw, …) MUST be invoked
 * through an Application use-case. deptrac cannot enforce this on its own
 * because Presentation → Domain is intentionally allowed for read access to
 * data shape; this rule plugs the remaining hole.
 *
 * Limitations:
 * - Only Expr\MethodCall is checked (`$entity->doSomething()`). Nullsafe
 *   calls (`$entity?->doSomething()`) and static calls are not covered.
 * - Direct property writes are not detected here; rely on
 *   `public private(set)` / property hooks to block them at language level.
 *
 * @implements Rule<MethodCall>
 */
final class PresentationCannotCallDomainMutatorsRule implements Rule
{
    /**
     * Allowed method-name shapes:
     *   - get…, is…, has…, set…   (canonical getters/setters, optional suffix
     *     must start with an upper-case letter or underscore so that words
     *     like `setup` or `getsby` do NOT slip through)
     *   - __toString, __get        (read-only magic; __set/__call/__invoke
     *     stay forbidden because they can mutate state arbitrarily)
     */
    private const ALLOWED_METHOD_REGEX = '/^(get|is|has|set)([A-Z_].*)?$|^__(toString|get)$/';

    /** @var list<string> */
    private const CALLER_NAMESPACE_FRAGMENTS = ['\\Presentation\\', '\\ApiPlatform\\'];

    /** @var list<string> */
    private const TARGET_NAMESPACE_FRAGMENTS = ['\\Domain\\Entity\\', '\\Domain\\Document\\'];

    #[\Override]
    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    #[\Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $callerClass = $scope->getClassReflection()?->getName();
        if ($callerClass === null) {
            return [];
        }
        if (!$this->namespaceMatches($callerClass, self::CALLER_NAMESPACE_FRAGMENTS)) {
            return [];
        }

        if (!$node->name instanceof Identifier) {
            return [];
        }
        $methodName = $node->name->toString();
        if ($this->isAllowedMethodName($methodName)) {
            return [];
        }

        $targetType = $scope->getType($node->var);
        foreach ($targetType->getObjectClassNames() as $targetClass) {
            if ($this->namespaceMatches($targetClass, self::TARGET_NAMESPACE_FRAGMENTS)) {
                return [$this->buildError($targetClass, $methodName)];
            }
        }

        return [];
    }

    private function buildError(string $targetClass, string $methodName): IdentifierRuleError
    {
        return RuleErrorBuilder::message(\sprintf(
            'Presentation layer must not call domain mutator "%s::%s()". '
            . 'Only getter-/setter-like methods (get*, is*, has*, set*) are allowed; '
            . 'route state changes through an Application use-case.',
            $targetClass,
            $methodName,
        ))
            ->identifier('msstc4php.presentationCannotCallDomainMutators')
            ->build();
    }

    /**
     * @param list<string> $fragments
     */
    private function namespaceMatches(string $fqn, array $fragments): bool
    {
        $needle = '\\' . $fqn . '\\';
        foreach ($fragments as $fragment) {
            if (\str_contains($needle, $fragment)) {
                return true;
            }
        }
        return false;
    }

    private function isAllowedMethodName(string $methodName): bool
    {
        return \preg_match(self::ALLOWED_METHOD_REGEX, $methodName) === 1;
    }
}
