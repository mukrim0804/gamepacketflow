<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_application_returns_a_successful_response(): void
    {
        $this->get('/')->assertOk()->assertSee('__PACKETFLOW_CONFIG__');
        $this->get('/play/PF-C001')->assertOk()->assertSee('PF-C001');
    }
}
