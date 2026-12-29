# Changelog

## 2.1.0

- `DeserializingConnection->findGenerator` fetches, decodes, transforms and denormalizes the rows one after another while the generator is consumed, instead of loading all rows first. PHP only keeps a single row in memory and the first object is available considerably faster. An exception due to an invalid row (e.g. from a decoder type or a result transformer) is therefore only thrown when the row is reached, not before the first object is yielded anymore.
- The profiler only keeps the first 100 items of a generator for every step (raw, decoded, transformed and denormalized), not only for the denormalized objects. The panel shows for every step how many items were omitted. For this, `addRawItem`, `addDecodedItem` and `addTransformedItem` were added to the `Trace` interface and `ProfilingTrace->numberOfOmittedDenormalizedItems` was replaced with `ProfilingTrace->numberOfOmittedItems`. This is only relevant if you use the profiler classes directly.
- Marked everything that isn't meant to be used outside of the bundle as `@internal`: The profiler and dependency injection classes, `ResultTransformers` and `ResultTransformerKey`. They can change in any version.
- Decoder types on the first level and values that already have the correct type are decoded considerably faster.
- Fixed decoder types `FLOAT` and `NULLABLE_FLOAT` rounding values that are already a float to the `precision` of PHP (14 digits by default) and converting infinite values to `false`. They are now returned as they are.
- `DeserializingConnection->findArray` doesn't iterate through the rows for the result transformers anymore when there are none.

## 2.0.1

- Fixed `ResultSetMappingConnection` failing with `Cannot traverse an already closed generator` when a generator is used as a parameter without a type and its items are resolved by the ORM (entities, backed enums, arrays or traversables). Traversables are now only iterated once and always passed on as a list of their items. Their keys aren't passed on anymore, which doesn't change the query.
- The profiler only keeps the first 100 denormalized objects of a generator (`DeserializingConnection->findGenerator` and `ResultSetMappingConnection->findGenerator`), so that it doesn't keep all of them in memory until the end of the request. Before, clearing the entity manager while iterating over `ResultSetMappingConnection->findGenerator` didn't free any memory when the profiler was enabled. The panel shows how many objects were omitted, the duration includes the time of all of them. The duration is now summed up continuously instead of being recalculated from all previous items for every item.

## 2.0.0

