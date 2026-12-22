<?php

declare(strict_types=1);

namespace Modules\Announcements\Tests\Feature\Filament;

use App\Application\SiteBlocks\Services\SiteBlockRegistryInterface;
use Filament\Actions\Action;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Announcements\Filament\Resources\AnnouncementResource;
use Modules\Announcements\Filament\Resources\AnnouncementResource\Pages\CreateAnnouncement;
use Modules\Announcements\Filament\Resources\AnnouncementResource\Pages\EditAnnouncement;
use Modules\Announcements\Infrastructure\Persistence\Eloquent\Models\AnnouncementModel;
use Modules\Announcements\Infrastructure\Persistence\Eloquent\Models\PopupMetricModel;
use Modules\Announcements\Infrastructure\Persistence\Eloquent\Models\PopupViewModel;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\SiteBlocks\FakeSiteBlock;

/**
 * «Vista previa» of the form (announcements#69): the window as it would look with what is in the
 * form now, saved or not. It counts nothing and remembers nothing.
 */
final class AnnouncementPopupPreviewTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    private const string OWNER = 'example-module';

    private const string KEY = 'example-module.subscribe';

    protected ?string $moduleName = 'announcements';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([AnnouncementResource::class]);
        $this->actingAsPanelAdmin();
    }

    public function test_the_preview_shows_what_is_in_the_form_without_saving(): void
    {
        $page = $this->previewOf([
            'title' => 'Hazte socio',
            'content' => '<p>Únete a la <strong>asociación</strong>.</p>',
            'popup_shape' => 'corner',
            'popup_action_label' => 'Apúntate',
            'popup_action_url' => '/socios',
        ]);

        $html = $this->previewHtml($page);

        $this->assertStringContainsString('Hazte socio', $html);
        $this->assertStringContainsString('<strong>asociación</strong>', $html);
        $this->assertStringContainsString('Apúntate', $html);
        // Shown, not a link to follow
        $this->assertStringContainsString('/socios', $html);
        $this->assertStringNotContainsString('href=', $html);
        $this->assertStringContainsString('data-shape="corner"', $html);
        $this->assertSame(0, AnnouncementModel::query()->count());
    }

    public function test_the_centred_shape_is_the_default(): void
    {
        $html = $this->previewHtml($this->previewOf(['title' => 'Hola', 'content' => '<p>x</p>']));

        $this->assertStringContainsString('data-shape="centered"', $html);
        $this->assertStringNotContainsString('announcement-preview__button"', $html);
    }

    public function test_the_content_is_sanitized_as_the_site_does(): void
    {
        $html = $this->previewHtml($this->previewOf([
            'title' => '<script>alert(1)</script>',
            'content' => '<p onclick="steal()">Texto</p><script>alert(2)</script><img src=x onerror="alert(3)">',
        ]));

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringContainsString('Texto', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_a_button_to_somewhere_unsafe_is_not_drawn(): void
    {
        $html = $this->previewHtml($this->previewOf([
            'title' => 'Hola',
            'content' => '<p>x</p>',
            'popup_action_label' => 'Pulsa',
            'popup_action_url' => 'javascript:alert(1)',
        ]));

        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('Pulsa', $html);
    }

    public function test_the_button_is_filled_like_those_of_the_panel(): void
    {
        $html = $this->previewHtml($this->previewOf([
            'title' => 'Hola',
            'content' => '<p>x</p>',
            'popup_action_label' => 'Pulsa',
            'popup_action_url' => '/socios',
        ]));

        // The core chooses the shade and the text that can be read on it: none of its own here
        $this->assertMatchesRegularExpression('/<span class="announcement-preview__button panel-fill">\s*Pulsa/', $html);
        $this->assertSame(1, preg_match('/\.announcement-preview__button \{([^}]*)\}/', $html, $rule));
        $this->assertStringNotContainsString('background', $rule[1]);
        $this->assertStringNotContainsString('color:', $rule[1]);
    }

    public function test_the_preview_counts_nothing_and_remembers_nothing(): void
    {
        $this->previewHtml($this->previewOf(['title' => 'Hola', 'content' => '<p>x</p>']));

        $this->assertSame(0, PopupMetricModel::query()->count());
        $this->assertSame(0, PopupViewModel::query()->count());
    }

    public function test_the_preview_of_the_window_being_edited_uses_the_unsaved_values(): void
    {
        $model = $this->savedPopup();

        $page = Livewire::test(EditAnnouncement::class, ['record' => $model->getKey()])
            ->fillForm(['title' => 'Título sin guardar'])
            ->mountAction('popupPreview');

        $this->assertStringContainsString('Título sin guardar', $this->previewHtml($page));
        $this->assertSame('Hazte socio', $model->fresh()?->title);
        $this->assertSame(0, PopupMetricModel::query()->count());
    }

    public function test_it_is_offered_only_for_a_window(): void
    {
        Livewire::test(CreateAnnouncement::class)
            ->fillForm(['format' => 'banner'])
            ->assertActionHidden('popupPreview')
            ->fillForm(['format' => 'popup'])
            ->assertActionVisible('popupPreview');

        $model = $this->savedPopup();

        Livewire::test(EditAnnouncement::class, ['record' => $model->getKey()])
            ->assertActionVisible('popupPreview');
    }

    public function test_the_preview_marks_where_the_block_goes_without_running_it(): void
    {
        $block = new class extends FakeSiteBlock
        {
            public function key(): string
            {
                return 'example-module.subscribe';
            }

            public static int $asked = 0;

            public function props(array $settings, ?Authenticatable $user): array
            {
                self::$asked++;

                return [];
            }
        };
        app(SiteBlockRegistryInterface::class)->register($block::class, self::OWNER);

        $html = $this->previewHtml($this->previewOf([
            'title' => 'Hazte socio',
            'popup_block' => ['key' => self::KEY, 'settings' => ['heading' => 'Suscríbete']],
        ]));

        $this->assertStringContainsString('Aquí irá el bloque Bloque de ejemplo', $html);
        $this->assertStringNotContainsString('Suscríbete', $html);
        $this->assertSame(0, $block::$asked);
    }

    public function test_the_preview_names_a_block_nobody_registers_by_its_key_and_escapes_it(): void
    {
        $html = $this->previewHtml($this->previewOf([
            'title' => 'Hazte socio',
            'popup_block' => ['key' => '<b>gone</b>.subscribe'],
        ]));

        $this->assertStringContainsString('Aquí irá el bloque &lt;b&gt;gone&lt;/b&gt;.subscribe', $html);
        $this->assertStringNotContainsString('<b>gone', $html);
    }

    public function test_the_preview_warns_when_the_block_is_not_available_now(): void
    {
        $block = new class extends FakeSiteBlock
        {
            public function key(): string
            {
                return 'example-module.subscribe';
            }

            public function isAvailable(): bool
            {
                return false;
            }
        };
        app(SiteBlockRegistryInterface::class)->register($block::class, self::OWNER);

        $hidden = $this->previewHtml($this->previewOf(['popup_block' => ['key' => self::KEY]]));
        $shown = $this->previewHtml($this->previewOf(['popup_block' => ['key' => self::KEY], 'popup_block_hide_when_unavailable' => false]));

        $this->assertStringContainsString('el bloque no está disponible', $hidden);
        $this->assertStringNotContainsString('el bloque no está disponible', $shown);
    }

    public function test_the_preview_has_no_marker_without_a_block(): void
    {
        $this->assertStringNotContainsString('Aquí irá el bloque', $this->previewHtml($this->previewOf(['title' => 'Hazte socio'])));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Testable<CreateAnnouncement>
     */
    private function previewOf(array $data): Testable
    {
        return Livewire::test(CreateAnnouncement::class)
            ->fillForm(['format' => 'popup', ...$data])
            ->mountAction('popupPreview');
    }

    /**
     * @param  Testable<CreateAnnouncement>|Testable<EditAnnouncement>  $page
     */
    private function previewHtml(Testable $page): string
    {
        $action = $page->instance()->getMountedAction();
        $this->assertInstanceOf(Action::class, $action);

        $content = $action->getModalContent();
        $this->assertInstanceOf(Htmlable::class, $content);

        return $content->toHtml();
    }

    private function savedPopup(): AnnouncementModel
    {
        $model = new AnnouncementModel;
        $model->forceFill([
            'title' => 'Hazte socio',
            'content' => '<p>Texto</p>',
            'visibility' => 'public',
            'priority' => 5,
            'is_active' => true,
            'format' => 'popup',
        ]);
        $model->save();

        return $model;
    }
}
