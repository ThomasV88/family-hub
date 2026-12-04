<?php

use App\Jobs\RecordHeartbeat;
use App\Medical\Ai\CheckLoginJob;
use App\Medical\Ai\KeepAliveJob;
use App\Models\ApiIdempotencyKey;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new RecordHeartbeat('schedule'))->everyMinute()->name('record-heartbeat')->withoutOverlapping();
Schedule::command('reminders:enqueue')->everyMinute()->name('reminders-enqueue')->withoutOverlapping();
Schedule::command('shopping:enqueue-reminders')->everyMinute()->name('shopping-enqueue-reminders')->withoutOverlapping();
Schedule::command('outbox:dispatch')->everyMinute()->name('outbox-dispatch')->withoutOverlapping();
Schedule::command('outbox:prune')->daily()->name('outbox-prune');
Schedule::command('occasions:enqueue')->hourly()->name('occasions-enqueue')->withoutOverlapping();
Schedule::command('wishlist:prune')->daily()->name('wishlist-prune');
// Failed jobs keep a serialised mail (with its recipient address): drop them after three days.
Schedule::command('queue:prune-failed --hours=72')->daily()->name('queue-prune-failed');
Schedule::command('finance:prune-imports')->daily()->name('finance-prune-imports');
Schedule::command('medical:prune-orphans')->daily()->name('medical-prune-orphans');
Schedule::command('medical:expire-upload-batches')->hourly()->withoutOverlapping()->name('medical-expire-upload-batches');
Schedule::command('medical:enqueue-reminders')->hourly()->withoutOverlapping()->name('medical-enqueue-reminders');

// AI extraction maintenance (08-14): login health, stuck runs, 12-month call history.
Schedule::job(new CheckLoginJob)->everyFiveMinutes()->name('ai-check-login');
// One minimal Codex call a day so the subscription token refreshes by use (issue #34).
Schedule::job(new KeepAliveJob)->dailyAt('05:15')->name('ai-keep-alive');
Schedule::command('ai:reap-stuck')->everyFiveMinutes()->withoutOverlapping()->name('ai-reap-stuck');
Schedule::command('ai:resume-waiting')->everyMinute()->withoutOverlapping()->name('ai-resume-waiting');
Schedule::command('ai:upload-batch-tick')->everyMinute()->withoutOverlapping()->name('ai-upload-batch-tick');
Schedule::command('ai:bulk-tick')->everyFiveMinutes()->withoutOverlapping()->name('ai-bulk-tick');
Schedule::command('ai:prune-calls')->daily()->name('ai-prune-calls');

// Recipe import maintenance (12-14): stuck imports, abandoned drafts, row retention.
Schedule::command('recipes:reap-imports')->everyFiveMinutes()->withoutOverlapping()->name('recipes-reap-imports');
Schedule::command('recipes:prune-imports')->daily()->name('recipes-prune-imports');
Schedule::command('passport:purge --hours=168')->daily()->name('passport-purge');
Schedule::command('oauth:prune-clients')->everyTenMinutes()->name('oauth-prune-clients')->withoutOverlapping();
Schedule::command('model:prune', ['--model' => [ApiIdempotencyKey::class]])->daily()->name('api-idempotency-prune');
