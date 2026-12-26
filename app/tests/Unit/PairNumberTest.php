<?php

namespace App\Tests\Unit;

use App\Entity\Pair;
use PHPUnit\Framework\TestCase;

final class PairNumberTest extends TestCase
{
    public function testRomanLabelsPreserveNumericOrderingAndHandleSubtractiveNotation(): void
    {
        foreach ([1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 8 => 'VIII', 9 => 'IX', 14 => 'XIV', 40 => 'XL', 44 => 'XLIV', 49 => 'XLIX', 90 => 'XC', 99 => 'XCIX'] as $number => $label) {
            $pair = (new Pair())->setNumber($number);
            self::assertSame($number, $pair->getNumber());
            self::assertSame($label, $pair->getRomanNumber());
        }
    }
}
