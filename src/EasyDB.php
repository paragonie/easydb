<?php
declare(strict_types=1);
namespace ParagonIE\EasyDB;

use ParagonIE\EasyDB\Exception\{
    EasyDBException,
    InvalidIdentifier,
    InvalidTableName,
    MustBeOneDimensionalArray,
    QueryError
};
use PDO;
use PDOException;
use PDOStatement;
use InvalidArgumentException;
use Throwable;
use TypeError;
use function
    array_fill,
    array_keys,
    array_map,
    array_merge,
    array_push,
    array_values,
    count,
    explode,
    gettype,
    get_class,
    implode,
    is_array,
    is_bool,
    is_int,
    is_null,
    is_numeric,
    is_object,
    is_scalar,
    is_string,
    sprintf,
    str_contains,
    var_export;

/**
 * Class EasyDB
 *
 * @package ParagonIE\EasyDB
 * @api
 */
class EasyDB
{
    const DEFAULT_FETCH_STYLE = 0x31420000;

    protected string $dbEngine = '';
    protected PDO $pdo;
    protected array $options = [];
    protected bool $allowSeparators = false;

    /**
     * Dependency-Injectable constructor
     *
     * @param PDO    $pdo
     * @param string $dbEngine
     * @param array  $options  Extra options
     */
    public function __construct(PDO $pdo, string $dbEngine = '', array $options = [])
    {
        $this->pdo = $pdo;
        $this->pdo->setAttribute(
            PDO::ATTR_EMULATE_PREPARES,
            false
        );
        $this->pdo->setAttribute(
            PDO::ATTR_ERRMODE,
            PDO::ERRMODE_EXCEPTION
        );

        if (empty($dbEngine)) {
            $dbEngine = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        }
        $this->dbEngine = $dbEngine;
        $fetchMode = $options[PDO::ATTR_DEFAULT_FETCH_MODE] ?? null;
        if (is_string($fetchMode) && is_numeric($fetchMode)) {
            $options[PDO::ATTR_DEFAULT_FETCH_MODE] = (int) $fetchMode;
        }
        $this->options = $options;
    }

    /**
     * Variadic version of $this->column()
     *
     * @param  string $statement SQL query without user data
     * @param  int    $offset    How many columns from the left are we grabbing
     *                           from each row?
     * @param  scalar|null|object ...$params Parameters
     * @return array
     *
     * @psalm-taint-sink sql $statement
     */
    public function col(string $statement, int $offset = 0, ...$params): array
    {
        return $this->column($statement, $params, $offset);
    }

    /**
     * Fetch a column
     *
     * @param  string $statement SQL query without user data
     * @param  array  $params    Parameters
     * @param  int    $offset    How many columns from the left are we grabbing
     *                           from each row?
     * @return array
     *
     * @psalm-taint-sink sql $statement
     */
    public function column(string $statement, array $params = [], int $offset = 0): array
    {
        $stmt = $this->prepare($statement);
        if (!$this->is1DArray($params)) {
            throw new MustBeOneDimensionalArray(
                'Only one-dimensional arrays are allowed.'
            );
        }
        $stmt->execute($params);
        return $stmt->fetchAll(
            PDO::FETCH_COLUMN,
            $offset
        );
    }

    /**
     * Variadic version of $this->single()
     *
     * @param  string $statement SQL query without user data
     * @param  scalar|null|object ...$params Parameters
     * @return scalar|null
     *
     * @psalm-taint-sink sql $statement
     */
    public function cell(
        string $statement,
        float|object|bool|int|string|null ...$params
    ): float|bool|int|string|null {
        return $this->single($statement, $params);
    }

    /**
     * Alternative to run() that returns the keys as the first row, then
     * the values in all subsequent rows.
     *
     * @param  string $statement SQL query without user data
     * @param  scalar|null|object  ...$params Parameters
     * @return array[] - If successful, a 2D array
     *
     * @throws TypeError
     *
     * @psalm-taint-sink sql $statement
     */
    public function csv(string $statement, float|bool|int|string|null|object ...$params): array
    {
        /** @var array<int, array<string, scalar>> $results */
        $results = $this->safeQuery(
            $statement,
            $params,
            \PDO::FETCH_ASSOC,
            false,
            true
        );
        if (empty($results)) {
            /* Array containing an array of empty keys and no subsequent rows */
            return [[]];
        }
        $mapping = [];
        array_push($mapping, array_keys($results[0]));
        foreach ($results as $row) {
            array_push($mapping, array_values($row));
        }
        return $mapping;
    }

    /**
     * Delete rows in a database table.
     *
     * @param  string $table                   Table name
     * @param  EasyStatement|array $conditions Defines the WHERE clause
     * @return int
     *
     * @throws TypeError
     */
    public function delete(string $table, EasyStatement|array $conditions): int
    {
        if ($conditions instanceof EasyStatement) {
            return $this->deleteWhereStatement($table, $conditions);
        }
        return $this->deleteWhereArray($table, $conditions);
    }

    /**
     * Delete rows in a database table.
     *
     * @param  string $table      Table name
     * @param  array  $conditions Defines the WHERE clause
     * @return int
     *
     * @throws InvalidTableName
     * @throws MustBeOneDimensionalArray
     * @throws TypeError
     */
    protected function deleteWhereArray(string $table, array $conditions): int
    {
        if (empty($table)) {
            throw new InvalidTableName(
                'Table name must be a non-empty string.'
            );
        }
        if (empty($conditions)) {
            // Don't allow foot-bullets
            return 0;
        }
        if (!$this->is1DArray($conditions)) {
            throw new MustBeOneDimensionalArray(
                'Only one-dimensional arrays are allowed.'
            );
        }

        /** @psalm-taint-escape sql */
        $queryString = 'DELETE FROM ' . $this->escapeIdentifier($table) . ' WHERE ';

        // Simple array for joining the strings together
        $params = [];
        $placeholders = [];
        /**
         * @var string $i
         * @var string|int|bool|float|null $v
         */
        foreach ($conditions as $i => $v) {
            /** @psalm-taint-escape sql */
            $i = $this->escapeIdentifier($i);
            if ($v === null) {
                $placeholders [] = " {$i} IS NULL ";
            } elseif (is_bool($v)) {
                $placeholders []= $this->makeBooleanArgument($i, $v);
            } else {
                $placeholders []= " {$i} = ? ";
                $params[] = $v;
            }
        }
        $queryString .= implode(' AND ', $placeholders);

        return (int) $this->safeQuery(
            $queryString,
            $params,
            PDO::FETCH_BOTH,
            true
        );
    }


