<?php

declare(strict_types=1);

namespace Modules\Announcements\Tests\Feature\Analytics;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Domain\Analytics\Enums\UsageEventSource;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Announcements\AnnouncementsServiceProvider;
use Modules\Announcements\Application\Analytics\AnnouncementsUsageEvents;
use Modules\Announcements\Infrastructure\Persistence\Eloquent\Models\AnnouncementModel;
use Tests\Support\Analytics\FakeUsagePublisher;
use Tests\Support\Analytics\InteractsWithUsageEvents;
use Tests\Support\Modules\ModuleTestCase;

/**
 * What the module reports to the site's usage analytics (core#943, announcements#83): what
 * happens to a window, once the counter has taken it in, and only the shape of the window.
 */
final class AnnouncementsUsageEventsTest extends ModuleTestCase
{
    use InteractsWithUsageEvents;

    protected ?string $moduleName = 'announcements';

    protected bool $autoEnableModule = true;

    private FakeUsagePublisher $usage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usage = $this->fakeUsageEvents();
    }

    protected function tearDown(): void
    {
        $this->usage->assertNothingUndeclared();

        parent::tearDown();
    }

    public function test_the_declarations_are_valid(): void
    {
        $this->assertUsageEventsAreValid(new AnnouncementsServiceProvider($this->app));
    }

    public function test_the_browser_events_are_declared_as_browser_and_the_popup_ones_as_server(): void
    {
        $sources = [];
        foreach (AnnouncementsUsageEvents::definitions() as $definition) {
            $sources[$definition->name] = $definition->source;
        }

        $this->assertSame(UsageEventSource::Browser, $sources['announcements.announcement.viewed']);
        $this->assertSame(UsageEventSource::Browser, $sources['announcements.banner.dismissed']);
        $this->assertSame(UsageEventSource::Server, $sources['announcements.popup.shown']);
        $this->assertSame(UsageEventSource::Server, $sources['announcements.popup.dismissed']);
        $this->assertSame(UsageEventSource::Server, $sources['announcements.popup.clicked']);
    }

    public function test_showing_a_window_records_its_shape(): void
    {
        $popup = $this->popup('corner');

        $this->postJson($this->url($popup, 'shown'))->assertNoContent();

        $this->usage->assertRecorded('announcements.popup.shown', ['shape' => 'corner']);
    }

    public function test_closing_a_window_records_its_shape(): void
    {
        $popup = $this->popup('centered');

        $this->postJson($this->url($popup, 'dismissed'))->assertNoContent();

        $this->usage->assertRecorded('announcements.popup.dismissed', ['shape' => 'centered']);
    }

    public function test_pressing_the_button_records_a_click_without_the_label_or_the_address(): void
    {
        $popup = $this->popup('centered', ['popup_action_label' => 'Hazte socio', 'popup_action_url' => '/socios']);

        $this->postJson($this->url($popup, 'action_clicked'))->assertNoContent();

        $this->usage->assertRecorded('announcements.popup.clicked', ['shape' => 'centered']);
    }

    public function test_a_window_that_is_not_counted_records_nothing(): void
    {
        $popup = $this->popup('centered', ['is_active' => false]);

        $this->postJson($this->url($popup, 'shown'))->assertNotFound();

        $this->usage->assertNothingRecorded();
    }

    public function test_the_popup_view_controller_records_nothing(): void
    {
        $popup = $this->popup('centered');
        $user = UserModel::factory()->create();

        $this->actingAs($user)->postJson("/anuncios/ventanas/{$popup->id}/mostrada")->assertNoContent();
        $this->actingAs($user)->postJson("/anuncios/ventanas/{$popup->id}/cerrada")->assertNoContent();

        $this->usage->assertNothingRecorded();
    }

    public function test_nothing_is_recorded_during_an_impersonation(): void
    {
        $popup = $this->popup('centered');
        $this->app->instance(ImpersonationContextInterface::class, new class implements ImpersonationContextInterface
        {
            public function isActive(): bool
            {
                return true;
            }

            public function impersonator(): ?Authenticatable
            {
                return null;
            }

            public function target(): ?Authenticatable
            {
                return null;
            }

            public function mode(): ImpersonationMode
            {
                return ImpersonationMode::Simulate;
            }
        });

        $this->actingAs(UserModel::factory()->create())->postJson($this->url($popup, 'shown'))->assertNoContent();

        $this->usage->assertNothingRecorded();
    }

    public function test_an_announcement_that_is_not_a_window_records_nothing(): void
    {
        $banner = $this->popup('centered', ['format' => 'banner']);

        $this->postJson($this->url($banner, 'shown'))->assertNotFound();

        $this->usage->assertNothingRecorded();
    }

    public function test_every_counted_post_records_one_event(): void
    {
        $popup = $this->popup('corner');

        $this->postJson($this->url($popup, 'shown'))->assertNoContent();
        $this->postJson($this->url($popup, 'shown'))->assertNoContent();

        $this->usage->assertRecorded('announcements.popup.shown', ['shape' => 'corner'], 2);
    }

    private function url(AnnouncementModel $popup, string $metric): string
    {
        return "/anuncios/ventanas/{$popup->id}/metrica/{$metric}";
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function popup(string $shape, array $attributes = []): AnnouncementModel
    {
        $model = new AnnouncementModel;
        $model->forceFill([
            'title' => 'Hazte socio',
            'content' => '<p>Texto</p>',
            'visibility' => 'public',
            'priority' => 5,
            'is_active' => true,
            'format' => 'popup',
            'popup_shape' => $shape,
            ...$attributes,
        ]);
        $model->save();

        return $model;
    }
}
