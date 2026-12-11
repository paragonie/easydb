<?php
declare(strict_types=1);
namespace ParagonIE\EasyDB\Tests;

use ParagonIE\EasyDB\EasyDB;
use ParagonIE\EasyDB\EasyPlaceholder;
use ParagonIE\EasyDB\Exception\InvalidIdentifier;
use ParagonIE\EasyDB\Exception\MustBeOneDimensionalArray;
use ParagonIE\EasyDB\Factory;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(EasyDB::class)]
#[CoversClass(Factory::class)]
#[CoversClass(MustBeOneDimensionalArray::class)]
#[UsesClass(EasyPlaceholder::class)]
class InsertGetTest extends InsertTest
{
    private function sqliteWithReturning(): EasyDB
    {
        $db = Factory::create('sqlite::memory:');
        if (version_compare($db->getAttribute(PDO::ATTR_SERVER_VERSION), '3.35.0', '<')) {
            $this->markTestSkipped('SQLite RETURNING requires 3.35 or newer.');
        }
        return $db;
    }

    public function testInsertGetReturnsFieldFromNewRow(): void
    {
        $db = $this->sqliteWithReturning();
        $db->run('CREATE TABLE items (id INTEGER PRIMARY KEY, label TEXT)');
        $db->insert('items', ['label' => 'same']);
        $this->assertEquals(2, $db->insertGet('items', ['label' => 'same'], 'id'));
    }

    public function testInsertGetReadsAfterSqliteTrigger(): void
    {
        $db = $this->sqliteWithReturning();
        $db->run("CREATE TABLE items (id INTEGER PRIMARY KEY, sku TEXT, label TEXT DEFAULT 'pending')");
        $db->run("CREATE TRIGGER label_item AFTER INSERT ON items BEGIN
            UPDATE items SET label = NEW.sku || NEW.id WHERE id = NEW.id;
        END");
        $this->assertSame('tea1', $db->insertGet('items', ['sku' => 'tea'], 'label'));
        $this->assertSame('tea2', $db->insertGet('items', ['sku' => 'tea'], 'label'));
    }

    public function testInsertGetWithCompositeSqliteKey(): void
    {
        $db = $this->sqliteWithReturning();
        $db->run("CREATE TABLE items (
                batch BLOB,
                sku TEXT COLLATE NOCASE,
                label TEXT DEFAULT 'pending',
                PRIMARY KEY (batch, sku COLLATE BINARY)
           ) WITHOUT ROWID");
        $db->run("CREATE TRIGGER label_item AFTER INSERT ON items BEGIN
            UPDATE items SET label = NEW.sku || hex(NEW.batch)
            WHERE batch = NEW.batch AND sku COLLATE BINARY = NEW.sku;
        END");
        foreach (['TEA', 'tea'] as $sku) {
            $map = ['batch' => new EasyPlaceholder('CAST(? AS BLOB)', "\0A"), 'sku' => $sku];
            $this->assertSame($sku . '0041', $db->insertGet('items', $map, 'label'));
        }
    }

    public function testAmbiguousFallbackRollsBackInsert(): void
    {
        // Exercise the portable lookup on an isolated transactional database.
        $db = new EasyDB(new PDO('sqlite::memory:'), 'odbc');
        $db->run('CREATE TABLE items (id INTEGER PRIMARY KEY, label TEXT)');
        $db->insert('items', ['label' => 'same']);
        try {
            $db->insertGet('items', ['label' => 'same'], 'id');
            $this->fail('Expected an ambiguous lookup to fail.');
        } catch (\ParagonIE\EasyDB\Exception\QueryError $error) {
            $this->assertEquals(1, $db->cell('SELECT COUNT(*) FROM items'));
        }
    }

    public function testSqliteKeyPreservesStorageClass(): void
    {
        $db = $this->sqliteWithReturning();
        $db->run('CREATE TABLE items (code PRIMARY KEY, label TEXT) WITHOUT ROWID');
        $db->insert('items', ['code' => '17', 'label' => 'text key']);
        $this->assertSame('integer key', $db->insertGet('items', [
            'code' => new EasyPlaceholder('CAST(? AS INTEGER)', 17),
            'label' => 'integer key',
        ], 'label'));
    }

    public function testSqliteViewWithoutRowIdentityRollsBack(): void
    {
        $db = Factory::create('sqlite::memory:');
        $db->run('CREATE TABLE items (sku TEXT)');
        $db->run('CREATE VIEW catalog AS SELECT sku FROM items');
        $db->run('CREATE TRIGGER catalog_insert INSTEAD OF INSERT ON catalog BEGIN
            INSERT INTO items (sku) VALUES (NEW.sku);
        END');
        try {
            $db->insertGet('catalog', ['sku' => 'tea'], 'sku');
            $this->fail('Expected a view without a row identity to reject insertGet.');
        } catch (\ParagonIE\EasyDB\Exception\QueryError $error) {
            $this->assertEquals(0, $db->cell('SELECT COUNT(*) FROM items'));
        }
    }

    /**
     * @dataProvider goodFactoryCreateArgument2EasyDBProvider
     * @param callable $cb
     */
    #[DataProvider("goodFactoryCreateArgument2EasyDBProvider")]
    public function testInsertGetTableNameThrowsException(callable $cb)
    {
        $db = $this->easyDBExpectedFromCallable($cb);
        $this->expectException(InvalidIdentifier::class);
        $db->insertGet('', ['foo' => 1], 'foo');
    }

    /**
     * @dataProvider goodFactoryCreateArgument2EasyDBProvider
     * @param callable $cb
     */
    #[DataProvider("goodFactoryCreateArgument2EasyDBProvider")]
    public function testInsertGetMapArgThrowsException(callable $cb)
    {
        $db = $this->easyDBExpectedFromCallable($cb);
        $this->expectException(MustBeOneDimensionalArray::class);
        $db->insertGet('irrelevant_but_valid_tablename', [[1]], 'foo');
    }

    /**
     * @dataProvider goodFactoryCreateArgument2EasyDBProvider
     * @param callable $cb
     */
    #[DataProvider("goodFactoryCreateArgument2EasyDBProvider")]
    public function testInsertGetMapArgKeysThrowsException(callable $cb)
    {
        $db = $this->easyDBExpectedFromCallable($cb);
        $this->expectException(InvalidIdentifier::class);
        $db->insertGet('irrelevant_but_valid_tablename', ['1foo' => 1], '1foo');
    }

    /**
     * @dataProvider goodFactoryCreateArgument2EasyDBProvider
     * @param callable $cb
     */
    #[DataProvider("goodFactoryCreateArgument2EasyDBProvider")]
    public function testInsertGet(callable $cb)
    {
        $db = $this->easyDBExpectedFromCallable($cb);
        $this->assertEquals(
            'bar',
            $db->insertGet('irrelevant_but_valid_tablename', ['foo' => 'bar'], 'foo')
        );
    }
    /**
     * @dataProvider goodFactoryCreateArgument2EasyDBProvider
     * @param callable $cb
     */
    #[DataProvider("goodFactoryCreateArgument2EasyDBProvider")]
    public function testInsertGetException(callable $cb)
    {
        $db = $this->easyDBExpectedFromCallable($cb);
        $this->expectException(\Exception::class);
        $this->assertEquals(
            'bar',
            $db->insertGet('irrelevant_but_valid_tablename', [], 'bar')
        );
    }
}