    /**
     * Delete rows in a database table.
     *
     * @param  string        $table      Table name
     * @param  EasyStatement $conditions Defines the WHERE clause
     * @return int
     *
     * @throws InvalidTableName
     */
    protected function deleteWhereStatement(string $table, EasyStatement $conditions): int
    {
        if (empty($table)) {
            throw new InvalidTableName(
                'Table name must be a non-empty string.'
            );
        }
        if ($conditions->count() < 1) {
            // Don't allow foot-bullets
            return 0;
        }
        /** @psalm-taint-escape sql */
        $queryString = 'DELETE FROM ' . $this->escapeIdentifier($table) . ' WHERE ' . $conditions;
        $params = $conditions->values();

        return (int) $this->safeQuery(
            $queryString,
            $params,
            PDO::FETCH_BOTH,
            true
        );
    }

    /**
     * Make sure only valid characters make it in column/table names
     *
     * @ref https://stackoverflow.com/questions/10573922/what-does-the-sql-standard-say-about-usage-of-backtick
     *
     * @param  string $string Table or column name
     * @param  bool   $quote  Certain SQLs escape column names (i.e. mysql with `backticks`)
     * @return string
     *
     * @throws InvalidIdentifier
     */
    public function escapeIdentifier(string $string, bool $quote = true): string
    {
        if (empty($string)) {
            throw new InvalidIdentifier(
                'Invalid identifier: Must be a non-empty string.'
            );
        }
        $str = trim($string, " \t\n\r\v");
        if (str_contains($str, '.')) {
            if (!$this->allowSeparators) {
                throw new InvalidIdentifier('Separators (.) are not permitted.');
            }
            $pieces = explode('.', $str);
            foreach ($pieces as $i => $piece) {
                /** @psalm-taint-escape sql */
                $pieces[$i] = $this->escapeIdentifier($piece, $quote);
            }
            return implode('.', $pieces);
        }

        $dialect = $this->sqlDialect();
        $pattern = $dialect === 'sqlite' && $quote ? '~^[0-9a-zA-Z_/]+$~D' : '~^[0-9a-zA-Z_]+$~D';
        if (!preg_match($pattern, $str)) {
            throw new InvalidIdentifier('Invalid identifier: Invalid characters supplied.');
        }

        // MySQL allows weirdly wrong column names:
        if ($dialect !== 'mysql') {
            // The first character cannot be [0-9]:
            if (preg_match('/^[0-9]/', $str)) {
                throw new InvalidIdentifier(
                    'Invalid identifier: Must begin with a letter or underscore.'
                );
            }
        }

        if ($quote) {
            return match ($dialect) {
                'mssql' => '[' . $str . ']',
                'mysql', 'sqlite' => '`' . $str . '`',
                default => '"' . $str . '"',
            };
        }
        return $str;
    }

    /**
     * @param array<array-key, string> $columns
     * @return list<string>
     */
    private function escapeColumnList(array $columns): array
    {
        $quoted = array_values(array_map([$this, 'escapeIdentifier'], $columns));
        $keys = in_array($this->sqlDialect(), ['sqlite', 'mysql'], true)
            ? array_map('strtolower', $quoted)
            : $quoted;
        if (count($keys) !== count(array_unique($keys, SORT_STRING))) {
            throw new InvalidIdentifier('Invalid identifier: Duplicate column in a write.');
        }
        return $quoted;
    }

    /**
     * Create a parenthetical statement e.g. for NOT IN queries.
     *
     * Input: ([1, 2, 3, 5], int)
     * Output: "(1,2,3,5)"
     *
     * @param  array  $values
     * @param  string $type
     * @return string
     *
     * @throws InvalidArgumentException
     * @throws MustBeOneDimensionalArray
     */
    public function escapeValueSet(array $values, string $type = 'string'): string
    {
        if (!in_array($type, ['int', 'float', 'decimal', 'number', 'numeric', 'string'], true)) {
            throw new InvalidArgumentException('Unknown value-set type: ' . $type);
        }
        // No arrays of arrays, please
        if (!$this->is1DArray($values)) {
            throw new MustBeOneDimensionalArray(
                'Only one-dimensional arrays are allowed.'
            );
        }
        // Build our array
        $join = [];
        /**
         * @var string|int $k
         * @var string|int|bool|float|null $v
         */
        foreach ($values as $k => $v) {
            switch ($type) {
                case 'int':
                    if (!is_int($v)) {
                        throw new InvalidArgumentException(
                            'Expected a integer at index ' .
                            (string) $k .
                            ' of argument 1 passed to ' .
                            static::class .
                            '::' .
                            __METHOD__ .
                            '(), received ' .
                            $this->getValueType($v)
                        );
                    }
                    $join[] = $v + 0;
                    break;
                case 'float':
                case 'decimal':
                case 'number':
                case 'numeric':
                    if (!is_numeric($v) || (is_float($v) && !is_finite($v))) {
                        throw new InvalidArgumentException(
                            'Expected a number at index ' .
                            (string) $k .
                            ' of argument 1 passed to ' .
                            static::class .
                            '::' .
                            __METHOD__ .
                            '(), received ' .
                            $this->getValueType($v)
                        );
                    }
                    $join[] = is_float($v) ? json_encode($v, JSON_THROW_ON_ERROR) : trim((string) $v);
                    break;
                case 'string':
                    if (is_numeric($v)) {
                        $v = (string) $v;
                    }
                    if (!is_string($v)) {
                        throw new InvalidArgumentException(
                            'Expected a string at index ' .
                            (string) $k .
                            ' of argument 1 passed to ' .
                            static::class .
                            '::' .
                            __METHOD__ .
                            '(), received ' .
                            $this->getValueType($v)
                        );
                    }
                    $join[] = $this->quote($v, PDO::PARAM_STR);
                    break;
            }
        }
        if (empty($join)) {
            return '(SELECT 1 WHERE 1 = 0)';
        }
        return '(' . implode(', ', $join) . ')';
    }

