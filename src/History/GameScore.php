<?php

declare(strict_types=1);

namespace P5ych0\GamePlayer\History;

use InvalidArgumentException;
use P5ych0\GamePlayer\Identity\OperationId;

final readonly class GameScore
{
    public function __construct(public string $scope, public string $component, public int $numerator, public int $denominator = 1)
    {
        new OperationId($scope);
        new OperationId($component);
        if ($denominator < 1) {
            throw new InvalidArgumentException('An exact game score requires a positive denominator.');
        }
    }

    public function toArray(): array
    {
        return ['scope' => $this->scope, 'component' => $this->component, 'numerator' => $this->numerator, 'denominator' => $this->denominator];
    }
}
