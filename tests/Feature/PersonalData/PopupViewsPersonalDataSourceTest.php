<?php

declare(strict_types=1);

namespace Modules\Announcements\Tests\Feature\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\Services\UserServiceInterface;
use App\Domain\PersonalData\PersonalDataErasureOutcome;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Announcements\Domain\Repositories\PopupViewRepositoryInterface;
use Modules\Announcements\Domain\ValueObjects\AnnouncementId;
use Modules\Announcements\Infrastructure\Persistence\Eloquent\Models\AnnouncementModel;
use Modules\Announcements\Infrastructure\Persistence\Eloquent\Models\PopupViewModel;
use Modules\Announcements\Infrastructure\PersonalData\PopupViewsPersonalDataSource;
use Tests\Support\PersonalData\PersonalDataPerson;
use Tests\Support\PersonalData\PersonalDataSourceTestCase;

/**
 * What an account saw of the windows, handed over and erased through the core's contract
 * (announcements#88).
 */
final class PopupViewsPersonalDataSourceTest extends PersonalDataSourceTestCase
{
    protected ?string $moduleName = 'announcements';

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function personalDataSource(): PersonalDataSourceInterface
    {
        return $this->app->make(PopupViewsPersonalDataSource::class);
    }

    protected function seedPersonalData(PersonalDataSubject $subject, PersonalDataPerson $person): void
    {
        $this->app->make(PopupViewRepositoryInterface::class)->recordDismissed(
            (string) $subject->userId(),
            AnnouncementId::fromString($this->popup()->id),
            Carbon::now()->toDateTimeImmutable(),
        );
    }

    protected function personalDataTables(): array
    {
        return ['announcements_popup_views'];
    }

    public function test_the_copy_says_which_window_and_when_in_the_display_zone(): void
    {
        config(['app.display_timezone' => 'Europe/Madrid']);
        Carbon::setTestNow(Carbon::parse('2026-01-15 23:30:00', 'UTC'));
        $user = UserModel::factory()->create();
        $popup = $this->popup('Cuotas del año');
        $this->views()->recordShown((string) $user->id, AnnouncementId::fromString($popup->id), Carbon::now()->toDateTimeImmutable());

        $export = $this->personalDataSource()->exportFor(PersonalDataSubject::forAccount((string) $user->id));

        $this->assertSame('Cuotas del año', $export->data['popup_views'][0]['announcement_title']);
        $this->assertNull($export->data['popup_views'][0]['dismissed_at']);
        $this->assertSame('Cuotas del año', $export->records[0]->title);
        $this->assertSame(
            [__('announcements::personal_data.popup_views.fields.last_shown_at') => '16/01/2026 00:30'],
            $export->records[0]->fields,
        );
    }

    /** A title left empty would refuse the record, and with it the copy of every module */
    public function test_an_announcement_deleted_while_the_copy_is_made_does_not_break_it(): void
    {
        $user = UserModel::factory()->create();
        $popup = $this->popup();
        $this->views()->recordShown((string) $user->id, AnnouncementId::fromString($popup->id), Carbon::now()->toDateTimeImmutable());
        $deleted = false;
        DB::listen(static function (QueryExecuted $query) use ($popup, &$deleted): void {
            if (! $deleted && str_contains($query->sql, 'announcements_popup_views') && str_starts_with($query->sql, 'select')) {
                $deleted = true;
                $popup->delete();
            }
        });

        $export = $this->personalDataSource()->exportFor(PersonalDataSubject::forAccount((string) $user->id));

        $this->assertTrue($deleted);
        $this->assertSame(['Hazte socio'], array_column($export->data['popup_views'], 'announcement_title'));
    }

    public function test_erasing_drops_the_rows_and_says_so(): void
    {
        $user = UserModel::factory()->create();
        $this->views()->recordShown((string) $user->id, AnnouncementId::fromString($this->popup()->id), Carbon::now()->toDateTimeImmutable());

        $erasure = $this->personalDataSource()->eraseFor(PersonalDataSubject::forAccount((string) $user->id));

        $this->assertSame(PersonalDataErasureOutcome::Erased, $erasure->outcome);
        $this->assertSame(0, PopupViewModel::query()->count());
    }

