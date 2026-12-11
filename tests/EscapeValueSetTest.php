<?php
declare(strict_types=1);
namespace ParagonIE\EasyDB\Tests;

use InvalidArgumentException;
use ParagonIE\EasyDB\EasyDB;
use ParagonIE\EasyDB\Exception\MustBeOneDimensionalArray;
use ParagonIE\EasyDB\Exception\QueryError;
use ParagonIE\EasyDB\Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PDO;

/**
 * Class EasyDBTestCase
 * @package ParagonIE\EasyDB\Tests
 */
#[CoversClass(EasyDB::class)]
#[CoversClass(Factory::class)]
#[CoversClass(MustBeOneDimensionalArray::class)]
class EscapeValueSetTest extends EasyDBTestCase
{
    public function testSqliteRejectsNulInStringSet(): void
    {
        $db = Factory::create('sqlite::memory:');
        $this->expectException(InvalidArgumentException::class);
        $db->escapeValueSet(["part\0number"]);
    }

    public function testUnknownSetTypeIsRejected(): void
    {
        $db = Factory::create('sqlite::memory:');
        $this->expectException(InvalidArgumentException::class);
        $db->escapeValueSet([1], 'integers');
    }

    public function testNonFiniteNumberIsRejected(): void
    {
        $db = Factory::create('sqlite::memory:');
        $this->expectException(InvalidArgumentException::class);
        $db->escapeValueSet([INF], 'numeric');
    }

    public function testStringSetRejectsFailedQuote(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('quote')->willReturn(false);
        $db = new EasyDB($pdo, 'odbc');
        $this->expectException(QueryError::class);
        $db->escapeValueSet(['part']);
    }

    /**
    * Remaps EasyDBWriteTestCase::goodFactoryCreateArgument2EasyDBProvider()
    */
    public static function goodFactoryCreateArgument2EasyDBEscapeValueSetProvider(): array
    {
        $cbArgsSets = static::goodFactoryCreateArgument2EasyDBProvider();
        $args = [
            [
                [],
                'int',
                [
                    '(SELECT 1 WHERE 1 = 0)',
                ],
            ],
            [
                [],
                'float',
                [
                    '(SELECT 1 WHERE 1 = 0)',
                ],
            ],
            [
                [],
                'decimal',
                [
                    '(SELECT 1 WHERE 1 = 0)',
                ],
            ],
            [
                [],
                'number',
                [
                    '(SELECT 1 WHERE 1 = 0)',
                ],
            ],
            [
                [],
                'numeric',
                [
                    '(SELECT 1 WHERE 1 = 0)',
                ],
            ],
            [
                [],
                'string',
                [
                    '(SELECT 1 WHERE 1 = 0)',
                ],
            ],
            [
                ['9007199254740993', '1.00000000000000001'],
                'decimal',
                ['(9007199254740993, 1.00000000000000001)']
            ],
            [
                [1, 2, 3, 5],
                'int',
                [
                    '(1, 2, 3, 5)',
                ]
            ],
            [
                [1, 2, 3, 5],
                'float',
                [
                    '(1, 2, 3, 5)',
                ]
            ],
            [
                [1, 2, 3, 5],
                'decimal',
                [
                    '(1, 2, 3, 5)',
                ]
            ],
            [
                [1, 2, 3, 5],
                'number',
                [
                    '(1, 2, 3, 5)',
                ]
            ],
            [
                [1, 2, 3, 5],
                'numeric',
                [
                    '(1, 2, 3, 5)',
                ]
            ],
            [
                [1, 2, 3, 5],
                'string',
                [
                    "('1', '2', '3', '5')",
                ]
            ],
        ];

        return array_reduce(
            $args,
            function (array $was, array $is) use ($cbArgsSets) {
                foreach ($cbArgsSets as $cbArgs) {
                    $args = array_values($is);
                    foreach (array_reverse($cbArgs) as $cbArg) {
                        array_unshift($args, $cbArg);
                    }
                    $was[] = $args;
                }

                return $was;
            },
            []
        );
    }

