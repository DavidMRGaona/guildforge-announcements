<?php

declare(strict_types=1);

namespace Modules\Announcements\Tests\Integration\PersonalData;

use App\Application\Services\UserServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Modules\Announcements\Domain\Repositories\PopupViewRepositoryInterface;
use Modules\Announcements\Domain\ValueObjects\AnnouncementId;
use Modules\Announcements\Infrastructure\Persistence\Eloquent\Models\AnnouncementModel;
use Modules\Announcements\Infrastructure\Persistence\Eloquent\Models\PopupViewModel;
use PHPUnit\Framework\Attributes\RequiresEnvironmentVariable;
use Tests\Support\Modules\ModuleTestCase;

/**
 * An anonymization still running when the browser reports a window, on two real connections
 * (PostgreSQL only: SQLite has no row locks). The report must wait for it and, once it commits,
 * find the account gone.
 *
 * The rows are committed, so the second connection sees them: the database is migrated again for
 * whatever test comes next.
 */
// Skipped before anything boots: with no wrapping transaction, booting on SQLite would leave the
// in-memory database marked as migrated for the next test classes
#[RequiresEnvironmentVariable('DB_CONNECTION', 'pgsql')]
final class ErasureRaceTest extends ModuleTestCase
{
    use RefreshDatabase;

    private const string SECOND = 'announcements_race';

    /** @var list<string> */
    protected array $connectionsToTransact = [];

    protected ?string $moduleName = 'announcements';

    protected bool $autoEnableModule = true;

    private string $first;

    protected function setUp(): void
    {
        parent::setUp();

        $this->first = (string) config('database.default');
        config(['database.connections.'.self::SECOND => config('database.connections.'.$this->first)]);
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection($this->first);

        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        DB::purge(self::SECOND);
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    public function test_a_report_waits_for_the_erasure_and_then_writes_nothing(): void
    {
        $user = UserModel::factory()->create();
        $popup = new AnnouncementModel;
        $popup->forceFill(['title' => 'Hazte socio', 'content' => '<p>Texto</p>', 'visibility' => 'public', 'format' => 'popup', 'is_active' => true])->save();
        $report = fn () => $this->app->make(PopupViewRepositoryInterface::class)->recordShown(
            (string) $user->id,
            AnnouncementId::fromString($popup->id),
            CarbonImmutable::now(),
        );

        // The whole anonymization, left uncommitted: its row locks stay held
        DB::beginTransaction();
        $this->app->make(UserServiceInterface::class)->anonymize((string) $user->id);

        try {
            $this->onSecond($report);
            $this->fail('It did not wait for the erasure');
        } catch (QueryException $exception) {
            $this->assertSame('55P03', $exception->getCode(), 'Expected a lock timeout');
            $this->assertStringContainsString('for no key update', $exception->getSql());
        }

        DB::commit();
        $this->onSecond($report);

        $this->assertSame(0, PopupViewModel::query()->count());
    }

    private function onSecond(callable $work): void
    {
        DB::setDefaultConnection(self::SECOND);

        try {
            DB::statement("SET lock_timeout = '300ms'");
            $work();
        } finally {
            DB::setDefaultConnection($this->first);
        }
    }
}
