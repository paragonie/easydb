<?php
declare(strict_types=1);
namespace ParagonIE\EasyDB\Tests\Driver;

use ParagonIE\EasyDB\EasyDB;
use ParagonIE\EasyDB\Factory;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(EasyDB::class)]
#[CoversClass(Factory::class)]
class PgsqlTest extends DriverTestCase
{
    public function testInsertGetReadsAfterPostgresTrigger(): void
    {
        $this->db->run("CREATE FUNCTION pg_temp.label_user() RETURNS trigger LANGUAGE plpgsql AS '
            BEGIN UPDATE users SET email = NEW.username || NEW.userid WHERE userid = NEW.userid;
            RETURN NULL; END'");
        $this->db->run('CREATE TRIGGER label_user AFTER INSERT ON users
            FOR EACH ROW EXECUTE PROCEDURE pg_temp.label_user()');
        $this->assertSame('tea1', $this->db->insertGet('users', ['username' => 'tea'], 'email'));
        $this->assertSame('tea2', $this->db->insertGet('users', ['username' => 'tea'], 'email'));
    }

    protected function getDsn(): string
    {
        $host = \getenv('PGSQL_HOST') ?: '127.0.0.1';
        $db = \getenv('PGSQL_DB') ?: 'easydb';
        return "pgsql:host={$host};dbname={$db}";
    }

   protected function getUsername(): string
    {
        return \getenv('PGSQL_USER') ?: 'postgres';
    }

    protected function getPassword(): string
    {
        return \getenv('PGSQL_PASS') ?: 'password';
    }
}