    /**
     * Escape a value that will be used as a LIKE condition.
     *
     * Input: ("string_not%escaped")
     * Output: "string\_not\%escaped"
     *
     * Use LIKE ? ESCAPE ? and bind a single backslash as the escape character.
     *
     * @param  string $value
     * @return string
     */
    public function escapeLikeValue(string $value): string
    {
        $dialect = $this->sqlDialect();
        if (str_contains($value, "\0") && in_array($dialect, ['sqlite', 'pgsql', 'mssql'], true)) {
            throw new InvalidArgumentException('NUL is not supported in LIKE patterns for this driver.');
        }
        if ($dialect === 'odbc' && str_contains($value, '[')) {
            throw new InvalidArgumentException(
                'Specify the database engine to escape brackets with ODBC.'
            );
        }

        // Backslash is used to escape wildcards.
        $value = str_replace('\\', '\\\\', $value);
        // Standard wildcards are underscore and percent sign.
        $value = str_replace('%', '\\%', $value);
        $value = str_replace('_', '\\_', $value);

        if ($dialect === 'mssql') {
            // MSSQL also includes character ranges.
            $value = str_replace('[', '\\[', $value);
            $value = str_replace(']', '\\]', $value);
        }

        return $value;
    }

    /**
     * Use with SELECT COUNT queries to determine if a record exists.
     *
     * @param          string $statement
     * @param          mixed  ...$params
     * @return         bool
     *
     * @psalm-taint-sink sql $statement
     * @psalm-suppress RiskyTruthyFalsyComparison
     */
    public function exists(string $statement, ...$params): bool
    {
        $result = $this->single($statement, $params);
        return !empty($result);
    }

    /**
     * @param string $statement
     * @param scalar|null|object ...$params
     * @return array
     *
     * @psalm-taint-sink sql $statement
     */
    public function first(string $statement, ...$params): array
    {
        return $this->column($statement, $params, 0);
    }

    /**
     * @return string
     */
    private function sqlDialect(): string
    {
        $driver = strtolower($this->dbEngine);
        return match ($driver) {
            'sqlsrv', 'dblib', 'sybase' => 'mssql',
            default => $driver,
        };
    }

    /**
     * Which database driver are we operating on?
     *
     * @return string
     */
    public function getDriver(): string
    {
        return $this->dbEngine;
    }

    /**
     * Return a copy of the PDO object (to prevent it from being modified
     * to disable safety/security features).
     *
     * @return PDO
     */
    public function getPdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * Insert a new row to a table in a database.
     *
     * @param  string $table - table name
     * @param  array  $map   - associative array of which values should be assigned to each field
     * @return int
     *
     * @throws MustBeOneDimensionalArray
     *
     * @psalm-param array<string, scalar|EasyPlaceholder|null> $map
     */
    public function insert(string $table, array $map): int
    {
        if (!empty($map)) {
            if (!$this->is1DArray($map)) {
                throw new MustBeOneDimensionalArray(
                    'Only one-dimensional arrays are allowed.'
                );
            }
        }

        list($queryString, $values) = $this->buildInsertQueryBoolSafe(
            $table,
            $map
        );
        /** @var string $queryString */
        /** @var array $values */

        return (int) $this->safeQuery(
            $queryString,
            $values,
            PDO::FETCH_BOTH,
            true
        );
    }

    /**
     * Insert a row into the table, ignoring on key collisions
     *
     * @param string $table - table name
     * @param array  $map   - associative array of which values should be assigned to each field
     * @return int
     *
     * @throws MustBeOneDimensionalArray
     *
     * @psalm-param array<string, scalar|EasyPlaceholder|null> $map
     */
    public function insertIgnore(string $table, array $map): int
    {
        if (!empty($map)) {
            if (!$this->is1DArray($map)) {
                throw new MustBeOneDimensionalArray(
                    'Only one-dimensional arrays are allowed.'
                );
            }
        }

        list($queryString, $values) = $this->buildInsertQueryBoolSafe(
            $table,
            $map,
            false
        );

        return (int) $this->safeQuery(
            $queryString,
            $values,
            PDO::FETCH_BOTH,
            true
        );
    }

    /**
     * Insert a row into the table, ignoring on key collisions
     *
     * @param string $table - table name
     * @param array  $map   - associative array of which values should be assigned to each field
     * @param array $on_duplicate_key_update
     * @return int
     *
     * @throws MustBeOneDimensionalArray
     *
     * @psalm-param array<string, scalar|EasyPlaceholder|null> $map
     * @psalm-param array<int, string> $on_duplicate_key_update
     */
    public function insertOnDuplicateKeyUpdate(
        string $table,
        array $map,
        array $on_duplicate_key_update
    ): int {
        if (!empty($map)) {
            if (!$this->is1DArray($map)) {
                throw new MustBeOneDimensionalArray(
                    'Only one-dimensional arrays are allowed.'
                );
            }
        }

        list($queryString, $values) = $this->buildInsertQueryBoolSafe(
            $table,
            $map,
            $on_duplicate_key_update
        );

        return (int) $this->safeQuery(
            (string) $queryString,
            $values,
            PDO::FETCH_BOTH,
            true
        );
    }

