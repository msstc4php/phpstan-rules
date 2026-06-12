<?php

declare(strict_types=1);

namespace MSSTC4PHP\PHPStanRules\Test\Unit\Rules;

use MSSTC4PHP\PHPStanRules\Rules\PresentationCannotCallDomainMutatorsRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<PresentationCannotCallDomainMutatorsRule>
 */
final class PresentationCannotCallDomainMutatorsRuleTest extends RuleTestCase
{
    #[\Override]
    protected function getRule(): Rule
    {
        return new PresentationCannotCallDomainMutatorsRule();
    }

    public function testForbidsDomainMutatorsFromPresentationAndApiPlatform(): void
    {
        $domainOrder = 'MSSTC4PHP\\PHPStanRules\\Test\\Unit\\Rules\\Fixture\\Domain\\Entity\\Order';

        $this->analyse(
            [__DIR__ . '/Fixture/presentation_calls.php'],
            [
                [$this->expectedMessage($domainOrder, 'place'), 80],
                [$this->expectedMessage($domainOrder, 'cancel'), 81],
                [$this->expectedMessage($domainOrder, 'setup'), 82],
                [$this->expectedMessage($domainOrder, 'place'), 108],
            ],
        );
    }

    private function expectedMessage(string $targetClass, string $methodName): string
    {
        return \sprintf(
            'Presentation layer must not call domain mutator "%s::%s()". '
            . 'Only getter-/setter-like methods (get*, is*, has*, set*) are allowed; '
            . 'route state changes through an Application use-case.',
            $targetClass,
            $methodName,
        );
    }
}
