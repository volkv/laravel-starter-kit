<?php

namespace Tests\Feature;

use Illuminate\Process\Exceptions\ProcessFailedException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class ClearCacheCommandTest extends TestCase
{
    private const BUILD = ['php artisan config:cache', 'php artisan event:cache', 'php artisan route:cache', 'php artisan view:cache'];

    /** @var list<string> */
    private array $ran = [];

    private function fakeProcesses(string $environment, ?string $failing = null): void
    {
        $this->app['env'] = $environment;
        config(['app.php_opcache_enable' => true]);

        Process::fake(function (PendingProcess $process) use ($failing) {
            $this->ran[] = $process->command;

            return Process::result(exitCode: $process->command === $failing ? 1 : 0);
        });
    }

    protected function tearDown(): void
    {
        $this->app['env'] = 'testing';

        parent::tearDown();
    }

    public function test_production_builds_the_caches_between_the_clear_and_the_opcache_reset(): void
    {
        $this->fakeProcesses('production');

        $this->artisan('volkv:cache')->run();

        $this->assertSame([
            'composer dump-autoload -o', 'php artisan optimize:clear', ...self::BUILD,
            'php artisan opcache:clear', 'php artisan queue:restart',
        ], $this->ran);
    }

    public function test_elsewhere_nothing_is_cached(): void
    {
        $this->fakeProcesses('testing');

        $this->artisan('volkv:cache')->run();

        $this->assertSame([], array_intersect(self::BUILD, $this->ran));
    }

    public function test_a_cache_that_cannot_be_built_stops_the_command(): void
    {
        $this->fakeProcesses('production', failing: 'php artisan route:cache');

        $this->assertThrows(fn () => $this->artisan('volkv:cache')->run(), ProcessFailedException::class);
        $this->assertSame('php artisan route:cache', end($this->ran));
    }
}