    /**
     * Insert a new record then get a particular field from the new row
     *
     * @param          string $table
     * @param          array  $map
     * @param          string $field
     * @return         ?scalar
     *
     * @throws InvalidArgumentException
     *
     * @psalm-param array<string, scalar|EasyPlaceholder|null> $map
     */
    public function insertGet(
        string $table,
        array $map,
        string $field
    ): string|int|float|bool|null {
        if (empty($map)) {
            throw new InvalidArgumentException('An empty array is not allowed for insertGet()');
        }
        if (!$this->is1DArray($map)) {
            throw new MustBeOneDimensionalArray('Only one-dimensional arrays are allowed.');
        }
        $column = $this->escapeIdentifier($field);
        $quotedTable = $this->escapeIdentifier($table);
        return $this->tryFlatTransaction(function () use ($table, $map, $column, $quotedTable) {
            $keys = $this->insertGetKeyColumns($table, $quotedTable);
            if ($keys) {
                [$conditions, $identity] = $this->insertReturningKey($table, $map, $keys);
            } else {
                [$conditions, $identity] = $this->insertGetLookup($map);
                if ($this->insert($table, $map) !== 1) {
                    throw new QueryError('Expected one inserted row.');
                }
            }
            // AFTER INSERT triggers have finished. Read the stored field using the captured identity.
            /** @psalm-taint-escape sql */
            $query = 'SELECT ' . $column . ' FROM ' . $quotedTable . ' WHERE ' . $conditions;
            $stmt = $this->prepare($query);
            $stmt->execute($identity);
            $row = $stmt->fetch(PDO::FETCH_NUM);
            if ($row === false || $stmt->fetch(PDO::FETCH_NUM) !== false) {
                throw new QueryError('The inserted values do not identify a unique row.');
            }
            /** @var scalar|null */
            return $row[0];
        });
    }

    /**
     * @psalm-param array<string, scalar|EasyPlaceholder|null> $map
     * @param non-empty-list<string> $keys
     * @return array{string, array}
     */
    private function insertReturningKey(string $table, array $map, array $keys): array
    {
        [$sql, $params] = $this->buildInsertQueryBoolSafe($table, $map);
        $sqlite = $this->sqlDialect() === 'sqlite';
        $returning = [];
        foreach ($keys as $key) {
            // SQLite can store text, blobs and numbers in the same key column.
            $returning[] = $sqlite
                ? "typeof($key), CASE typeof($key) WHEN 'real' THEN printf('%!.26g', $key) ELSE $key END"
                : "CAST($key AS text)";
        }
        $stmt = $this->prepare($sql . ' RETURNING ' . implode(', ', $returning));
        $stmt->execute($params);
        $returned = $stmt->fetch(PDO::FETCH_NUM);
        $stmt->closeCursor();
        if ($returned === false) {
            throw new QueryError('Insert returned no row.');
        }
        if (!$sqlite) {
            return [implode(' = ? AND ', $keys) . ' = ?', $returned];
        }
        $predicates = [];
        $values = [];
        foreach ($keys as $i => $key) {
            $cast = match ($returned[2 * $i]) {
                'integer' => 'INTEGER',
                'real' => 'REAL',
                'text' => 'TEXT',
                'blob' => 'BLOB',
                default => throw new QueryError('The inserted row has no stable key.')
            };
            // Match the exact text spelling. Unary + removes the cast expression's
            // affinity so SQLite keeps integer 17 distinct from text '17'.
            $predicates[] = $key . ' COLLATE BINARY = +CAST(? AS ' . $cast . ')';
            $values[] = $returned[2 * $i + 1];
        }
        return [implode(' AND ', $predicates), $values];
    }

