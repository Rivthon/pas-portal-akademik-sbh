<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureFieldworkIsReleased;
use App\Support\FieldworkRollout;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class FieldworkRolloutTest extends TestCase
{
    public function test_all_fieldwork_routes_require_the_rollout(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => preg_match('/(?:^|\.)(pkmd|kkn)\./', $route->getName() ?? ''));

        $this->assertNotEmpty($routes);
        foreach ($routes as $route) {
            $this->assertContains(EnsureFieldworkIsReleased::class, $route->gatherMiddleware(), $route->getName());
        }
    }

    public function test_routes_are_hidden_before_midnight_jakarta_and_open_at_midnight(): void
    {
        $middleware = new EnsureFieldworkIsReleased;
        $request = Request::create('/dosen/kkn');
        $next = fn () => response()->noContent();

        $this->travelTo(Carbon::parse('2027-02-28 16:59:59', 'UTC'));
        $this->assertFalse(FieldworkRollout::enabled());
        try {
            $middleware->handle($request, $next);
            $this->fail('Akses sebelum rilis seharusnya ditolak.');
        } catch (NotFoundHttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }

        $this->travelTo(Carbon::parse('2027-02-28 17:00:00', 'UTC'));
        $this->assertTrue(FieldworkRollout::enabled());
        $this->assertSame(204, $middleware->handle($request, $next)->getStatusCode());
    }
}
