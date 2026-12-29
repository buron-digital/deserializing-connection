# Deserializing connection

Write plain SQL, get typed DTOs back. One method call executes the query, decodes the database values (like JSON or booleans) and denormalizes the result into your read models through the Symfony serializer – without an ORM, without hydration code and without losing any type information.

[![Latest Stable Version](https://img.shields.io/badge/stable-2.1.0-blue)](https://packagist.org/packages/buron-digital/deserializing-connection)
[![PHP Version Require](https://img.shields.io/badge/php-8.5|8.6-5b5d95)](https://packagist.org/packages/buron-digital/deserializing-connection)
[![codecov](https://codecov.io/gh/buron-digital/deserializing-connection/branch/main/graph/badge.svg?token=BL0JKZYLBG)](https://codecov.io/gh/buron-digital/deserializing-connection)
![Packagist Downloads](https://img.shields.io/packagist/dt/buron-digital/deserializing-connection)
![Packagist License](https://img.shields.io/packagist/l/buron-digital/deserializing-connection)

> [!NOTE]
> Up to version 1.1.1, the package was published as [`digital-craftsman/deserializing-connection`](https://packagist.org/packages/digital-craftsman/deserializing-connection) with the namespace `DigitalCraftsman\DeserializingConnection`. See the [upgrade guide](./UPGRADE.md#renamed-package-and-namespace) for how to switch.
>
> Downloads under the old name:\
> [![Packagist Downloads](https://img.shields.io/packagist/dt/digital-craftsman/deserializing-connection)](https://packagist.org/packages/digital-craftsman/deserializing-connection)

## Why?

Read models are usually built in one of two ways: through an ORM, which loads full entities and a lot of data you don't need, or through raw SQL, which leaves you with untyped arrays and a lot of mapping code. This bundle combines the best of both:

- **Full power of SQL.** Use CTEs, window functions, `jsonb_agg` and everything else your database offers. Load a complete nested read model with a single query instead of N+1 queries.
- **No mapping code.** No `json_decode`, no casting of strings to integers or booleans, no `new User(...)` with array lookups. You describe what you need, the bundle does the rest.
- **Type safe.** All methods are generic. `getOne(class: User::class)` returns a `User` – Psalm and PHPStan know that, and so does your IDE.
- **Transparent.** A Symfony profiler panel shows every query with its parameters inlined (ready to copy and run), the result after every step and the duration of every step.
- **Reliable.** It's a central part of an application, so it's tested thoroughly against a real PostgreSQL database, including mutation testing with 100% MSI.

### Before and after

Without this bundle:

```php
$row = $this->connection->fetchAssociative(
    'SELECT user_id, name, accessible_projects FROM users WHERE user_id = :userId',
    ['userId' => (string) $userId],
);

if ($row === false) {
    throw new UserNotFound($userId);
}

$user = new User(
    userId: UserId::fromString($row['user_id']),
    name: $row['name'],
    accessibleProjects: ProjectIdList::fromArray(
        json_decode($row['accessible_projects'], true, 512, JSON_THROW_ON_ERROR),
    ),
);
```

With this bundle:

```php
$user = $this->deserializingConnection->getOne(
    sql: <<<'SQL'
        SELECT
            user_id AS "userId",
            name,
            accessible_projects AS "accessibleProjects"
        FROM users
        WHERE user_id = :userId
        SQL,
    class: User::class,
    parameters: [
        'userId' => $userId,
    ],
    decoderTypes: [
        'accessibleProjects' => DecoderType::JSON,
    ],
    otherwiseThrow: static fn () => new UserNotFound($userId),
);
```

The DTO itself doesn't need any mapping code. Only value objects like `UserId` define once how they are normalized (see [Normalizers](#normalizers)), and that definition is reused for every query, the API and the database.

## Installation

Requires PHP 8.5 or 8.6, Symfony 7.4 or 8 and Doctrine DBAL 4.

```shell
composer require buron-digital/deserializing-connection
```

The services are registered automatically and can be injected through autowiring. The bundle follows [semantic versioning](https://semver.org). Updates are described in the [upgrade guide](./UPGRADE.md).

## How it works

Every method of the `DeserializingConnection` runs the same pipeline:

1. **Query** – The SQL is executed through the Doctrine DBAL connection with the given parameters and parameter types.
2. **Decode** – Database values are converted into PHP types through [decoder types](#decoder-types) (e.g. a JSON string into an array).
3. **Transform** – Optional [result transformers](#result-transformers) rename keys or compute values that can't be computed in SQL.
4. **Denormalize** – The result is denormalized into the given class through the Symfony serializer.

## Usage

### Deserializing connection

Given the following DTO:

```php
final readonly class User
{
    public function __construct(
        public UserId $userId,
        public string $name,
        public ProjectIdList $accessibleProjects,
    ) {
    }
}
```

The column names in the SQL must match the keys the denormalizer expects. Use aliases like `user_id AS "userId"` for this.

These are the available methods:

| Method | Returns | When nothing is found |
|---|---|---|
| `getOne` | One object | Throws `ElementNotFound` (or a custom exception) |
| `findOne` | One object or `null` | Returns `null` |
| `getOneFromSingleValue` | One object from the first column of the first row | Throws `ElementNotFound` (or a custom exception) |
| `findOneFromSingleValue` | One object from the first column of the first row or `null` | Returns `null` |
| `findArray` | A list of objects (or an array indexed by a custom key) | Returns an empty array |
| `findArrayFromFirstColumn` | A list of objects, one from the first column of every row | Returns an empty array |
| `getOneFromFirstColumn` | One object from the first column of all rows together (e.g. an id list) | Returns the object denormalized from an empty list |
| `findGenerator` | A generator yielding the objects | Yields nothing |

#### Custom exceptions

By default, `getOne` and `getOneFromSingleValue` throw an `ElementNotFound` exception when no result is found. Supply a callable through `otherwiseThrow` to throw your own exception instead:

```php
$user = $this->deserializingConnection->getOne(
    sql: ...,
    class: User::class,
    parameters: [
        'userId' => $userId,
    ],
    otherwiseThrow: static fn () => new UserNotFound($userId),
);
```

#### Single values

Use `getOneFromSingleValue` or `findOneFromSingleValue` when the denormalization needs a single value instead of an associative array, for example for value objects. The single value is the first column of the first row, further rows are ignored:

```php
$duration = $this->deserializingConnection->getOneFromSingleValue(
    sql: <<<'SQL'
        SELECT duration
        FROM projects
        WHERE project_id = :projectId
        SQL,
    class: Duration::class,
    parameters: [
        'projectId' => $projectId,
    ],
);
```

#### First column

The single value methods only use the first row. To use the first column of all rows, there are two methods depending on whether every value becomes an object of its own or all values together become one object:

| Method | Reads | Denormalizes | Result (example) |
|---|---|---|---|
| `getOneFromSingleValue` | First column of the first row | The value | `Duration` |
| `findArrayFromFirstColumn` | First column of all rows | Every value on its own | `list<Duration>` |
| `getOneFromFirstColumn` | First column of all rows | All values together as a list | `ProjectIdList` |

Without them, a list would have to be aggregated into a single value in SQL (e.g. with `jsonb_agg`) and decoded as JSON.

`findArrayFromFirstColumn` denormalizes the first column of every row on its own and returns a list of objects, for example a list of value objects:

```php
$durations = $this->deserializingConnection->findArrayFromFirstColumn(
    sql: <<<'SQL'
        SELECT duration
        FROM projects
        WHERE company_id = :companyId
        SQL,
    class: Duration::class,
    parameters: [
        'companyId' => $companyId,
    ],
);
```

`getOneFromFirstColumn` denormalizes the first column of all rows together as a list into one object. This way an id list comes directly from the database. Without a result, the object is denormalized from an empty list:

```php
$projectIds = $this->deserializingConnection->getOneFromFirstColumn(
    sql: <<<'SQL'
        SELECT project_id
        FROM projects
        WHERE company_id = :companyId
        ORDER BY name
        SQL,
    class: ProjectIdList::class,
    parameters: [
        'companyId' => $companyId,
    ],
);
```

#### Lists

`findArray` returns a list of objects. With `indexedBy`, the list is indexed by a key of your choice:

```php
$usersById = $this->deserializingConnection->findArray(
    sql: 'SELECT user_id AS "userId", name, accessible_projects AS "accessibleProjects" FROM users',
    class: User::class,
    decoderTypes: [
        'accessibleProjects' => DecoderType::JSON,
    ],
    indexedBy: static fn (User $user): string => (string) $user->userId,
);
```

`findGenerator` yields the objects one after another. The query is only executed when the generator is consumed. The rows are fetched, decoded, transformed and denormalized one after another, so PHP only keeps a single row in memory. Therefore, an exception due to an invalid row is only thrown when the row is reached.

By default, the PostgreSQL driver still buffers the raw result of the query outside the memory limit of PHP. For very large results, this can be disabled with the driver option `PDO::ATTR_PREFETCH => 0` on a separate connection. With it, no other query should be executed on the same connection while the generator is consumed.

#### Unused results

All methods of the `DeserializingConnection` and the `DecodingConnection` are marked with `#[\NoDiscard]`. When you call one of them without using the result, PHP emits a warning – most likely a bug, especially for the generator, which wouldn't even run the query. To check whether a row exists, use `DecodingConnection->fetchBool` with an `EXISTS` query instead of `getOne`. If you really don't need the result, use the `(void)` cast.

### Decoder types

Most database drivers return everything that isn't a string, integer or boolean as a string. Decoder types convert those values into the PHP types the denormalizer expects. Define them through `decoderTypes` with the column name as key:

| Decoder type | Result | Result for `null` |
|---|---|---|
| `BOOL` | `bool` | `false` |
| `NULLABLE_BOOL` | `bool` | `null` |
| `INT` | `int` | `false` |
| `NULLABLE_INT` | `int` | `null` |
| `FLOAT` | `float` | `false` |
| `NULLABLE_FLOAT` | `float` | `null` |
| `JSON` | `array` | Exception |
| `NULLABLE_JSON` | `array` | `null` |
| `JSON_WITH_EMPTY_ARRAY_ON_NULL` | `array` | `[]` (useful for `jsonb_agg`, which returns `null` instead of an empty array) |

#### Nested values

Decoder types can also target values nested within a JSON column. Levels are separated with a dot `.` and all items of a list are targeted with `*`. This way a complete nested read model can be loaded with one query:

```php
$companies = $this->deserializingConnection->findArray(
    sql: <<<'SQL'
        SELECT
            companies.name,
            (
                SELECT jsonb_agg(jsonb_build_object(
                    'name', projects.name,
                    'timeEntries', projects.time_entries
                ))
                FROM projects
                WHERE projects.company_id = companies.company_id
            ) AS projects
        FROM companies
        SQL,
    class: CompanyWithProjects::class,
    decoderTypes: [
        'projects' => DecoderType::JSON_WITH_EMPTY_ARRAY_ON_NULL,
        'projects.*.timeEntries.*.hours' => DecoderType::NULLABLE_FLOAT,
    ],
);
```

Parent values are always decoded before the values nested in them, independent of the order in which they are defined. Missing keys and `null` values on the way to the nested value are ignored.

### Result transformers

Some values can't be computed in SQL, for example because they depend on services or information only available at runtime. Result transformers run callbacks on the decoded result before it's denormalized.

Given the following DTO:

```php
final readonly class Company
{
    public function __construct(
        public CompanyId $companyId,
        public CompanyName $name,
        public string $url,
    ) {
    }
}
```

The company id is selected a second time as `url`, denormalized into a `CompanyId` and transformed into the URL of the company:

```php
$company = $this->deserializingConnection->getOne(
    sql: <<<'SQL'
        SELECT
            company_id AS "companyId",
            name,
            company_id AS url
        FROM companies
        WHERE company_id = :companyId
        SQL,
    class: Company::class,
    parameters: [
        'companyId' => $companyId,
    ],
    resultTransformers: [
        ResultTransformer::toTransform(
            key: 'url',
            denormalizeResultToClass: CompanyId::class,
            transformer: fn (CompanyId $companyId): string => $this->router->generate(
                'company_show',
                [
                    'companyId' => (string) $companyId,
                ],
            ),
            isTransformedResultNormalized: false,
        ),
    ],
);
```

There are three variants:

| Factory method | Effect |
|---|---|
| `ResultTransformer::toTransform` | Replaces the value with the result of the transformer. |
| `ResultTransformer::toRename` | Renames the key. |
| `ResultTransformer::toTransformAndRename` | Both of the above. |

The parameters of the transformer:

- `denormalizeResultToClass` – When a class is given, the value is denormalized into it before it's passed to the transformer. `null` values aren't denormalized.
- `transformer` – A closure receiving the value, the array of the current level and the complete result: `fn (mixed $value, array $resultOfLevel, array $result): mixed`.
- `isTransformedResultNormalized` – When `true`, the returned object is normalized again (useful when the transformer returns an object which is denormalized into the DTO afterward).

The key uses the same syntax as the nested decoder types (e.g. `user.projects.*.name`). It's always relative to a single row, so with `findArray` you don't need to start the key with `*`. Additional documentation can be found in the [`ResultTransformerKey`](./src/Serializer/DTO/ResultTransformerKey.php) class.

### Decoding connection

When you only need scalar values or arrays, use the underlying `DecodingConnection`. It wraps the Doctrine DBAL connection and supports the same decoder types:

| Method | Returns |
|---|---|
| `fetchOne` | The first value of the first row (decoded with an optional decoder type) or `null` |
| `fetchAssociative` | The first row as an associative array or `null` |
| `fetchAllAssociative` | All rows as associative arrays (optionally indexed by a column through `indexedBy`) |
| `fetchFirstColumn` | The values of the first column |
| `fetchInt` | An `int`, throws an exception when there isn't exactly one result or it isn't an integer |
| `fetchBool` | A `bool`, throws an exception when there isn't exactly one result or it isn't a boolean |
| `fetchString` | A `string`, throws an exception when there isn't exactly one result or it isn't a string |
| `fetchFloat` | A `float`, throws an exception when there isn't exactly one result or it isn't a float (PDO returns `NUMERIC` as string, so cast it to `DOUBLE PRECISION`) |

### Normalizers

The denormalization is done through the Symfony serializer. DTOs like the `Company` above don't need any configuration: the serializer creates them through their constructor and denormalizes every parameter depending on its type.

Only value objects need to define how they are normalized and denormalized. The easiest way is the [`buron-digital/self-aware-normalizers`](https://github.com/buron-digital/self-aware-normalizers) package, which is required by this bundle. Implement one of its interfaces and the value object is denormalized automatically wherever it's used – in every DTO and every query:

```php
final readonly class CompanyName implements StringNormalizable
{
    public function __construct(
        public string $value,
    ) {
        if (trim($value) === '') {
            throw new CompanyNameMustNotBeEmpty();
        }
    }

    public static function denormalize(string $data): self
    {
        return new self($data);
    }

    public function normalize(): string
    {
        return $this->value;
    }
}
```

There are interfaces for `string`, `int`, `float`, `bool` and `array` values. The same value objects can also be used as Doctrine types. Ids like `CompanyId` can be created through [`buron-digital/ids`](https://github.com/buron-digital/ids), which builds on the same interfaces.

Any other normalizer registered in the Symfony serializer works as well.

### Symfony profiler

When the Symfony profiler is enabled (through `symfony/web-profiler-bundle`), every usage of the `DeserializingConnection`, the `DecodingConnection` and the `ResultSetMappingConnection` is shown in a separate "Deserializing Connection" panel. For every usage it contains:

- The runnable query with all parameters inlined (highlighted like in the Doctrine panel, including a copy button).
- The raw result, the result after decoding, the result after the result transformers and the denormalized objects, each with the duration of the step.
- The configuration (class, decoder types, result transformers), the query duration, the location of the usage and a potential exception including the step in which it happened.

For generators, only the first 100 items of every step are kept for the panel, so that the profiler doesn't keep all items in memory until the end of the request (which would prevent clearing the entity manager from freeing memory with the `ResultSetMappingConnection`). The panel shows how many items were omitted. The duration includes the time of all items.

As the ORM executes the query and hydrates the entities in one step, the usages of the `ResultSetMappingConnection` contain a single step "Query and hydration" with the entities and the duration of both. Its duration is part of the total time, but not of the query time.

The runnable query is rendered with the same parser that Doctrine DBAL uses to expand parameters. Therefore, string literals, comments, casts (`::`), array parameters and escaped question marks (`??` for the JSONB operators of PostgreSQL) are handled the same way as when the query is executed. All values are inlined as string literals, which is how PDO sends parameters to PostgreSQL.

Without the profiler, a null tracer is used, so there is no overhead in production.

Profiling can be disabled (similar to the `profiling` option of the Doctrine DBAL connections), for example when the results are too large:

```php
// config/packages/deserializing_connection.php
namespace Symfony\Component\DependencyInjection\Loader\Configurator;

return App::config([
    'deserializing_connection' => [
        'profiling' => false,
    ],
]);
```

In this case, the null tracer is used, and the panel isn't shown.

### Result set mapping connection

When you need managed entities instead of DTOs (for example to change them afterward), but the query can't be expressed with the finder methods of the repository (joins, JSONB operators, `NOT`, `ORDER BY RANDOM()`, …), the `ResultSetMappingConnection` gets them from native SQL. It builds the result set mapping and the native query of the Doctrine ORM, so only the SQL, the entity class, its table alias and the parameters need to be stated:

```php
$configurations = $this->resultSetMappingConnection->findArray(
    sql: <<<'SQL'
        SELECT push_notification_configuration.*
        FROM push_notification_configuration
        WHERE push_notification_configuration.device_identifier = :deviceIdentifier
            AND NOT push_notification_configuration.user_id = :userId
        SQL,
    entityClass: PushNotificationConfiguration::class,
    alias: 'push_notification_configuration',
    parameters: [
        'deviceIdentifier' => $deviceIdentifier,
        'userId' => $userId,
    ],
);
```

| Method | Returns | When nothing is found |
|---|---|---|
| `getOne` | One entity | Throws `EntityNotFound` (or a custom exception through `otherwiseThrow`) |
| `findOne` | One entity or `null` | Returns `null` |
| `findArray` | A list of entities (or an array indexed by a custom key through `indexedBy`) | Returns an empty array |
| `findGenerator` | A generator yielding the entities | Yields nothing |

`findGenerator` hydrates the entities one after another while the generator is consumed, instead of all at once. The query is only executed when the generator is consumed. The entities stay managed by the entity manager, so when iterating over a lot of entities, clear the entity manager in between to keep the memory usage low.

The SQL must select the wildcard of the alias (like `push_notification_configuration.*`, also quoted as `"push_notification_configuration".*`). Otherwise, an `AliasWildcardMissingInSQL` exception is thrown, as the entity would be hydrated from the wrong columns.

Without a parameter type, the ORM tries to resolve every object parameter as an entity (to use its identifier instead), which is expensive for objects that aren't entities, especially for long id lists. Therefore, the `ResultSetMappingConnection` states the type itself for objects that aren't entities:

- Value objects (like ids) are passed to the DBAL connection as they are, with the type the ORM would infer for them (a string, or the date time type for date times).
- Traversables (like id lists) are passed as list of their items, with the array type the ORM would infer for them. This is only done when the items are scalars or value objects.

Entities, backed enums and traversables containing entities, backed enums, arrays or traversables are still resolved by the ORM. An explicit parameter type is always used as it is.

The `ResultSetMappingConnection` is only registered when `doctrine/orm` is installed.

## Additional documentation

- [Changelog](./CHANGELOG.md)
- [Upgrade guide](./UPGRADE.md)

## Who's behind this

<a href="https://www.buron.digital"><img src="https://raw.githubusercontent.com/buron-digital/deserializing-connection/main/.github/assets/buron-digital-banner.png" alt="Christian Kolb, Buron Digital – Building your digital products. Free initial consultation." width="100%"></a>

<p align="center"><sub><a href="https://www.buron.digital">www.buron.digital</a> · <a href="mailto:info@buron.digital">info@buron.digital</a></sub></p>