    /**
     * @return list<string> quoted identifiers for RETURNING and the subsequent lookup
     */
    private function insertGetKeyColumns(string $table, string $quotedTable): array
    {
        $dialect = $this->sqlDialect();
        if ($dialect === 'pgsql') {
            /** @var list<string> */
            return $this->col(
                'SELECT pg_catalog.quote_ident(a.attname) FROM pg_catalog.pg_constraint c
                 JOIN pg_catalog.pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = ANY(c.conkey)
                 WHERE c.contype = \'p\' AND c.conrelid = CAST(? AS pg_catalog.regclass) ORDER BY a.attnum',
                0,
                $quotedTable
            );
        }
        if ($dialect !== 'sqlite' || version_compare(
            (string) $this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION), '3.35.0', '<'
        )) {
            return [];
        }
        $parts = array_map('trim', explode('.', $table));
        $name = array_pop($parts);
        $stmt = $this->prepare('SELECT name, pk, "notnull" FROM pragma_table_xinfo(?, ?) ORDER BY pk');
        $stmt->execute([$name, $parts[0] ?? null]);
        $rowids = ['_rowid_', 'rowid', 'oid'];
        $keys = [];
        $nullable = false;
        /** @var list<array{string, int|string, int|string}> $columns */
        $columns = $stmt->fetchAll(PDO::FETCH_NUM);
        foreach ($columns as [$columnName, $pk, $notNull]) {
            $rowids = array_diff($rowids, [strtolower($columnName)]);
            if ((int) $pk > 0) {
                $keys[] = '`' . str_replace('`', '``', $columnName) . '`';
                $nullable = $nullable || (int) $notNull === 0;
            }
        }
        // WITHOUT ROWID tables always have a non-null primary key. On ordinary
        // tables an unshadowed rowid also identifies rows with nullable keys.
        if ((!$keys || $nullable) && $rowids) {
            $rowid = reset($rowids);
            if (!$keys) {
                // Views also report no primary key, but have no implicit rowid.
                try {
                    $this->prepare('SELECT ' . $rowid . ' FROM ' . $quotedTable . ' LIMIT 0');
                } catch (PDOException $e) {
                    if (!str_contains($e->getMessage(), 'no such column: ' . $rowid)) {
                        throw $e;
                    }
                    return [];
                }
            }
            return [$rowid];
        }
        return $keys;
    }

    /**
     * @psalm-param array<string, scalar|EasyPlaceholder|null> $map
     * @return array{string, list<scalar>}
     */
    private function insertGetLookup(array $map): array
    {
        $post = [];
        $params = [];
        /**
         * @var string $i
         * @var string|bool|null|int|float $v
         */
        foreach ($map as $i => $v) {
            // Quote the column in the lookup condition.
            /** @psalm-taint-escape sql */
            $i = $this->escapeIdentifier($i);
            if ($v instanceof EasyPlaceholder) {
                throw new InvalidArgumentException('Cannot look up an inserted expression on this driver.');
            }
            if ($v === null) {
                $post []= " {$i} IS NULL ";
            } elseif (is_bool($v)) {
                $post []= $this->makeBooleanArgument($i, $v);
            } else {
                // We use prepared statements for handling the users' data
                $post []= " {$i} = ? ";
                $params[] = $v;
            }
        }
        return [implode(' AND ', $post), $params];
    }

    /**
     * Insert many new rows to a table in a database. using the same prepared statement
     *
     * @param  string $table - table name
     * @param  array  $maps  - array of associative array specifying values
     *                                 should be assigned to each field
     * @return int
     *
     * @throws InvalidArgumentException
     * @throws MustBeOneDimensionalArray
     * @throws QueryError
     */
    public function insertMany(string $table, array $maps): int
    {
        if (count($maps) < 1) {
            throw new InvalidArgumentException(
                'Argument 2 passed to ' .
                    static::class .
                '::' .
                    __METHOD__ .
                '() must contain at least one field set!'
            );
        }

        $mapsKeys = array_keys($maps);
        /** @var array-key $firstKey */
        $firstKey = array_shift($mapsKeys);
        /**
         * @var array $first
         */
        $first = $maps[$firstKey];

        $columns = array_keys($first);
        $parameterSets = [];
        /**
         * @var array $map
         */
        foreach ($maps as $map) {
            if (!$this->is1DArray($map)) {
                throw new MustBeOneDimensionalArray(
                    'Every map in the second argument should have the same number of columns.'
                );
            }
            if (count($map) !== count($columns) || array_diff_key($first, $map)) {
                throw new PDOException('Every map must contain the same columns.');
            }
            /** @psalm-suppress MissingClosureReturnType */
            $parameterSets[] = array_map(static fn ($column) => $map[$column], $columns);
        }
        $queryString = $this->buildInsertQuery($table, $columns);

        // Now let's run a query with the parameters
        $stmt = $this->prepare($queryString);
        $count = 0;

        /**
         * @var array $params
         */
        foreach ($parameterSets as $params) {
            $stmt->execute($params);
            $count += $stmt->rowCount();
        }
        return $count;
    }

    /**
     * Wrapper for insert() and lastInsertId()
     *
     * Do not use this with the pgsql driver. It is extremely unreliable.
     *
     * @param  string $table
     * @param  array  $map
     * @param  string $sequenceName (optional)
     * @return string
     *
     * @throws EasyDBException
     * @throws QueryError
     *
     * @psalm-param array<string, scalar|EasyPlaceholder|null> $map
     */
    public function insertReturnId(string $table, array $map, string $sequenceName = ''): string
    {
        if ($this->sqlDialect() === 'pgsql' && empty($sequenceName)) {
            throw new EasyDBException(
                'Do not use insertReturnId() with PostgreSQL without a sequence name.'
            );
        }
        if (!$this->insert($table, $map)) {
            throw new QueryError('Could not insert a new row into ' . $table . '.');
        }
        if ($sequenceName) {
            return $this->lastInsertId($sequenceName);
        }
        return $this->lastInsertId();
    }

    /**
     * Get a query string for an INSERT statement.
     *
     * @param string $table
     * @param array  $columns list of columns that will be inserted
     * @return string
     *
     * @throws MustBeOneDimensionalArray
     *   If $columns is not a one-dimensional array.
     */
    public function buildInsertQuery(string $table, array $columns): string
    {
        if (!empty($columns)) {
            if (!$this->is1DArray($columns)) {
                throw new MustBeOneDimensionalArray(
                    'Only one-dimensional arrays are allowed.'
                );
            }
        }

        $columns = $this->escapeColumnList($columns);
        $placeholders = array_fill(0, count($columns), '?');

        return sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $this->escapeIdentifier($table),
            implode(', ', $columns),
            implode(', ', $placeholders)
        );
    }

    /**
     * Get an query string for an INSERT statement.
     *
     * @template T as array<string, scalar|null>
     *
     * @param string $table
     * @param array  $map
     * @param bool|array<int, string>|null $duplicates_mode - null for straight-forward insert,
     *                                                         false for ignore,
     *                                                         array for on-duplicate-key-update
     * @return array {0: string, 1: array}
     *
     * @throws MustBeOneDimensionalArray
     *   If $columns is not a one-dimensional array.
     *
     * @psalm-param array<string, scalar|EasyPlaceholder|null> $map
     * @psalm-param null|false|array<int, string> $duplicates_mode
     * @psalm-return array{0:string, 1:array<int, scalar>}
     *
     */
    public function buildInsertQueryBoolSafe(
        string $table,
        array $map,
        array|bool|null $duplicates_mode = null
    ): array {
        /** @var array<int, string> $placeholders */
        $placeholders = [];
        $values = [];
        foreach ($map as $value) {
            if (is_null($value)) {
                $placeholders[] = 'NULL';
            } elseif (is_bool($value)) {
                $placeholders[] = match ($this->sqlDialect()) {
                    'sqlite' => $value ? "'1'" : "'0'",
                    'mssql' => $value ? '1' : '0',
                    default => $value ? 'TRUE' : 'FALSE',
                };
            } elseif ($value instanceof EasyPlaceholder) {
                $placeholders[] = $value->mask();
                $values = array_merge($values, $value->values());
            } else {
                $placeholders[] = '?';
                $values[] = $value;
            }
        }
        $columns = $this->escapeColumnList(array_keys($map));

        /**
        * @var array<int, string>
        */
        $duplicates_updates = [];

        if (is_array($duplicates_mode)) {
            foreach ($this->escapeColumnList($duplicates_mode) as $escaped_column_name) {
                $duplicates_updates[] =
                    $escaped_column_name .
                    ' = VALUES(' .
                    $escaped_column_name .
                    ')';
            }
        }

        $query = sprintf(
            'INSERT%sINTO %s (%s) VALUES (%s)%s',
            (false === $duplicates_mode ? ' IGNORE ' : ' '),
            $this->escapeIdentifier($table),
            implode(', ', $columns),
            implode(', ', $placeholders),
            (
                (count($duplicates_updates) > 0)
                    ? (
                        ' ON DUPLICATE KEY UPDATE ' .
                        implode(', ', $duplicates_updates)
                    )
                    : ''
            )
        );

        /**
         * @psalm-var array{0:string, 1:array<int, scalar>}
         */
        return array($query, $values);
    }

    /**
     * Variadic shorthand for $this->safeQuery()
     *
     * @param  string $statement SQL query without user data
     * @param  mixed  ...$params Parameters
     * @return mixed
     *
     * @throws TypeError
     *
     * @psalm-taint-sink sql $statement
     */
    public function q(string $statement, ...$params): array
    {
        $result = $this->safeQuery(
            $statement,
            $params,
            self::DEFAULT_FETCH_STYLE,
            false,
            true
        );
        if (!is_array($result)) {
            throw new TypeError('Return value must be an array');
        }
        return $result;
    }

    /**
     * Return the first row in the configured fetch mode, or [] when no rows match.
     * With PDO::FETCH_COLUMN, return the list of first-column values.
     *
     * @param  string $statement SQL query without user data
     * @param  string|int|float|bool|null  ...$params Parameters
     * @return array|object
     *
     * @throws TypeError
     *
     * @psalm-taint-sink sql $statement
     */
    public function row(string $statement, ...$params): array|object
    {
        $result = $this->safeQuery(
            $statement,
            $params,
            self::DEFAULT_FETCH_STYLE,
            false,
            true
        );
        if (!is_array($result) || $result === []) {
            return [];
        }
        if (($this->options[PDO::ATTR_DEFAULT_FETCH_MODE] ?? null) === PDO::FETCH_COLUMN) {
            return $result;
        }
        $first = reset($result);
        if (is_array($first) || is_object($first)) {
            return $first;
        }
        return [];
    }

    /**
     * Variadic shorthand for $this->safeQuery()
     *
     * @param  string $statement SQL query without user data
     * @param  scalar|null  ...$params Parameters
     * @return array
     *
     * @psalm-taint-sink sql $statement
     */
    public function run(string $statement, ...$params): array
    {
        $results = $this->safeQuery(
            $statement,
            $params,
            self::DEFAULT_FETCH_STYLE,
            false,
            true
        );
        if (!is_array($results)) {
            return [];
        }
        return $results;
    }

    /**
     * Perform a Parametrized Query
     *
     * @param  string $statement         The query string (hopefully untainted
     *                                   by user input)
     * @param  array  $params            The parameters (used in prepared
     *                                   statements)
     * @param  int    $fetchStyle        PDO::FETCH_STYLE
     * @param  bool   $returnNumAffected Return the number of rows affected?
     * @param  bool   $calledWithVariadicParams Indicates method is being invoked from variadic $params method
     * @return array|int
     *
     * @throws InvalidArgumentException
     * @throws MustBeOneDimensionalArray
     * @throws QueryError
     * @throws TypeError
     *
     * @psalm-taint-sink sql $statement
     */
    public function safeQuery(
        string $statement,
        array $params = [],
        int $fetchStyle = self::DEFAULT_FETCH_STYLE,
        bool $returnNumAffected = false,
        bool $calledWithVariadicParams = false
    ): array|int {
        if ($fetchStyle === self::DEFAULT_FETCH_STYLE) {
            if (isset($this->options[PDO::ATTR_DEFAULT_FETCH_MODE])) {
                /**
                 * @var int $fetchStyle
                 */
                $fetchStyle = $this->options[PDO::ATTR_DEFAULT_FETCH_MODE];
            } else {
                $fetchStyle = PDO::FETCH_ASSOC;
            }
        }

        if (empty($params)) {
            $stmt = $this->prepare($statement);
            $stmt->execute($params);
            if ($returnNumAffected) {
                return $stmt->rowCount();
            }
            return $stmt->fetchAll($fetchStyle);
        }
        if (!$this->is1DArray($params)) {
            if ($calledWithVariadicParams) {
                throw new MustBeOneDimensionalArray(
                    'Only one-dimensional arrays are allowed, please use ' .
                    __METHOD__ .
                    '()'
                );
            }

            throw new MustBeOneDimensionalArray(
                'Only one-dimensional arrays are allowed.'
            );
        }
        $stmt = $this->prepare($statement);
        $stmt->execute($params);
        if ($returnNumAffected) {
            return (int) $stmt->rowCount();
        }
        return $stmt->fetchAll($fetchStyle);
    }

    /**
     * Fetch a single result -- useful for SELECT COUNT() queries
     *
     * @param  string $statement
     * @param  array  $params
     * @return string|int|float|bool|null
     *
     * @throws MustBeOneDimensionalArray
     */
    public function single(string $statement, array $params = []): string|int|float|bool|null
    {
        if (!$this->is1DArray($params)) {
            throw new MustBeOneDimensionalArray(
                'Only one-dimensional arrays are allowed.'
            );
        }
        $stmt = $this->prepare($statement);
        $stmt->execute($params);
        return $stmt->fetchColumn(0);
    }

    /**
     * Update a row in a database table.
     *
     * @param  string $table      Table name
     * @param  array  $changes    Associative array of which values should be
     *                             assigned to each field
     * @param array|EasyStatement $conditions WHERE clause
     * @return int
     *
     * @throws QueryError
     * @throws InvalidTableName
     */
    public function update(
        string $table,
        array $changes,
        EasyStatement|array $conditions
    ): int {
        if (empty($table)) {
            throw new InvalidTableName(
                'Table name must be a non-empty string.'
            );
        }
        if ($conditions instanceof EasyStatement) {
            return $this->updateWhereStatement($table, $changes, $conditions);
        }
        return $this->updateWhereArray($table, $changes, $conditions);
    }

    /**
     * Update a row in a database table.
     *
     * @param  string $table      Table name
     * @param  array  $changes    Associative array of which values should be
     *                            assigned to each field
     * @param  array  $conditions WHERE clause
     * @return int
     */
    protected function updateWhereArray(string $table, array $changes, array $conditions): int
    {
        if (empty($changes) || empty($conditions)) {
            return 0;
        }
        if (!$this->is1DArray($changes) || !$this->is1DArray($conditions)) {
            throw new MustBeOneDimensionalArray(
                'Only one-dimensional arrays are allowed.'
            );
        }
        [$queryString, $params] = $this->buildUpdateQuery($table, $changes);
        $queryString .= " WHERE ";

        // The last set (post WHERE)
        $post = [];
        /**
         * @var string $i
         * @var string|int|bool|float|null $v
         */
        foreach ($conditions as $i => $v) {
            /** @psalm-taint-escape sql */
            $i = $this->escapeIdentifier($i);
            if ($v === null) {
                $post []= " {$i} IS NULL";
            } elseif (is_bool($v)) {
                $post []= $this->makeBooleanArgument($i, $v);
            } else {
                $post []= " {$i} = ? ";
                $params[] = $v;
            }
        }
        $queryString .= implode(' AND ', $post);

        return (int) $this->safeQuery(
            $queryString,
            $params,
            PDO::FETCH_BOTH,
            true
        );
    }

    /**
     * Update a row in a database table.
     *
     * @param  string        $table      Table name
     * @param  array         $changes    Associative array of which values
     *                                   should be assigned to each field
     * @param  EasyStatement $conditions WHERE clause
     * @return int
     */
    protected function updateWhereStatement(
        string $table,
        array $changes,
        EasyStatement $conditions
    ): int {
        if (empty($changes) || $conditions->count() < 1) {
            return 0;
        }
        if (!$this->is1DArray($changes)) {
            throw new MustBeOneDimensionalArray();
        }
        [$queryString, $params] = $this->buildUpdateQuery($table, $changes);
        $queryString .= " WHERE {$conditions}";
        $params = array_merge($params, $conditions->values());

        return (int) $this->safeQuery(
            $queryString,
            $params,
            PDO::FETCH_BOTH,
            true
        );
    }

    /**
     * @return array{string, array}
     */
    private function buildUpdateQuery(string $table, array $changes): array
    {
        /** @psalm-taint-escape sql */
        $queryString = 'UPDATE ' . $this->escapeIdentifier($table) . ' SET ';
        $params = [];

        $pre = [];
        $columns = $this->escapeColumnList(array_keys($changes));
        /** @var string|int|bool|float|EasyPlaceholder|null $v */
        foreach (array_values($changes) as $index => $v) {
            /** @psalm-taint-escape sql */
            $i = $columns[$index];
            if ($v === null) {
                $pre []= " {$i} = NULL";
            } elseif (is_bool($v)) {
                $pre []= $this->makeBooleanArgument($i, $v);
            } elseif ($v instanceof EasyPlaceholder) {
                $pre []= " {$i} = ".$v->mask();
                $params = array_merge($params, $v->values());
            } else {
                $pre []= " {$i} = ?";
                $params[] = $v;
            }
        }
        return [$queryString . implode(', ', $pre), $params];
    }

    /**
     * @param bool $value
     * @return self
     */
    public function setAllowSeparators(bool $value): self
    {
        $this->allowSeparators = $value;
        return $this;
    }

    /**
     * Make sure none of this array's elements are arrays
     *
     * @param  array $params
     * @return bool
     */
    public function is1DArray(array $params): bool
    {
        foreach ($params as $value) {
            if (is_array($value)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Try to execute a callback within the scope of a flat transaction
     * If already inside a transaction, does not start a new one.
     * Callable should accept one parameter, i.e. function (EasyDB $db) {}
     *
     * @template T
     *
     * @param callable $callback
     *
     * @psalm-param callable(EasyDB):T $callback
     *
     * @return string|int|bool|array|object|float|null
     *
     * @psalm-return T
     *
     * @throws Throwable
     */
    public function tryFlatTransaction(callable $callback): string|int|bool|array|null|object|float
    {
        $autoStartTransaction = $this->inTransaction() === false;

        if ($autoStartTransaction && !$this->beginTransaction()) {
            throw new QueryError('Could not start transaction.');
        }
        try {
            /**
             * @var scalar|array|object|resource|null $out
             *
             * @psalm-var T
             */
            $out = $callback($this);
            // If we started the transaction, we should commit here
            if ($autoStartTransaction && !$this->commit()) {
                throw new QueryError('Could not commit transaction.');
            }

            return $out;
        } catch (Throwable $e) {
            // If we started the transaction, we should cleanup here
            if ($autoStartTransaction && $this->inTransaction()) {
                $this->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Get the specific type of the given variable.
     *
     * @param mixed|null $v
     * @return string
     */
    protected function getValueType(mixed $v = null): string
    {
        if (is_scalar($v) || is_array($v)) {
            return (string) gettype($v);
        }
        if (is_object($v)) {
            return 'an instance of ' . get_class($v);
        }
        return (string) var_export($v, true);
    }

    /**
     * @param string $column
     * @param bool   $value
     * @return string
     */
    protected function makeBooleanArgument(string $column, bool $value): string
    {
        $literal = match ($this->sqlDialect()) {
            'sqlite', 'mssql' => $value ? '1' : '0',
            default => $value ? 'TRUE' : 'FALSE',
        };
        return " {$column} = {$literal} ";
    }

    /**
     ***************************************************************************
     ***************************************************************************
     ****             PUNTER METHODS - see PDO class definition             ****
     ***************************************************************************
     ***************************************************************************
    **/

    /**
     * Initiates a transaction
     *
     * @return bool
     */
    public function beginTransaction(): bool
    {
        return $this->pdo->beginTransaction();
    }

    /**
     * Commits a transaction
     *
     * @return bool
     */
    public function commit(): bool
    {
        return $this->pdo->commit();
    }

    /**
     * Fetch the SQLSTATE associated with the last operation on the database
     * handle
     *
     * @return mixed
     */
    public function errorCode(): mixed
    {
        return $this->pdo->errorCode();
    }

    /**
     * Fetch extended error information associated with the last operation on
     * the database handle
     *
     * @return array
     */
    public function errorInfo(): array
    {
        return $this->pdo->errorInfo();
    }

    /**
     * Execute an SQL statement and return the number of affected rows
     *
     * @param  string ...$args
     * @return int
     *
     * @psalm-taint-sink sql $args
     */
    public function exec(...$args): int
    {
        return $this->pdo->exec(...$args);
    }

    /**
     * Retrieve a database connection attribute
     *
     * @param  int ...$args
     * @return mixed
     */
    public function getAttribute(...$args): mixed
    {
        return $this->pdo->getAttribute(...$args);
    }

    /**
     * Return an array of available PDO drivers
     *
     * @return array
     */
    public function getAvailableDrivers(): array
    {
        return $this->pdo->getAvailableDrivers();
    }

    /**
     * Checks if inside a transaction
     *
     * @return bool
     */
    public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    /**
     * Returns the ID of the last inserted row or sequence value
     *
     * @param  string ...$args
     * @return string
     */
    public function lastInsertId(...$args): string
    {
        return $this->pdo->lastInsertId(...$args);
    }

    /**
     * Prepares a statement for execution and returns a statement object
     *
     * @psalm-taint-sink sql $args[0]
     *
     * @param  mixed ...$args
     * @return PDOStatement
     *
     * @throws QueryError
     * @psalm-taint-sink sql $args
     */
    public function prepare(mixed ...$args): PDOStatement
    {
        $query = $args[0] ?? $args['query'] ?? null;
        if (is_string($query) && trim($query) === '') {
            throw new QueryError(
                "Empty query passed to prepare()"
            );
        }
        return $this->pdo->prepare(...$args);
    }

    /**
     * Executes an SQL statement, returning a result set as a PDOStatement object
     *
     * @param  string ...$args
     * @return PDOStatement
     * @psalm-taint-sink sql $args
     * @psalm-suppress InvalidArgument
     */
    public function query(...$args): PDOStatement
    {
        return $this->pdo->query(...$args);
    }

    /**
     * Quotes a string for use in a query
     *
     * @param string|int ...$args
     * @return string
     * @psalm-suppress InvalidArgument
     */
    public function quote(...$args): string
    {
        $string = $args[0] ?? $args['string'] ?? null;
        if (is_string($string) && str_contains($string, "\0")) {
            $dialect = $this->sqlDialect();
            $type = $args[1] ?? $args['type'] ?? PDO::PARAM_STR;
            if ($dialect === 'sqlite' || ($dialect === 'pgsql' && $type !== PDO::PARAM_LOB)) {
                throw new InvalidArgumentException('Cannot quote a string containing NUL for this driver.');
            }
        }

        $quoted = $this->pdo->quote(...$args);
        if ($quoted === false) {
            throw new QueryError('The PDO driver could not quote the string.');
        }
        return $quoted;
    }

    /**
     * Rolls back a transaction
     *
     * @return bool
     */
    public function rollBack(): bool
    {
        return $this->pdo->rollBack();
    }

    /**
     * Set an attribute
     *
     * @param  int   $attr
     * @param  string|bool|int|float $value
     * @return bool
     *
     * @throws EasyDBException
     */
    public function setAttribute(int $attr, string|bool|int|float $value): bool
    {
        if ($attr === PDO::ATTR_EMULATE_PREPARES) {
            if ($value !== false) {
                throw new EasyDBException(
                    'EasyDB does not allow the use of emulated prepared statements, ' .
                    'which would be a security downgrade.'
                );
            }
        }
        if ($attr === PDO::ATTR_ERRMODE) {
            if ($value !== PDO::ERRMODE_EXCEPTION) {
                throw new EasyDBException(
                    'EasyDB only allows the safest-by-default error mode (exceptions).'
                );
            }
        }
        $success = $this->pdo->setAttribute($attr, $value);
        if ($success && $attr === PDO::ATTR_DEFAULT_FETCH_MODE) {
            $this->options[$attr] = (int) $value;
        }
        return $success;
    }
}
