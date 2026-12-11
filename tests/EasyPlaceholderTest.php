<?php
declare(strict_types=1);
namespace ParagonIE\EasyDB\Tests;

use ParagonIE\EasyDB\EasyPlaceholder;
use ParagonIE\EasyDB\Exception\MustBeOneDimensionalArray;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EasyPlaceholder::class)]
#[UsesClass(MustBeOneDimensionalArray::class)]
final class EasyPlaceholderTest extends TestCase
{
    public function testListValuesFollowPlaceholderOrder(): void
    {
        $expr = new EasyPlaceholder('COALESCE(?*, ?)', ['first' => null, 'second' => 2], 3);
        $this->assertSame('COALESCE(?, ?, ?)', $expr->mask());
        $this->assertSame([null, 2, 3], $expr->values());
    }

    public function testNestedListIsRejected(): void
    {
        $this->expectException(MustBeOneDimensionalArray::class);
        new EasyPlaceholder('COALESCE(?*)', [[1]]);
    }
}
