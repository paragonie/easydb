<?php
declare(strict_types=1);
namespace ParagonIE\EasyDB\Tests\Driver;

use ParagonIE\EasyDB\EasyDB;
use ParagonIE\EasyDB\Factory;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(EasyDB::class)]
#[CoversClass(Factory::class)]
class SqlSrvTest extends DriverTestCase
{
    public function testBooleanConditions(): void
    {
        $this->db->insert('users', ['username' => 'active', 'is_admin' => true]);
        $this->db->update('users', ['is_admin' => false], ['is_admin' => true]);
        $this->assertSame(1, $this->db->delete('users', ['is_admin' => false]));
    }

    protected function getDsn(): string
    {
        $host = \getenv('MSSQL_HOST') ?: '127.0.0.1';
        $db = \getenv('MSSQL_DB') ?: 'easydb';
        return "sqlsrv:Server={$host};Database={$db}";
    }

    protected function getUsername(): string
    {
        return \getenv('MSSQL_USER') ?: 'sa';
    }

    protected function getPassword(): string
    {
        return \getenv('MSSQL_PASS') ?: '';
    }
}
