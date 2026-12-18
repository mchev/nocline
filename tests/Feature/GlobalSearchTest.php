<?php

use App\Models\User;
use App\Modules\Alertes\Models\NotificationChannel;
use App\Modules\Checks\Enums\CheckCategory;
use App\Modules\Checks\Enums\CheckType;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Services\CheckResultRecorder;
use App\Modules\Groups\Models\Group;
use App\Modules\Hosts\Models\Host;
use App\Modules\Incidents\Models\Incident;

/**
 * @return list<array<string, mixed>>
 */
function searchFor(User $user, string $q): array
{
    return test()->actingAs($user)->getJson(route('search', ['q' => $q]))->assertOk()->json('results');
}

it('requires a login', function () {
    $this->getJson(route('search', ['q' => 'shop']))->assertUnauthorized();
});

it('finds monitors, servers, groups and channels, ignoring case and internal checks', function () {
    Check::factory()->create(['name' => 'Shop checkout', 'target' => 'https://shop.example.com']);
    Check::factory()->create(['name' => 'Shop — agent', 'type' => CheckType::Agent, 'category' => CheckCategory::Server, 'target' => '']);
    Host::factory()->enrolled()->create(['name' => 'web-shop-01']);
    Group::factory()->create(['name' => 'Shopify clients']);
    NotificationChannel::create(['name' => 'Shop alerts', 'type' => 'webhook', 'config' => [], 'enabled' => true]);

    $results = collect(searchFor(User::factory()->admin()->create(), 'SHOP'));

    expect($results->pluck('type')->unique()->sort()->values()->all())->toBe(['channel', 'check', 'group', 'host'])
        ->and($results->where('type', 'check')->pluck('title')->all())->toBe(['Shop checkout']);
});

it('treats wildcards in the query as plain text', function () {
    Check::factory()->create(['name' => 'a%c literal']);
    Check::factory()->create(['name' => 'abc other']);

    expect(collect(searchFor(User::factory()->create(), 'a%c'))->pluck('title')->all())->toBe(['a%c literal']);
});

it('hides alert channels from viewers', function () {
    NotificationChannel::create(['name' => 'Ops slack', 'type' => 'slack', 'config' => [], 'enabled' => true]);

    expect(searchFor(User::factory()->create(), 'ops'))->toBe([])
        ->and(searchFor(User::factory()->admin()->create(), 'ops'))->toHaveCount(1);
});

it('offers quick actions only to people allowed to run them', function () {
    $host = Host::factory()->enrolled()->create(['name' => 'db-01']);
    $check = Check::factory()->create(['name' => 'db port', 'failure_threshold' => 1]);
    app(CheckResultRecorder::class)->record($check, false, null, 'refused');

    $actionKeys = fn (User $u, string $q) => collect(searchFor($u, $q))->flatMap(fn ($r) => array_column($r['actions'], 'key'))->sort()->values()->all();

    expect($actionKeys(User::factory()->admin()->create(), 'db'))->toBe(['acknowledge', 'archive', 'pause', 'resolve', 'snooze'])
        ->and($actionKeys(User::factory()->tech()->create(), 'db'))->toBe(['acknowledge', 'pause', 'resolve', 'snooze'])
        ->and($actionKeys(User::factory()->create(), 'db'))->toBe([]);

    $host->forceFill(['archived_at' => now()])->save();
    $hostResult = collect(searchFor(User::factory()->admin()->create(), 'db-01'))->firstWhere('type', 'host');
    expect(array_column($hostResult['actions'], 'key'))->toBe(['restore']);
});

it('runs the offered actions through the regular routes', function () {
    $check = Check::factory()->create(['name' => 'blog', 'failure_threshold' => 1]);
    app(CheckResultRecorder::class)->record($check, false, null, 'boom');
    $admin = User::factory()->admin()->create();
    $result = collect(searchFor($admin, 'blog'));

    foreach (['acknowledge', 'pause'] as $key) {
        $action = $result->flatMap(fn ($r) => $r['actions'])->firstWhere('key', $key);
        $this->actingAs($admin)->post($action['url'], $action['data'])->assertRedirect();
    }

    expect(Incident::query()->sole()->acknowledged_at)->not->toBeNull()
        ->and($check->fresh()->enabled)->toBeFalse();
});

it('lists open incidents first when nothing is typed, consequences left out', function () {
    $root = Check::factory()->create(['name' => 'root', 'failure_threshold' => 1]);
    $child = Check::factory()->create(['name' => 'child', 'failure_threshold' => 1]);
    app(CheckResultRecorder::class)->record($root, false, null, 'x');
    app(CheckResultRecorder::class)->record($child, false, null, 'y');
    Incident::query()->where('check_id', $child->id)->update(['caused_by_incident_id' => Incident::query()->where('check_id', $root->id)->value('id')]);

    $results = searchFor(User::factory()->admin()->create(), '');

    expect($results)->toHaveCount(1)->and($results[0]['type'])->toBe('incident');
});