- **[Breaking change](./UPGRADE.md#renamed-package-and-namespace)**: Renamed the package from `digital-craftsman/deserializing-connection` to `buron-digital/deserializing-connection` and the namespace from `DigitalCraftsman\DeserializingConnection` to `BuronDigital\DeserializingConnection`. Apart from the names, nothing changed.
- Switched the dependency `digital-craftsman/self-aware-normalizers` to `buron-digital/self-aware-normalizers` (`^2.0.0`).

## 1.1.1

- `ResultSetMappingConnection` states the parameter type for objects that aren't entities, so that the ORM doesn't try to resolve them as entities. Value objects (like ids) are passed to the DBAL connection as they are, traversables (like id lists) as list of their items, both with the type the ORM would infer for them. Entities, backed enums and traversables containing entities, backed enums, arrays or traversables are still resolved by the ORM. The result of the queries doesn't change, but especially long id lists are bound considerably faster.

## 1.1.0

- Added `DecodingConnection->fetchString`, which returns a single string and throws `QueryDidNotReturnExactlyOneResult` or the new `QueryDidNotReturnAString` exception when there is not exactly one value or it isn't a string.
- Added `DecodingConnection->fetchFloat`, which returns a single float and throws `QueryDidNotReturnExactlyOneResult` or the new `QueryDidNotReturnAFloat` exception when there is not exactly one value or it isn't a float. PDO returns `NUMERIC` values as string, so they need to be cast to `DOUBLE PRECISION`.
- Added `DeserializingConnection->findArrayFromFirstColumn`, which denormalizes the first column of every row into an object of its own (like a list of value objects).
- Added `DeserializingConnection->getOneFromFirstColumn`, which denormalizes the first column of all rows together into one object (like an id list). Without a result, the object is denormalized from an empty list.
- Added optional `trace` parameter to `DecodingConnection->fetchFirstColumn`. It's only meant to be used by the `DeserializingConnection`.
- Added `ResultSetMappingConnection` to get managed entities from native SQL through the Doctrine ORM (`findArray`, `findGenerator`, `findOne` and `getOne`). It's only registered as a service when `doctrine/orm` is installed, which is suggested but not required. Its usages are shown in the profiler panel with a single step for the query and the hydration.

## 1.0.0

- First stable release. From now on, the bundle follows semantic versioning and breaking changes are only introduced in major versions.
- Added support for PHP 8.6.
- Dropped support for PHP 8.4.
- Updated `digital-craftsman/self-aware-normalizers` to `^1.4.0` (required for PHP 8.6).
- Updated `doctrine/dbal` to `^4.5`.
- Added `#[\NoDiscard]` to all methods of the `DeserializingConnection` (`getOne`, `findOne`, `getOneFromSingleValue`, `findOneFromSingleValue`, `findArray`, `findGenerator`) and all `fetch*` methods of the `DecodingConnection`. PHP emits a warning when the result isn't used. This is especially relevant for `findGenerator`, as the query is only executed when the generator is consumed.
- Improved README with a clearer description of the value of the bundle and documentation of all options.

## 0.9.0

- Added a Symfony profiler panel showing every usage of the `DeserializingConnection` and `DecodingConnection` with the runnable query, the raw, decoded, transformed and denormalized result, the configuration, the query duration, the location of the usage and a potential exception. The duration is measured for every step (query, decoding, result transformation and denormalization).
- Added `deserializing_connection.profiling` config option (defaults to `true`) to disable profiling and with it the profiler panel.
- Added `doctrine/sql-formatter` as dependency to highlight the query in the profiler panel.
- Added optional `Tracer` constructor parameter to `DeserializingConnection` and `DecodingConnection` (defaults to `NullTracer`).
- Added optional `trace` parameter to `DecodingConnection->fetchOne`, `DecodingConnection->fetchAssociative` and `DecodingConnection->fetchAllAssociative`. It's only meant to be used by the `DeserializingConnection`.

## 0.8.0

- **[Breaking change](./UPGRADE.md#breaking-change-keys-of-decodertypes-must-not-contain-dots-anymore)**: Keys of `decoderTypes` must not contain dots (`.`) anymore, except to target nested values. A dot is now interpreted as a separator between levels. Additionally, keys must not start or end with `*` anymore.
- Added support for nested keys in `decoderTypes` (e.g. `projects.*.timeEntries.*.hours`) with the same key syntax as the result transformers. Parent values are decoded before nested values, independent of the order of definition.
- Added `DecoderTypeKeyLevelIsNotAnArray` exception, which is thrown when a level on the way to a nested value is neither an array nor `null` (e.g. when the parent JSON value wasn't decoded).
- Added optional `otherwiseThrow` parameter to `DeserializingConnection->getOne` and `DeserializingConnection->getOneFromSingleValue` to throw a custom exception instead of `ElementNotFound` when no result is found.

## 0.7.2

- Added missing explicit object check before denormalizing value for result transformer.

## 0.7.1

- Fixed handling of an array in result transformation when it's null. It's ignored now.

## 0.7.0

- Added support for PHP 8.5.
- Dropped support for PHP 8.3.
- Added support for Symfony ^8.0.
- Dropped support for Symfony 7.3 and below. Only the 7.4 LTS version is still supported.

## 0.6.1

- Fixed return type annotation of `DeserializingConnection->findArray` depending on the `indexedBy` parameter.

## 0.6.0

- Added `DecodingConnection->fetchOne`.
- Added `DecodingConnection->fetchFirstColumn`.
- Added additional optional parameter `indexedBy` to `DecodingConnection::fetchAllAssociative`.
- Added `DeserializingConnection->findOneFromSingleValue`.
- Added `DeserializingConnection->getOneFromSingleValue`.
- Added additional optional parameter `indexedBy` to `DeserializingConnection::findArray`.

## 0.5.2

- Updated `digital-craftsman/self-aware-normalizers` to use the first stable version.

## 0.5.1

- Extended the return type and parameter type in `TypedDenormalizer` as it was too narrow to allow all relevant cases.

## 0.5.0

- Added result transformer concept to transform and / or rename properties in the database result after decoding and before denormalization.

## 0.4.0

- Added full support for PHP 8.4 including dependencies.

## 0.3.1

- Allowed for `digital-craftsman/self-aware-normalizers:^0.2.0`.

## 0.3.0

- Replaced own normalizers and doctrine types with the [`digital-craftsman/self-aware-normalizers`](https://github.com/digital-craftsman-de/self-aware-normalizers) package.

## 0.2.1

- Fixed `FloatNormalizableType` that expected a `float` but will receive a `string` from the database instead.

## 0.2.0

- Change name of parameter for denormalize method to `$data`.

## 0.1.0

- Initial release
