<?php

declare(strict_types=1);

namespace Modules\Announcements\Tests\Feature\Notifications;

use App\Application\Mail\Services\MailSubjectMuteServiceInterface;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Mockery;
use Modules\Announcements\Infrastructure\Persistence\Eloquent\Models\AnnouncementModel;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;

/**
 * A database error carries the values it was writing, names and addresses among them: a failure of
 * the notices logs ids and the class of the exception, never its message (announcements#88).
 */
final class NoticeFailureLogTest extends ModuleTestCase
{
    protected ?string $moduleName = 'announcements';

    protected bool $autoEnableModule = true;

    public function test_a_notice_that_cannot_be_forgotten_logs_no_message(): void
    {
        $subjects = Mockery::mock(MailSubjectMuteServiceInterface::class);
        $subjects->shouldReceive('forgetSubject')->andThrow(new RuntimeException('value ana@example.org is not valid'));
        $this->app->instance(MailSubjectMuteServiceInterface::class, $subjects);

        $logged = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $log) use (&$logged): void {
            $logged[] = $log;
        });

        $model = new AnnouncementModel;
        $model->forceFill(['title' => 'Aviso', 'content' => '<p>Texto</p>', 'visibility' => 'public', 'is_active' => false])->save();
        $model->delete();

        $this->assertCount(1, $logged);
        $this->assertSame(RuntimeException::class, $logged[0]->context['exception']);
        $this->assertStringNotContainsString('ana@example.org', $logged[0]->message.json_encode($logged[0]->context));
    }
}
