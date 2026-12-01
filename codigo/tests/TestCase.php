<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Refuse to run when the configuration is cached (php artisan optimize): the cached file ignores
     * phpunit.xml, so RefreshDatabase would wipe the real database named in .env instead of the test one.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        if ($app->configurationIsCached()) {
            throw new \RuntimeException('La configuración está en caché: ejecute "php artisan optimize:clear" antes de las pruebas.');
        }
        if (! $app->environment('testing')) {
            throw new \RuntimeException('Las pruebas solo se ejecutan con APP_ENV=testing.');
        }

        return $app;
    }
}
