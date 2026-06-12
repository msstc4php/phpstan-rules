<?php

declare(strict_types=1);

namespace MSSTC4PHP\PHPStanRules\Test\Unit\Rules\Fixture\Domain\Entity {
    final class Order
    {
        public string $status = 'draft';

        public function place(): void
        {
            $this->status = 'placed';
        }

        public function cancel(): void
        {
            $this->status = 'cancelled';
        }

        public function getStatus(): string
        {
            return $this->status;
        }

        public function setStatus(string $status): void
        {
            $this->status = $status;
        }

        public function isPlaced(): bool
        {
            return $this->status === 'placed';
        }

        public function hasItems(): bool
        {
            return true;
        }

        public function setup(): void
        {
            // intentionally named to look like "set…" but is a mutator;
            // the regex must NOT treat it as an allowed setter.
        }
    }
}

namespace MSSTC4PHP\PHPStanRules\Test\Unit\Rules\Fixture\Domain\ValueObject {
    final class Money
    {
        public function add(self $other): self
        {
            return $other;
        }
    }
}

namespace MSSTC4PHP\PHPStanRules\Test\Unit\Rules\Fixture\Application\Service {
    use MSSTC4PHP\PHPStanRules\Test\Unit\Rules\Fixture\Domain\Entity\Order;

    final class ApplicationCaller
    {
        public function placeFromApplication(Order $order): void
        {
            // Application is permitted — rule must NOT fire here.
            $order->place();
            $order->cancel();
        }
    }
}

namespace MSSTC4PHP\PHPStanRules\Test\Unit\Rules\Fixture\Presentation\Controller {
    use MSSTC4PHP\PHPStanRules\Test\Unit\Rules\Fixture\Domain\Entity\Order;
    use MSSTC4PHP\PHPStanRules\Test\Unit\Rules\Fixture\Domain\ValueObject\Money;

    final class OrderController
    {
        public function bad(Order $order): void
        {
            $order->place();    // forbidden — domain mutator
            $order->cancel();   // forbidden — domain mutator
            $order->setup();    // forbidden — "set…" without UpperCase suffix is NOT a setter
        }

        public function good(Order $order): string
        {
            $order->setStatus('placed');    // allowed — canonical setter
            $isPlaced = $order->isPlaced(); // allowed — is*
            $hasItems = $order->hasItems(); // allowed — has*
            return $order->getStatus();     // allowed — get*
        }

        public function vosAreNotEntities(Money $a, Money $b): Money
        {
            // Value Objects are deliberately NOT covered by the rule.
            return $a->add($b);
        }
    }
}

namespace MSSTC4PHP\PHPStanRules\Test\Unit\Rules\Fixture\ApiPlatform\State {
    use MSSTC4PHP\PHPStanRules\Test\Unit\Rules\Fixture\Domain\Entity\Order;

    final class OrderProcessor
    {
        public function bad(Order $order): void
        {
            $order->place();    // forbidden — ApiPlatform layer is treated like Presentation
        }
    }
}
