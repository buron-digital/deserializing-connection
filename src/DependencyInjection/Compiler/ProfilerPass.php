<?php

declare(strict_types=1);

namespace BuronDigital\DeserializingConnection\DependencyInjection\Compiler;

use BuronDigital\DeserializingConnection\Profiler\DeserializingConnectionDataCollector;
use BuronDigital\DeserializingConnection\Profiler\ProfilingTracer;
use BuronDigital\DeserializingConnection\Profiler\Tracer;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The traces are only collected when the Symfony profiler is available and profiling isn't disabled through the configuration. Otherwise,
 * the null tracer is used, and the profiler services are removed.
 *
 * @internal
 */
final readonly class ProfilerPass implements CompilerPassInterface
{
    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        if (
            !$container->hasDefinition('profiler')
            || $container->getParameter('deserializing_connection.profiling') === false
        ) {
            $container->removeDefinition(DeserializingConnectionDataCollector::class);

            return;
        }

        $container->setAlias(Tracer::class, ProfilingTracer::class);
    }
}
