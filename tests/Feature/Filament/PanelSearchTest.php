<?php

declare(strict_types=1);

namespace Modules\Announcements\Tests\Feature\Filament;

use Carbon\CarbonImmutable;
use Filament\GlobalSearch\GlobalSearchResult;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Modules\Announcements\Filament\Resources\AnnouncementResource;
use Modules\Announcements\Infrastructure\Persistence\Eloquent\Models\AnnouncementModel;
use Tests\Support\Authorization\CreatesUsersWithPermissions;
use Tests\Support\Filament\AdminPanel;
use Tests\Support\Filament\AssertsGlobalSearchConvention;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The panel search (Cmd/Ctrl+K) finds announcements by title (announcements#84), with whether
 * they are active and their dates.
 */
final class PanelSearchTest extends ModuleTestCase
{
    use AssertsGlobalSearchConvention;
    use CreatesUsersWithPermissions;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'announcements';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([AnnouncementResource::class]);
        $this->actingAsPanelAdmin();
    }

    public function test_every_resource_says_how_the_panel_search_finds_it(): void
    {
        $this->assertPanelResourcesDeclareGlobalSearch('Modules\\Announcements\\');
    }

    public function test_an_announcement_is_found_by_its_title_with_its_state_and_dates(): void
    {
        // 10:00 UTC is 12:00 in Madrid in August: a raw ->format() would show 10:00
        config(['app.display_timezone' => 'Europe/Madrid']);
        $startsAt = CarbonImmutable::parse('2026-08-01 10:00:00', 'UTC');
        $endsAt = CarbonImmutable::parse('2026-08-31 22:30:00', 'UTC');
        $this->announcement('Cierre por vacaciones', true, $startsAt, $endsAt);

        $result = $this->only($this->search('vacaciones'));

        $this->assertSame('Cierre por vacaciones', $this->title($result));
        $this->assertSame([
            __('announcements::announcements.fields.is_active') => __('announcements::announcements.search.active'),
            __('announcements::announcements.fields.starts_at') => '01/08/2026 12:00',
            __('announcements::announcements.fields.ends_at') => '01/09/2026 00:30',
        ], $result->details);
    }

    public function test_an_inactive_announcement_without_dates_says_so(): void
    {
        $this->announcement('Aviso apagado', false);

        $result = $this->only($this->search('apagado'));

        $this->assertSame([
            __('announcements::announcements.fields.is_active') => __('announcements::announcements.search.inactive'),
        ], $result->details);
    }

    public function test_whoever_may_only_view_announcements_goes_to_the_list_searched_by_title(): void
    {
        $this->actingAs($this->editorWithPermissions(['announcements:announcements.view_any']));
        $this->announcement('Cierre por vacaciones', true);

        $result = $this->only($this->search('vacaciones'));

        $this->assertSame(AnnouncementResource::getUrl('index', ['search' => 'Cierre por vacaciones']), $result->url);
    }

    public function test_nobody_without_the_announcements_permissions_finds_them(): void
    {
        $this->actingAs($this->editorWithPermissions(['events.view_any']));
        $this->announcement('Cierre por vacaciones', true);

        $this->assertSame([], $this->group($this->search('vacaciones')));
    }

    private function announcement(string $title, bool $active, ?CarbonImmutable $startsAt = null, ?CarbonImmutable $endsAt = null): AnnouncementModel
    {
        return AnnouncementModel::create([
            'title' => $title,
            'content' => '<p>Texto.</p>',
            'visibility' => 'public',
            'priority' => 1,
            'is_active' => $active,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);
    }

    /**
     * @return array<string, list<GlobalSearchResult>>
     */
    private function search(string $query): array
    {
        $provider = AdminPanel::get()->getGlobalSearchProvider();
        $this->assertNotNull($provider);
        $results = $provider->getResults($query);
        $this->assertNotNull($results);

        $groups = [];

        foreach ($results->getCategories() as $group => $groupResults) {
            $groups[(string) $group] = array_values(array_filter(
                $groupResults instanceof Collection ? $groupResults->all() : (array) $groupResults,
                static fn (mixed $result): bool => $result instanceof GlobalSearchResult,
            ));
        }

        return $groups;
    }

    /**
     * @param  array<string, list<GlobalSearchResult>>  $results
     * @return list<GlobalSearchResult>
     */
    private function group(array $results): array
    {
        return $results[mb_ucfirst(AnnouncementResource::getPluralModelLabel())] ?? [];
    }

    /**
     * @param  array<string, list<GlobalSearchResult>>  $results
     */
    private function only(array $results): GlobalSearchResult
    {
        $group = $this->group($results);
        $this->assertCount(1, $group);

        return $group[0];
    }

    private function title(GlobalSearchResult $result): string
    {
        return $result->title instanceof Htmlable ? $result->title->toHtml() : $result->title;
    }
}
