<?php
declare(strict_types=1);

namespace ParagonIE\EasyDB\Tests;

use ParagonIE\EasyDB\EasyDB;
use ParagonIE\EasyDB\EasyStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PDO;

#[CoversClass(EasyStatement::class)]
#[UsesClass(EasyDB::class)]
#[UsesClass(EasyStatement::class)]
final class EmptyOrMembershipTest extends TestCase
{
    public function testEmptyGroupsPreserveTheScopeOfReadsAndWrites(): void
    {
        $db = new EasyDB(new PDO('sqlite::memory:'));
        $db->run('CREATE TABLE items (id INTEGER PRIMARY KEY, label TEXT)');
        $db->insertMany('items', [['id' => 1, 'label' => 'one'], ['id' => 2, 'label' => 'two']]);

        $where = EasyStatement::open()->with('id = ?', 1);
        $where->orGroup()->andGroup()->endGroup()->endGroup();
        $this->assertSame(1, $where->count());
        $this->assertSame(
            ['one'],
            $db->column('SELECT label FROM items WHERE ' . $where, $where->values())
        );
        $this->assertSame(1, $db->update('items', ['label' => 'updated'], $where));
        $this->assertSame(1, $db->delete('items', $where));
        $this->assertSame(['two'], $db->col('SELECT label FROM items'));
    }

    public function testEmptyOnlyStatementsSkipWritesBeforePreparingSql(): void
    {
        $db = new EasyDB(new PDO('sqlite::memory:'));
        $empty = EasyStatement::open()->group()->orGroup()->endGroup()->endGroup();
        $conditions = [
            $empty,
            EasyStatement::open()->with($empty),
            EasyStatement::open()->orWith(EasyStatement::open()),
        ];
        foreach ($conditions as $where) {
            $this->assertSame(0, $where->count());
            $this->assertSame([], $db->col('SELECT 1 WHERE ' . $where));
            $this->assertSame(0, $db->update('unused_table', ['label' => 'updated'], $where));
            $this->assertSame(0, $db->delete('unused_table', $where));
        }
    }

    public function testGroupsRemainLiveAndEmbeddedStatementsRemainSnapshots(): void
    {
        $root = EasyStatement::open()->with('id = ?', 1);
        $child = $root->andGroup();
        $this->assertSame('id = ? AND (1 = 0)', $root->sql());
        $snapshot = EasyStatement::open()->orWith($child);
        $child->with('label = ?', 'one');

        $this->assertSame(2, $root->count());
        $this->assertSame('id = ? AND (label = ?)', $root->sql());
        $this->assertSame([1, 'one'], $root->values());
        $this->assertSame(0, $snapshot->count());
        $this->assertSame('(1 = 0)', $snapshot->sql());
        $this->assertSame([], $snapshot->values());
    }

    public function testEmptyMembershipGroupDoesNotGrantAllRows(): void
    {
        $db = new EasyDB(new PDO('sqlite::memory:'));
        $db->run('CREATE TABLE documents (id INTEGER, owner_id INTEGER)');
        $db->insertMany('documents', [['id' => 1, 'owner_id' => 7], ['id' => 2, 'owner_id' => 8]]);
        $where = EasyStatement::open()->setEmptyInStatementsAllowed(true)
            ->with('owner_id = ?', 7)->orGroup()->orIn('id IN (?*)', [])->endGroup();
        $this->assertSame(
            [1],
            array_map(
                'intval',
                $db->col('SELECT id FROM documents WHERE ' . $where->sql(), 0, ...$where->values())
            )
        );
    }
}
