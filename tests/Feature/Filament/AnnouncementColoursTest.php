<?php

declare(strict_types=1);

namespace Modules\Announcements\Tests\Feature\Filament;

use Livewire\Livewire;
use Modules\Announcements\Filament\Resources\AnnouncementResource;
use Modules\Announcements\Filament\Resources\AnnouncementResource\Pages\CreateAnnouncement;
use Modules\Announcements\Filament\Resources\AnnouncementResource\Pages\EditAnnouncement;
use Modules\Announcements\Infrastructure\Persistence\Eloquent\Models\AnnouncementModel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The colours of a banner (announcements#89): one a browser does not understand left the banner without
 * a background, and nobody knew why.
 */
final class AnnouncementColoursTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'announcements';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([AnnouncementResource::class]);
        $this->actingAsPanelAdmin();
    }

    #[DataProvider('notColours')]
    public function test_only_a_hexadecimal_colour_is_taken(string $value): void
    {
        foreach (['background_color', 'text_color'] as $field) {
            Livewire::test(CreateAnnouncement::class)
                ->fillForm(['title' => 'Aviso', 'content' => '<p>Texto</p>', $field => $value])
                ->call('create')
                ->assertHasFormErrors([$field])
                ->assertSee(__('validation.hex_colour'));
        }

        $this->assertSame(0, AnnouncementModel::query()->count());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notColours(): iterable
    {
        yield 'no colour' => ['abc!'];
        yield 'a name' => ['teal'];
        yield 'with transparency' => ['#12345678'];
        yield 'more than a colour' => ['#123456; position: fixed'];
    }

    public function test_every_way_of_writing_it_is_stored_alike(): void
    {
        Livewire::test(CreateAnnouncement::class)
            ->fillForm(['title' => 'Aviso', 'content' => '<p>Texto</p>', 'background_color' => '#4c1', 'text_color' => 'ffffff'])
            ->call('create')
            ->assertHasNoFormErrors();

        $announcement = AnnouncementModel::query()->sole();
        $this->assertSame('#44CC11', $announcement->background_color);
        $this->assertSame('#FFFFFF', $announcement->text_color);
    }

    #[DataProvider('empties')]
    public function test_they_can_be_left_empty_and_emptied(?string $empty): void
    {
        Livewire::test(CreateAnnouncement::class)
            ->fillForm(['title' => 'Aviso', 'content' => '<p>Texto</p>', 'background_color' => $empty, 'text_color' => $empty])
            ->call('create')
            ->assertHasNoFormErrors();
        $announcement = AnnouncementModel::query()->sole();
        $this->assertNull($announcement->background_color);

        $announcement->update(['background_color' => '#4C1D95', 'text_color' => '#FFFFFF']);
        Livewire::test(EditAnnouncement::class, ['record' => $announcement->getKey()])
            ->fillForm(['background_color' => $empty, 'text_color' => $empty])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($announcement->refresh()->background_color);
        $this->assertNull($announcement->text_color);
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function empties(): iterable
    {
        yield 'nothing' => [null];
        yield 'no text' => [''];
        // The site would take them for a colour and leave the banner without a background
        yield 'only spaces' => ['   '];
    }

    public function test_a_colour_typed_before_choosing_the_window_does_not_stop_it(): void
    {
        Livewire::test(CreateAnnouncement::class)
            ->fillForm(['title' => 'Aviso', 'content' => '<p>Texto</p>', 'background_color' => 'abc!'])
            ->fillForm(['format' => 'popup'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertNull(AnnouncementModel::query()->sole()->background_color);
    }
}
