<?php

namespace App\Tests\Api;

use App\Tests\Case\KernelTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Routing\Router;

#[CoversNothing]
class CommsRouteTest extends KernelTestCase
{
    public function test_comms_event_route_exists(): void
    {
        /** @var Router $router */
        $router = $this->getContainer()->get('router');
        $router->getContext()->setMethod('POST');

        $match = $router->match('/api/comms/event');

        $this->assertSame('hyvor_internal_comms_comms_event', $match['_route']);
    }
}
