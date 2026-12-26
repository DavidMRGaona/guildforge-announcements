<?php

declare(strict_types=1);

namespace Modules\Announcements\Tests\Feature\Legal;

use App\Application\Legal\Services\PrivacyPolicyAssemblerInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Announcements\Domain\Repositories\PopupViewRepositoryInterface;
use Modules\Announcements\Domain\ValueObjects\AnnouncementId;
use Modules\Announcements\Infrastructure\Persistence\Eloquent\Models\AnnouncementModel;
use Modules\Announcements\Infrastructure\PersonalData\PopupViewsPersonalDataSource;
use Tests\Support\Legal\PrivacyPolicyPiecesTestCase;

/**
 * What the privacy policy says of the announcements (announcements#98), against what the module does.
 */
final class PrivacyPolicyPiecesTest extends PrivacyPolicyPiecesTestCase
{
    protected ?string $moduleName = 'announcements';

    public function test_the_policy_is_written_with_the_text_of_the_module(): void
    {
        $policy = $this->app->make(PrivacyPolicyAssemblerInterface::class)->assemble();

        $this->assertContains('announcements', $policy->ownTextModules);
        $this->assertNotContains('announcements', $policy->reserveModules);
        $this->assertNotContains('announcements', array_map(static fn ($gap): string => $gap->module, $policy->gaps));

        foreach (['<h3>Ventanas emergentes</h3>', '<strong>Registro de ventanas emergentes vistas:</strong>'] as $said) {
            $this->assertStringContainsString($said, $policy->html);
        }
    }

    /**
     * «Mientras existan la cuenta y la ventana»
     */
    public function test_what_an_account_saw_goes_with_the_window_and_with_the_account_as_the_policy_says(): void
    {
        $this->assertSame('Mientras existan la cuenta y la ventana. Al anonimizar la cuenta se borra.', $this->policyPieces()->uses[0]->retention);
        $user = UserModel::factory()->create();
        [$deleted, $left] = [$this->window(), $this->window()];

        foreach ([$deleted, $left] as $window) {
            $this->app->make(PopupViewRepositoryInterface::class)->recordShown((string) $user->id, AnnouncementId::fromString($window->id), now()->toDateTimeImmutable());
        }

        $deleted->delete();
        $this->assertDatabaseCount('announcements_popup_views', 1);

        $this->app->make(PopupViewsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forAccount((string) $user->id));
        $this->assertDatabaseCount('announcements_popup_views', 0);
    }

    private function window(): AnnouncementModel
    {
        $window = new AnnouncementModel;
        $window->forceFill(['title' => 'Hazte socio', 'content' => '<p>Texto</p>', 'visibility' => 'public', 'format' => 'popup', 'is_active' => true])->save();

        return $window;
    }
}
