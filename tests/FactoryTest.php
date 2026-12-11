<?php
declare(strict_types=1);
namespace ParagonIE\EasyDB\Tests;

use ParagonIE\EasyDB\EasyDB;
use ParagonIE\EasyDB\Factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Class FactoryTest
 * @package ParagonIE\EasyDB\Tests
 */
#[CoversClass(EasyDB::class)]
#[CoversClass(Factory::class)]
class FactoryTest extends TestCase
{
    public function testFactoryCreate(): void
    {
        $this->assertInstanceOf(
            EasyDB::class,
            Factory::create('sqlite::memory:')
        );
    }

    public function testUriDsnUsesConnectedDriver(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'easydb-dsn');
        try {
            file_put_contents($path, 'sqlite::memory:');
            $db = Factory::create('uri:' . $path);
            $this->assertSame('sqlite', $db->getDriver());
            $this->assertSame('`a/b`', $db->escapeIdentifier('a/b'));
        } finally {
            unlink($path);
        }
    }

    public function testFactoryFromArray(): void
    {
        $this->assertInstanceOf(
            EasyDB::class,
            Factory::fromArray(['sqlite::memory:'])
        );
    }
}
