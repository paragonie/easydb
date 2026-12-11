<?php
declare (strict_types=1);

namespace ParagonIE\EasyDB\Tests;

use ParagonIE\EasyDB\EasyDB;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(EasyDB::class)]
class EscapeLikeTest extends EasyDBTestCase
{
    public static function dataValues(): array
    {
        return [
            // input, expected
            ['plain', 'plain'],
            ['%single', '\\%single'],
            ['%double%', '\\%double\\%'],
            ['_under_score_', '\\_under\\_score\\_'],
            ['%mix_ed', '\\%mix\\_ed'],
            ['\\%escaped?', '\\\\\\%escaped?'],
        ];
    }

    /**
     * @dataProvider dataValues
     */
    #[DataProvider("dataValues")]
    public function testEscapeLike($input, $expected)
    {
        foreach (['sqlite', 'mysql', 'pgsql', 'firebird'] as $driver) {
            $easydb = new EasyDB($this->getMockPDO(), $driver);
            $this->assertSame(
                '[' . $expected . ']',
                $easydb->escapeLikeValue('[' . $input . ']'),
                $driver
            );
        }
    }

    public static function dataMSSQLValues(): array
    {
        return array_merge(static::dataValues(), [
            // input, expected
            ['[range]', '\\[range\\]'],
            ['[^negated]', '\\[^negated\\]'],
        ]);
    }

    /**
     * @dataProvider dataMSSQLValues
     */
    #[DataProvider("dataMSSQLValues")]
    public function testMSSQLEscapeLike($input, $expected)
    {
        foreach (['mssql', 'sqlsrv', 'dblib', 'sybase'] as $driver) {
            $pdo = $this->getMockPDO();
            $pdo->method('getAttribute')->with(PDO::ATTR_DRIVER_NAME)->willReturn($driver);
            $easydb = new EasyDB($pdo);
            $this->assertSame($driver, $easydb->getDriver());
            $this->assertSame($expected, $easydb->escapeLikeValue($input), $driver);
        }
    }

    public function testSqliteRejectsNulInPattern(): void
    {
        $db = new EasyDB(new PDO('sqlite::memory:'));
        $this->expectException(\InvalidArgumentException::class);
        $db->escapeLikeValue("part\0number");
    }

    public function testOdbcRequiresDialectForBracketPatterns(): void
    {
        $db = new EasyDB($this->getMockPDO(), 'odbc');
        $this->assertSame('part\\_no', $db->escapeLikeValue('part_no'));
        $this->expectException(\InvalidArgumentException::class);
        $db->escapeLikeValue('part[no]');
    }

    private function getMockPDO(): PDO
    {
        $mock = $this->getMockBuilder(PDO::class)
            ->disableOriginalConstructor()
            ->getMock();

        $mock->method('setAttribute')->willReturn(true);

        return $mock;
    }
}
