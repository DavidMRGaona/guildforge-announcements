<?php

declare(strict_types=1);

namespace Modules\Announcements\Infrastructure\Persistence\Eloquent\Repositories;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Announcements\Domain\Repositories\PopupViewRepositoryInterface;
use Modules\Announcements\Domain\ValueObjects\AnnouncementId;
use Modules\Announcements\Domain\ValueObjects\PopupView;
use Modules\Announcements\Infrastructure\Persistence\Eloquent\Models\PopupViewModel;

final class EloquentPopupViewRepository implements PopupViewRepositoryInterface
{
    /**
     * @param  list<string>  $announcementIds
     * @return array<string, PopupView>
     */
    public function forUser(string $userId, array $announcementIds): array
    {
        if ($announcementIds === []) {
            return [];
        }

        $views = [];

        $rows = PopupViewModel::query()
            ->where('user_id', $userId)
            ->whereIn('announcement_id', $announcementIds)
            ->get();

        foreach ($rows as $row) {
            $views[$row->announcement_id] = new PopupView(
                lastShownAt: $row->last_shown_at !== null ? DateTimeImmutable::createFromMutable($row->last_shown_at->toDateTime()) : null,
                dismissedAt: $row->dismissed_at !== null ? DateTimeImmutable::createFromMutable($row->dismissed_at->toDateTime()) : null,
            );
        }

        return $views;
    }

    public function recordShown(string $userId, AnnouncementId $announcementId, DateTimeImmutable $at): void
    {
        $this->write($userId, $announcementId, static function (PopupViewModel $view) use ($at): void {
            $view->last_shown_at = Carbon::instance($at);
        });
    }

    public function recordDismissed(string $userId, AnnouncementId $announcementId, DateTimeImmutable $at): void
    {
        $this->write($userId, $announcementId, static function (PopupViewModel $view) use ($at): void {
            $view->dismissed_at = Carbon::instance($at);
            // Closing a window means it was on the screen
            $view->last_shown_at ??= Carbon::instance($at);
        });
    }

    public function forgetUser(string $userId): void
    {
        PopupViewModel::query()->where('user_id', $userId)->delete();
    }

    /**
     * The account's row is taken first, as an erasure takes it: whichever comes second waits, so a
     * report that arrives while the account leaves writes nothing back (announcements#88). It also
     * puts two reports of one account in line (a window opened and closed in two tabs).
     *
     * @param  callable(PopupViewModel): void  $change
     */
    private function write(string $userId, AnnouncementId $announcementId, callable $change): void
    {
        DB::transaction(static function () use ($userId, $announcementId, $change): void {
            $account = UserModel::query()
                ->whereKey($userId)
                ->whereNull('anonymized_at')
                ->lock('for no key update')
                ->first(['id']);

            if (! $account instanceof UserModel) {
                return;
            }

            $view = PopupViewModel::query()->firstOrNew([
                'user_id' => $userId,
                'announcement_id' => $announcementId->value,
            ]);

            $change($view);
            $view->save();
        });
    }
}
