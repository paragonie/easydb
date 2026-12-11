<?php
declare(strict_types=1);
namespace ParagonIE\EasyDB;

use ParagonIE\EasyDB\Exception\{
    ConstructorFailed
};
use PDO;
use PDOException;
use function
    is_string,
    str_contains;

/**
 * Class Factory
 *
 * @package ParagonIE\EasyDB
 * @api
 */
abstract class Factory
{
    /**
     * Create a new EasyDB object based on PDO constructors
     *
     * @param string $dsn
     * @param ?string $username
     * @param ?string $password
     * @param array $options
     * @return EasyDB
     *
     * @throws ConstructorFailed
     *
     * @psalm-taint-sink user_secret $password
     */
    public static function create(
        string $dsn,
        ?string $username = null,
        ?string $password = null,
        array $options = []
    ): EasyDB {
        return static::fromArray([$dsn, $username, $password, $options]);
    }
    
    /**
     * Create a new EasyDB object from array of parameters
     *
     * @param array $config
     * @return EasyDB
     *
     * @throws ConstructorFailed
     */
    public static function fromArray(array $config): EasyDB
    {
        /** @var string $dsn */
        $dsn      = $config[0];
        /** @var string|null $username */
        $username = $config[1] ?? null;
        /** @var string|null $password */
        $password = $config[2] ?? null;
        /** @var array $options */
        $options  = $config[3] ?? [];

        if (!is_string($username)) {
            $username = '';
        }
        if (!is_string($password)) {
            $password = '';
        }

        // MySQL negotiates the connection charset from the DSN.
        if (str_starts_with($dsn, 'mysql:') && !preg_match('/(?:^mysql:|;)charset=/', $dsn)) {
            $dsn .= ';charset=utf8mb4';
        }

        try {
            $pdo = new PDO($dsn, $username, $password, $options);
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'could not find driver')) {
                throw (new ConstructorFailed(
                    'Could not create a PDO connection. Is the driver installed/enabled?'
                ))->setRealException($e);
            }
            
            if (str_contains($e->getMessage(), 'unknown database')) {
                throw (new ConstructorFailed(
                    'Could not create a PDO connection. Check that your database exists.'
                ))->setRealException($e);
            }
            
            // Don't leak credentials directly if we can.
            throw (new ConstructorFailed(
                'Could not create a PDO connection. Please check your username and password.'
            ))->setRealException($e);
        }

        $db = new EasyDB($pdo, '', $options);
        if ($db->getDriver() === 'pgsql') {
            $pdo->query("SET NAMES 'UNICODE'");
        }
        return $db;
    }
}
