<?php

namespace Tests\Feature\Security;

use App\Providers\AppServiceProvider;
use Tests\TestCase;

class ProductionWorkspaceDriverTest extends TestCase
{
    public function test_host_workspace_driver_is_refused_in_production(): void
    {
        config(['devspace.workspace.driver' => 'local']);
        $this->app->detectEnvironment(fn () => 'production');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('WORKSPACE_DRIVER=local is not allowed in production');

        (new AppServiceProvider($this->app))->boot();
    }

    public function test_isolated_workspace_driver_is_allowed_in_production(): void
    {
        config(['devspace.workspace.driver' => 'docker']);
        $this->app->detectEnvironment(fn () => 'production');

        (new AppServiceProvider($this->app))->boot();

        $this->assertTrue(true);
    }
}
