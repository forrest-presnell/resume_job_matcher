<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\CosineSimilarityCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CosineSimilarityCalculatorTest extends TestCase
{
    private CosineSimilarityCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new CosineSimilarityCalculator();
    }

    public function testIdenticalVectorsReturnOne(): void
    {
        $score = $this->calculator->calculate([1.0, 2.0, 3.0], [1.0, 2.0, 3.0]);
        $this->assertEqualsWithDelta(1.0, $score, 1e-9);
    }

    public function testOrthogonalVectorsReturnZero(): void
    {
        $score = $this->calculator->calculate([1.0, 0.0, 0.0], [0.0, 1.0, 0.0]);
        $this->assertEqualsWithDelta(0.0, $score, 1e-9);
    }

    public function testOppositeVectorsReturnNegativeOne(): void
    {
        $score = $this->calculator->calculate([2.0, -4.0], [-2.0, 4.0]);
        $this->assertEqualsWithDelta(-1.0, $score, 1e-9);
    }

    public function testZeroVectorReturnsZero(): void
    {
        $score = $this->calculator->calculate([0.0, 0.0, 0.0], [1.0, 2.0, 3.0]);
        $this->assertSame(0.0, $score);
    }

    public function testMismatchedLengthsThrowException(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->calculator->calculate([1.0, 2.0], [1.0, 2.0, 3.0]);
    }

    public function testEmptyVectorsThrowException(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->calculator->calculate([], []);
    }
}
