<?php declare(strict_types=1);

namespace Danilovl\CacheResponseBundle\EventListener;

use Danilovl\CacheResponseBundle\Attribute\CacheResponseAttribute;
use Danilovl\CacheResponseBundle\Interfaces\CacheKeyFactoryInterface;
use Psr\Cache\CacheItemPoolInterface;
use ReflectionClass;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class KernelControllerListener implements EventSubscriberInterface
{
    public static int $priority = 0;

    public function __construct(
        private readonly CacheItemPoolInterface $cacheItemPool,
        private readonly ContainerInterface $container,
        private readonly bool $enable = true
    ) {}

    public function onKernelController(ControllerEvent $event): void
    {
        if (!$this->enable) {
            return;
        }

        if (!$event->isMainRequest()) {
            return;
        }

        $controllers = $event->getController();
        if (!is_array($controllers)) {
            return;
        }

        [$controller, $method] = $controllers;

        if (!is_object($controller)) {
            return;
        }

        $this->resolve($controller, $method, $event);
    }

    private function resolve(object $controller, string $method, ControllerEvent $event): void
    {
        $attributes = (new ReflectionClass($controller))
            ->getMethod($method)
            ->getAttributes(CacheResponseAttribute::class);

        $attributes = $attributes[0] ?? null;
        if ($attributes === null) {
            return;
        }

        /** @var CacheResponseAttribute $attribute */
        $attribute = $attributes->newInstance();
        $this->handleRequest($event, $attribute);
    }

    private function handleRequest(
        ControllerEvent $event,
        CacheResponseAttribute $cacheResponseAttribute
    ): void {
        $request = $event->getRequest();
        $request->attributes->set(CacheResponseAttribute::REQUEST_ATTRIBUTES_CACHE_USED, false);
        $request->attributes->set(CacheResponseAttribute::REQUEST_ATTRIBUTES_CACHE_IGNORE, false);

        if ($cacheResponseAttribute->disableOnQuery) {
            $queryAll = $request->query->all();
            if (count($queryAll) > 0) {
                $request->attributes->set(CacheResponseAttribute::REQUEST_ATTRIBUTES_CACHE_IGNORE, true);

                return;
            }
        }

        if ($cacheResponseAttribute->disableOnRequest) {
            $requestAll = $request->request->all();
            if (count($requestAll) > 0) {
                $request->attributes->set(CacheResponseAttribute::REQUEST_ATTRIBUTES_CACHE_IGNORE, true);

                return;
            }
        }

        if ($cacheResponseAttribute->factory !== null) {
            /** @var CacheKeyFactoryInterface $cacheFactory */
            $cacheFactory = $this->container->get($cacheResponseAttribute->factory);
            $cacheKey = $cacheFactory->getCacheKey();
        } else {
            $cacheKey = $cacheResponseAttribute->getCacheKeyForRequest($request);
        }

        $cashItemPool = $this->cacheItemPool;

        if ($cacheResponseAttribute->cacheAdapter !== null) {
            /** @var CacheItemPoolInterface $cashItemPool */
            $cashItemPool = $this->container->get($cacheResponseAttribute->cacheAdapter);
        }

        $cache = $cashItemPool->getItem($cacheKey);
        if (!$cache->isHit()) {
            return;
        }

        $cacheResponse = $cache->get();
        if (!$cacheResponse instanceof Response) {
            return;
        }

        $event->setController(static fn (): Response => $cacheResponse);
        $event->getRequest()->attributes->set(CacheResponseAttribute::REQUEST_ATTRIBUTES_CACHE_USED, true);
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => [['onKernelController', self::$priority]]
        ];
    }
}
