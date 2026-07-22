<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A basic test example.
     */
    public function test_unknown_storefront_host_returns_not_found(): void
    {
        $response = $this->get('http://localhost/');

        $response->assertNotFound();
    }
}
