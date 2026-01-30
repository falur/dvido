<?php

declare(strict_types=1);

namespace App\Application\Container;

use Psr\Container\ContainerInterface;

final readonly class SpiralContainerAdapter implements ContainerInterface
{
    public function __construct(
        private ContainerInterface $container,
    ) {}

    public function get(string $id): mixed
    {
        return $this->container->get($id);
    }

    public function has(string $id): bool
    {
        if ($this->container->has($id)) {
            return true;
        }

        if (!\class_exists($id)) {
            return false;
        }

        $ref = new \ReflectionClass($id);
        if ($ref->isInterface() || $ref->isAbstract()) {
            return false;
        }

        // Only auto-wire application classes through Spiral.
        // Third-party classes (e.g. Nutgram internals) must be resolved
        // by their own container to avoid Spiral injector interference.
        return \str_starts_with($id, 'App\\');
    }
}
