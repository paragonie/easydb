<?php
declare(strict_types=1);

namespace ParagonIE\EasyDB\Tests;

use ParagonIE\EasyDB\EasyDB;
use ParagonIE\EasyDB\EasyStatement;
use ParagonIE\EasyDB\Exception\MustBeOneDimensionalArray;
use ParagonIE\EasyDB\Factory;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(EasyDB::class)]
#[CoversClass(Factory::class)]
#[CoversClass(MustBeOneDimensionalArray::class)]
#[UsesClass(EasyStatement::class)]
class RowTest extends SafeQueryTest
{
    protected function getResultForMethod(EasyDB $db, $statement, $offset, $params)
    {
        $args = $params;
        array_unshift($args, $statement);

        return call_user_func_array([$db, 'row'], $args);
    }

    #[DataProvider("goodFactoryCreateArgumentProvider")]
    /**
     * @dataProvider goodFactoryCreateArgumentProvider
     */
    public function testRowWithDifferentFetchStyle(
        string $expectedDriver,
        string $dsn,
        ?string $username = null,
        ?string $password = null,
        array $options = []
    ): void {
        $options[PDO::ATTR_DEFAULT_FETCH_MODE] = PDO::FETCH_OBJ;
        $db = Factory::create($dsn, $username, $password, $options);
        $args = [1, 2, 3, 4];
        $results = $db->row('SELECT ? AS foo, ? AS bar UNION SELECT ? AS foo, ? AS bar', ...$args);
        $this->assertIsObject($results);
    }

    public function testChangingDefaultFetchModeAffectsSubsequentQueries(): void
    {
        $db = Factory::create('sqlite::memory:');
        $sql = "SELECT 'bar' AS foo";

        $this->assertTrue($db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_OBJ));
        $this->assertEquals((object) ['foo' => 'bar'], $db->row($sql));
        $this->assertSame([['bar']], $db->safeQuery($sql, [], PDO::FETCH_NUM));

        $this->assertTrue($db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, (string) PDO::FETCH_COLUMN));
        $this->assertSame(['bar', 'bar'], $db->row($sql . ' UNION ALL ' . $sql));
        $this->assertSame(['bar'], $db->safeQuery($sql));
    }

    public function testNumericStringFetchModeInFactoryOptions(): void
    {
        $db = Factory::create('sqlite::memory:', null, null, [
            PDO::ATTR_DEFAULT_FETCH_MODE => (string) PDO::FETCH_COLUMN,
        ]);
        $this->assertSame(['bar'], $db->row("SELECT 'bar' AS foo"));
    }

    public static function rowFetchModes(): array
    {
        return [
            'associative' => [PDO::FETCH_ASSOC, "SELECT 'bar' AS foo", ['foo' => 'bar']],
            'object' => [PDO::FETCH_OBJ, "SELECT 'bar' AS foo", (object) ['foo' => 'bar']],
            'class from first column' => [
                PDO::FETCH_CLASS | PDO::FETCH_CLASSTYPE,
                "SELECT 'stdClass' AS class_name",
                new \stdClass(),
            ],
            'column' => [PDO::FETCH_COLUMN, "SELECT 'bar' AS foo", ['bar']],
        ];
    }

    /**
     * @dataProvider rowFetchModes
     */
    #[DataProvider("rowFetchModes")]
    public function testRowDistinguishesMatchFromNoMatch(int $mode, string $sql, array|object $expected): void
    {
        $db = Factory::create('sqlite::memory:', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => $mode]);

        $this->assertEquals($expected, $db->row($sql));
        $this->assertSame([], $db->row($sql . ' WHERE 1 = 0'));
    }

    /**
     * @dataProvider goodColArgumentsProvider
     * @param callable $cb
     * @param string $statement
     * @param int $offset
     * @param array $params
     * @param array $expectedResult
     */
    #[DataProvider("goodColArgumentsProvider")]
    public function testMethod(callable $cb, $statement, $offset, $params, $expectedResult): void
    {
        $db = $this->easyDBExpectedFromCallable($cb);

        $result = $this->getResultForMethod($db, $statement, $offset, $params);

        $this->assertEquals([], array_diff_assoc($result, $expectedResult[0]));
    }


    /**
     * @dataProvider goodFactoryCreateArgumentProvider
     * @param $dsn
     * @param null $username
     * @param null $password
     * @param array $options
     */
    #[DataProvider("goodFactoryCreateArgumentProvider")]
    public function testSafeQueryCalledWithNonDefaultFetchMode(
        $expectedDriver,
        $dsn,
        $username = null,
        $password = null,
        array $options = []
    ) {
        $options[PDO::ATTR_DEFAULT_FETCH_MODE] = PDO::FETCH_COLUMN;
        $db = Factory::create($dsn, $username, $password, $options);

        $args = ['one', 'two'];
        $results = $db->row('SELECT ? AS foo UNION ALL SELECT ? AS foo', ...$args);
        $this->assertSame($args, $results);

        $args = ['bar'];
        $results = $db->safeQuery('SELECT ? AS foo', $args);
        $this->assertSame(['bar'], $results);
    }
}
