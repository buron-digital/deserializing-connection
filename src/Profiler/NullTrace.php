<?php

declare(strict_types=1);

namespace BuronDigital\DeserializingConnection\Profiler;

/**
 * @internal
 */
final readonly class NullTrace implements Trace
{
    #[\Override]
    public function recordRawResult(mixed $rawResult): void
    {
    }

    #[\Override]
    public function recordDecodedResult(mixed $decodedResult): void
    {
    }

    #[\Override]
    public function recordTransformedResult(mixed $transformedResult): void
    {
    }

    #[\Override]
    public function recordDenormalizedResult(mixed $denormalizedResult): void
    {
    }

    #[\Override]
    public function startItemDenormalization(): void
    {
    }

    #[\Override]
    public function addRawItem(array $rawItem): void
    {
    }

    #[\Override]
    public function addDecodedItem(array $decodedItem): void
    {
    }

    #[\Override]
    public function addTransformedItem(array $transformedItem): void
    {
    }

    #[\Override]
    public function addDenormalizedItem(object $denormalizedItem): void
    {
    }

    #[\Override]
    public function recordException(\Throwable $exception): void
    {
    }
}
