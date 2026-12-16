<?php

declare(strict_types=1);

namespace Modules\Announcements\Tests\Feature\Analytics;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Announcements\AnnouncementsServiceProvider;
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

    public function test_the_notices_of_signed_in_accounts_record_nothing(): void
    {
        $popup = $this->popup('centered');
        $user = UserModel::factory()->create();

        $this->actingAs($user)->postJson("/anuncios/ventanas/{$popup->id}/mostrada")->assertNoContent();
        $this->actingAs($user)->postJson("/anuncios/ventanas/{$popup->id}/cerrada")->assertNoContent();

        $this->usage->assertNothingRecorded();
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
