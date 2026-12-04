<?php

declare(strict_types=1);

/*
 * This file is part of the Jblab Wide Events Bundle package.
 *
 * Copyright (c) 2026 Julien Bonnier <julien@jblab.io>
 * SPDX-License-Identifier: Apache-2.0
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Jblab\WideEvents\Tests\Integration\DependencyInjection;

use Jblab\WideEvents\Core\Emission\EventEmitterInterface;
use Jblab\WideEvents\Core\Emission\InMemoryEventEmitter;
use Jblab\WideEvents\Core\Event\WideEventContext;
use Jblab\WideEvents\JblabWideEventsBundle;
use Jblab\WideEvents\Messenger\WideEventMiddleware;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;

final class BundleConfigurationTest extends TestCase
{
    public function testTheBundleIsInertWhenDisabled(): void
    {
        $container = $this->container();
        $this->extension()->load([['enabled' => false]], $container);

        $container->compile();

        self::assertFalse($container->has(WideEventContext::class));
    }

    public function testEnabledConfigurationRegistersCoreServices(): void
    {
        $container = $this->container();
        $container->register(InMemoryEventEmitter::class, InMemoryEventEmitter::class);
        $this->extension()->load([
            [
                'enabled' => true,
                'emitter' => InMemoryEventEmitter::class,
                'service' => ['name' => 'orders'],
            ],
        ], $container);

        self::assertTrue($container->hasDefinition('jblab_wide_events.messenger_middleware'));
        self::assertSame('jblab_wide_events.messenger_middleware', (string) $container->getAlias(WideEventMiddleware::class));
        self::assertSame('jblab_wide_events.context', (string) $container->getAlias(WideEventContext::class));
        self::assertFalse($container->getAlias(WideEventContext::class)->isPublic());
        self::assertSame('jblab_wide_events.emitter', (string) $container->getAlias(EventEmitterInterface::class));
        self::assertFalse($container->getAlias(EventEmitterInterface::class)->isPublic());
        $container->compile();

        self::assertTrue($container->isCompiled());
        self::assertSame(['name' => 'orders'], $container->getParameter('jblab_wide_events.service_metadata'));
    }

    public function testEnabledConfigurationRequiresAnEmitter(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('An emitter service must be configured');

        $this->extension()->load([['enabled' => true]], $this->container());
    }

    public function testOpenTelemetryConfigurationRequiresTheOptionalPackage(): void
    {
        if (class_exists(\OpenTelemetry\API\Trace\Span::class)) {
            self::markTestSkipped('The optional OpenTelemetry API is installed.');
        }

        $container = $this->container();
        $container->register(InMemoryEventEmitter::class, InMemoryEventEmitter::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('OpenTelemetry correlation requires');

        $this->extension()->load([
            [
                'enabled'       => true,
                'emitter'       => InMemoryEventEmitter::class,
                'opentelemetry' => ['enabled' => true],
            ],
        ], $container);
    }

    private function extension(): ExtensionInterface
    {
        $extension = (new JblabWideEventsBundle())->getContainerExtension();
        if (!$extension instanceof ExtensionInterface) {
            throw new \LogicException('The wide events bundle must provide a container extension.');
        }

        return $extension;
    }

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());

        return $container;
    }
}
