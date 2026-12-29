<?php

declare(strict_types=1);

namespace BuronDigital\DeserializingConnection\Profiler;

/**
 * @internal
 */
interface Trace
{
    public function recordRawResult(mixed $rawResult): void;

    public function recordDecodedResult(mixed $decodedResult): void;

    public function recordTransformedResult(mixed $transformedResult): void;

    public function recordDenormalizedResult(mixed $denormalizedResult): void;

    /**
     * Used for generators where the items are fetched and denormalized one after another. Must be called right before an item is fetched,
     * so that the time in between the items (when the generator is paused) isn't part of the duration.
     */
    public function startItemDenormalization(): void;

    /**
     * @param array<string, mixed> $rawItem
     */
    public function addRawItem(array $rawItem): void;

    /**
     * @param array<string, mixed> $decodedItem
     */
    public function addDecodedItem(array $decodedItem): void;

    public function addTransformedItem(array $transformedItem): void;

    public function addDenormalizedItem(object $denormalizedItem): void;

    public function recordException(\Throwable $exception): void;
}
