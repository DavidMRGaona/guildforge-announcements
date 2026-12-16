<?php

declare(strict_types=1);

namespace Modules\Announcements\Application\Analytics;

use App\Application\Analytics\DTOs\UsageEventDefinitionDTO;
use App\Application\Analytics\DTOs\UsagePropertyDTO;
use App\Domain\Analytics\Enums\UsageEventSource;
use Modules\Announcements\Domain\Enums\AnnouncementPosition;
use Modules\Announcements\Domain\Enums\PopupMetric;
use Modules\Announcements\Domain\Enums\PopupShape;

/**
 * What the module tells the site's usage analytics (core#943). Only closed choices: the shape of a
 * window or the place a banner is drawn in. Never the id, the title or the text of an
 * announcement, nor the label or the address of a window's button.
 */
final class AnnouncementsUsageEvents
{
    public const string POPUP_SHOWN = 'announcements.popup.shown';

    public const string POPUP_DISMISSED = 'announcements.popup.dismissed';

    public const string POPUP_CLICKED = 'announcements.popup.clicked';

    public const string ANNOUNCEMENT_VIEWED = 'announcements.announcement.viewed';

    public const string BANNER_DISMISSED = 'announcements.banner.dismissed';

    /**
     * @return list<UsageEventDefinitionDTO>
     */
    public static function definitions(): array
    {
        $shape = ['shape' => UsagePropertyDTO::choice(PopupShape::class)];
        $placement = ['placement' => UsagePropertyDTO::choice(AnnouncementPosition::class)];

        return [
            new UsageEventDefinitionDTO(self::POPUP_SHOWN, 'Ventana mostrada', $shape),
            new UsageEventDefinitionDTO(self::POPUP_DISMISSED, 'Ventana cerrada', $shape),
            new UsageEventDefinitionDTO(self::POPUP_CLICKED, 'Clic en la ventana', $shape),
            new UsageEventDefinitionDTO(self::ANNOUNCEMENT_VIEWED, 'Anuncio visto', $placement, UsageEventSource::Browser),
            new UsageEventDefinitionDTO(self::BANNER_DISMISSED, 'Anuncio cerrado', $placement, UsageEventSource::Browser),
        ];
    }

    /**
     * The event a counter of the window maps to.
     */
    public static function popupEvent(PopupMetric $metric): string
    {
        return match ($metric) {
            PopupMetric::Shown => self::POPUP_SHOWN,
            PopupMetric::Dismissed => self::POPUP_DISMISSED,
            PopupMetric::ActionClicked => self::POPUP_CLICKED,
        };
    }
}
