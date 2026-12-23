<?php

declare(strict_types=1);

namespace Modules\Announcements\Infrastructure\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\PersonalData\DTOs\PersonalDataCategoryDTO;
use App\Application\PersonalData\DTOs\PersonalDataErasureDTO;
use App\Application\PersonalData\DTOs\PersonalDataExportDTO;
use App\Application\PersonalData\DTOs\PersonalDataRecordDTO;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\PersonalData\PersonalDataLegalBasis;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use Illuminate\Support\Carbon;
use Modules\Announcements\Domain\Repositories\PopupViewRepositoryInterface;
use Modules\Announcements\Infrastructure\Persistence\Eloquent\Models\PopupViewModel;

/**
 * What an account saw of the windows (announcements#88): the only thing the module keeps about
 * anybody. Visitors without a session keep theirs in their browser alone, so an email has nothing
 * here. Erasing deletes the rows: the counters of the windows are anonymous and stay.
 */
final readonly class PopupViewsPersonalDataSource implements PersonalDataSourceInterface
{
    public const string KEY = 'announcements.popup-views';

    private const string PREFIX = 'announcements::personal_data.popup_views.';

    public function __construct(
        private PopupViewRepositoryInterface $views,
        private TimezoneServiceInterface $timezone,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __(self::PREFIX.'label');
    }

    public function describe(): array
    {
        return [new PersonalDataCategoryDTO(
            __(self::PREFIX.'category'),
            __(self::PREFIX.'purpose'),
            PersonalDataLegalBasis::LegitimateInterests,
        )];
    }

    public function exportFor(PersonalDataSubject $subject): PersonalDataExportDTO
    {
        if (! $subject->isAccount()) {
            return PersonalDataExportDTO::nothing();
        }

        // One query: an announcement deleted meanwhile takes its view with it, never its title alone
        $views = PopupViewModel::query()
            ->join('announcements_announcements', 'announcements_announcements.id', '=', 'announcements_popup_views.announcement_id')
            ->where('announcements_popup_views.user_id', (string) $subject->userId())
            ->orderBy('announcements_popup_views.last_shown_at')
            ->orderBy('announcements_popup_views.announcement_id')
            ->get(['announcements_popup_views.*', 'announcements_announcements.title as announcement_title']);

        if ($views->isEmpty()) {
            return PersonalDataExportDTO::nothing();
        }

        $data = [];
        $records = [];

        foreach ($views as $view) {
            $title = (string) $view->getAttribute('announcement_title');

            $data[] = [
                'announcement_id' => $view->announcement_id,
                'announcement_title' => $title,
                'last_shown_at' => $this->timezone->iso($view->last_shown_at),
                'dismissed_at' => $this->timezone->iso($view->dismissed_at),
            ];
            $records[] = new PersonalDataRecordDTO($title, $this->fields($view->last_shown_at, $view->dismissed_at));
        }

        return new PersonalDataExportDTO(['popup_views' => $data], $records);
    }

    public function eraseFor(PersonalDataSubject $subject): PersonalDataErasureDTO
    {
        if ($subject->isAccount()) {
            $this->views->forgetUser((string) $subject->userId());
        }

        return PersonalDataErasureDTO::erased();
    }

    /**
     * @return array<string, string>
     */
    private function fields(?Carbon $lastShownAt, ?Carbon $dismissedAt): array
    {
        $fields = [];

        if ($lastShownAt instanceof Carbon) {
            $fields[__(self::PREFIX.'fields.last_shown_at')] = $this->timezone->format($lastShownAt);
        }

        if ($dismissedAt instanceof Carbon) {
            $fields[__(self::PREFIX.'fields.dismissed_at')] = $this->timezone->format($dismissedAt);
        }

        return $fields;
    }
}