    public function test_anonymizing_through_the_core_drops_what_the_account_saw(): void
    {
        $user = UserModel::factory()->create();
        $other = UserModel::factory()->create();
        $popup = AnnouncementId::fromString($this->popup()->id);
        $this->views()->recordShown((string) $user->id, $popup, Carbon::now()->toDateTimeImmutable());
        $this->views()->recordShown((string) $other->id, $popup, Carbon::now()->toDateTimeImmutable());

        $this->app->make(UserServiceInterface::class)->anonymize((string) $user->id);

        $this->assertSame([$other->id], PopupViewModel::query()->pluck('user_id')->all());
    }

    public function test_a_report_that_arrives_after_the_account_left_writes_nothing(): void
    {
        $anonymized = UserModel::factory()->create(['anonymized_at' => Carbon::now()]);
        $deactivated = UserModel::factory()->create(['deleted_at' => Carbon::now()]);
        $popup = AnnouncementId::fromString($this->popup()->id);

        foreach ([$anonymized->id, $deactivated->id, (string) Str::uuid()] as $userId) {
            $this->views()->recordShown((string) $userId, $popup, Carbon::now()->toDateTimeImmutable());
            $this->views()->recordDismissed((string) $userId, $popup, Carbon::now()->toDateTimeImmutable());
        }

        $this->assertSame(0, PopupViewModel::query()->count());
    }

    /**
     * A table or column the module gains has to be given to a source here, or said to hold nothing
     * about anybody.
     */
    public function test_every_table_and_column_of_the_module_is_accounted_for(): void
    {
        $accounted = [
            // announcements.popup-views
            'announcements_popup_views' => ['id', 'user_id', 'announcement_id', 'last_shown_at', 'dismissed_at'],
            // What the site publishes: no author is kept
            'announcements_announcements' => [
                'id', 'title', 'content', 'visibility', 'position', 'background_color', 'text_color', 'priority',
                'starts_at', 'ends_at', 'is_active', 'is_dismissible', 'created_at', 'updated_at',
                'format', 'popup_shape', 'popup_image_public_id', 'popup_image_alt', 'popup_action_label',
                'popup_action_url', 'popup_trigger_delay', 'popup_trigger_scroll', 'popup_trigger_exit_intent', 'popup_trigger_page_views',
                'popup_pages', 'popup_paths', 'popup_device', 'popup_frequency', 'popup_frequency_days',
                'popup_block', 'popup_block_hide_when_unavailable',
            ],
            // When an announcement was told in the bell, never whom
            'announcements_notices' => ['id', 'announcement_id', 'announced_at'],
            // Counters per day, tied to nobody
            'announcements_popup_metrics' => ['id', 'announcement_id', 'day', 'metric', 'count'],
            // Texts as they were before the editor changed
            'announcements_trix_content_backup' => ['announcement_id', 'content', 'created_at'],
        ];

        $tables = array_values(array_filter(
            array_column(Schema::getTables(), 'name'),
            static fn (string $table): bool => str_starts_with($table, 'announcements_'),
        ));

        $this->assertEqualsCanonicalizing(array_keys($accounted), $tables, 'A new table needs a source or a reason why it holds nothing about a person.');

        foreach ($accounted as $table => $columns) {
            $this->assertEqualsCanonicalizing($columns, Schema::getColumnListing($table), "A new column of {$table} needs a source or a reason why it holds nothing about a person.");
        }
    }

    private function views(): PopupViewRepositoryInterface
    {
        return $this->app->make(PopupViewRepositoryInterface::class);
    }

    private function popup(string $title = 'Hazte socio'): AnnouncementModel
    {
        $model = new AnnouncementModel;
        $model->forceFill([
            'title' => $title,
            'content' => '<p>Texto</p>',
            'visibility' => 'public',
            'format' => 'popup',
            'is_active' => true,
        ])->save();

        return $model;
    }
}