    /**
    * Remaps EasyDBWriteTestCase::goodFactoryCreateArgument2EasyDBProvider()
    */
    public static function badFactoryCreateArgument2EasyDBEscapeValueSetProvider(): array
    {
        $cbArgsSets = static::goodFactoryCreateArgument2EasyDBProvider();
        $buildArgs = [
            [
                [
                    'int',
                ],
                [
                    ['1', 2, 3, 5],
                    ['1foo', 2, 3, 5],
                    [null, 2, 3, 5],
                    [true, 2, 3, 5],
                    [false, 2, 3, 5],
                    [(new \stdClass), 2, 3, 5],
                ]
            ],
            [
                [
                    'string',
                ],
                [
                    [null, 2, 3, 5],
                    [true, 2, 3, 5],
                    [false, 2, 3, 5],
                    [(new \stdClass), 2, 3, 5],
                ]
            ],
            [
                [
                    'float',
                    'decimal',
                    'number',
                    'numeric',
                ],
                [
                    ['1foo', 2, 3, 5],
                    [null, 2, 3, 5],
                    [true, 2, 3, 5],
                    [false, 2, 3, 5],
                    [(new \stdClass), 2, 3, 5],
                ]
            ]
        ];
        $args = array_reduce(
            $buildArgs,
            function (array $was, array $is) {
                foreach ($is[0] as $type) {
                    $was = array_merge(
                        $was,
                        array_reduce(
                            $is[1],
                            function (array $innerWas, array $valueSet) use ($type) {
                                $innerWas[] = [
                                    $valueSet,
                                    $type
                                ];
                                return $innerWas;
                            },
                            []
                        )
                    );
                }
                return $was;
            },
            []
        );

        return array_reduce(
            $args,
            function (array $was, array $is) use ($cbArgsSets) {
                foreach ($cbArgsSets as $cbArgs) {
                    $args = array_values($is);
                    foreach (array_reverse($cbArgs) as $cbArg) {
                        array_unshift($args, $cbArg);
                    }
                    $was[] = $args;
                }

                return $was;
            },
            []
        );
    }

    /**
     * @dataProvider goodFactoryCreateArgument2EasyDBProvider
     * @param callable $cb
     */
    #[DataProvider("goodFactoryCreateArgument2EasyDBProvider")]
    public function testEscapeValueSetFailsIs1DArray(callable $cb)
    {
        $db = $this->easyDBExpectedFromCallable($cb);
        $this->expectException(MustBeOneDimensionalArray::class);
        $db->escapeValueSet([[1]]);
    }

    /**
     * @dataProvider badFactoryCreateArgument2EasyDBEscapeValueSetProvider
     * @param callable $cb
     * @param array $escapeThis
     * @param string $escapeThatAsType
     */
    #[DataProvider("badFactoryCreateArgument2EasyDBEscapeValueSetProvider")]
    public function testEscapeValueSetThrowsException(callable $cb, array $escapeThis, string $escapeThatAsType)
    {
        $db = $this->easyDBExpectedFromCallable($cb);
        $this->expectException(InvalidArgumentException::class);
        $db->escapeValueSet($escapeThis, $escapeThatAsType);
    }

    /**
     * @dataProvider goodFactoryCreateArgument2EasyDBEscapeValueSetProvider
     * @param callable $cb
     * @param array $escapeThis
     * @param string $escapeThatAsType
     * @param array $expectOneOfThese
     */
    #[DataProvider("goodFactoryCreateArgument2EasyDBEscapeValueSetProvider")]
    public function testEscapeValueSet(
        callable $cb,
        array $escapeThis,
        string $escapeThatAsType,
        array $expectOneOfThese
    ) {
        $db = $this->easyDBExpectedFromCallable($cb);

        $this->assertTrue(count($expectOneOfThese) > 0);

        $matchedOneOfThose = false;
        $quoted = $db->escapeValueSet($escapeThis, $escapeThatAsType);

        foreach ($expectOneOfThese as $expectThis) {
            if ($quoted === $expectThis) {
                $this->assertSame($quoted, $expectThis);
                $matchedOneOfThose = true;
            }
        }
        if (!$matchedOneOfThose) {
            $this->assertTrue(
                false,
                'Did not match ' . $quoted . ' against any of ' . implode('; ', $expectOneOfThese)
            );
        }
    }
}
