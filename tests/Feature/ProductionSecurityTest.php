<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ProductionSecurityTest extends TestCase
{
    public function test_production_error_response_does_not_expose_exception_details(): void
    {
        config(['app.debug' => false]);

        Route::get('/_production-error-test', function (): never {
            throw new RuntimeException('production-error-secret-marker');
        });

        $response = $this->get('/_production-error-test');

        $response->assertStatus(500);
        $response->assertDontSee('production-error-secret-marker', false);
        $response->assertDontSee('Stack trace', false);
    }
}
