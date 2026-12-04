<?php

use App\Http\Middleware\BlockSuspiciousRequests;
use App\Http\Middleware\LogAccess;
use App\Http\Middleware\ReplaceKutenMiddleware;
use App\Http\Middleware\SetLocaleMiddleware;
use App\Http\Middleware\TrustProxies;
use App\Models\Reminder;
use App\Models\Task;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        channels: __DIR__.'/../routes/channels.php',
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(BlockSuspiciousRequests::class);
        $middleware->append(SetLocaleMiddleware::class);
        $middleware->append(LogAccess::class);
        $middleware->append(ReplaceKutenMiddleware::class);
        $middleware->append(TrustProxies::class);

        // $middleware->append(\App\Http\Middleware\EncryptCookies::class);
        // $middleware->append(\Illuminate\Session\Middleware\StartSession::class);
        // $middleware->append(\Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class);
        // $middleware->append(\Illuminate\View\Middleware\ShareErrorsFromSession::class);
        // $middleware->append(\App\Http\Middleware\VerifyCsrfToken::class);
        // $middleware->append(\App\Http\Middleware\CheckDomain::class);
        // $middleware->append(\Illuminate\Routing\Middleware\SubstituteBindings::class);
        //
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->withSchedule(function (Schedule $schedule) {
        $schedule->command('app:check-failed-jobs')->everyTenMinutes();

        // リマインダメール送信（本番: 2日に1回 朝7:30、それ以外: テスト用に1分おき）
        if (env('APP_DEBUG', false) == false || app()->environment('production')) {
            $schedule->call([Task::class, 'sendReminderEmails'])->cron('30 7 */2 * *');
        }
        // ここに、reminders を読み込んでスケジュールに登録する処理を追加する
        Reminder::where('is_active', true)->each(function ($reminder) use ($schedule) {
            [$class, $method] = explode('@', $reminder->function, 2);
            $schedule->call([$class, $method], ['reminder_id' => $reminder->id])->cron($reminder->schedule); // 引数にはreminder_idを渡す
        });
    });

$application = $app->create();

$envFile = getenv('X_APP_ENV_FILE') ?: '.env';
$application->loadEnvironmentFrom(basename($envFile));

return $application;
