<?php

use App\Models\User;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Services\CheckExecutor;
use App\Modules\Probes\Models\Probe;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

function httpCheck(array $config = [], ?array $credentials = null): Check
{
    return Check::factory()->create([
        'target' => 'https://api.example.test/health',
        'config' => $config,
        'credentials' => $credentials,
    ]);
}

it('sends the configured method, headers, body and basic auth', function () {
    Http::fake(['*' => Http::response(['status' => 'ok'])]);
    $check = httpCheck(
        ['method' => 'POST', 'headers' => ['X-Env' => 'prod'], 'body' => '{"ping":1}'],
        ['username' => 'ops', 'password' => 's3cret'],
    );

    $result = app(CheckExecutor::class)->execute($check);

    expect($result['ok'])->toBeTrue();
    Http::assertSent(fn (Request $r) => $r->method() === 'POST'
        && $r->header('X-Env') === ['prod']
        && $r->body() === '{"ping":1}'
        && $r->header('Authorization') === ['Basic '.base64_encode('ops:s3cret')]);
});

it('asserts a json field and an absent keyword', function (array $config, bool $ok, ?string $error) {
    Http::fake(['*' => Http::response(['status' => 'ok', 'checks' => [['db' => true]], 'count' => 3])]);

    $result = app(CheckExecutor::class)->execute(httpCheck($config));

    expect($result['ok'])->toBe($ok)
        ->and($result['error'])->toBe($error);
})->with([
    'nested bool' => [['json_path' => 'checks.0.db', 'json_expected' => 'true'], true, null],
    'number' => [['json_path' => 'count', 'json_expected' => '3'], true, null],
    'mismatch' => [['json_path' => 'status', 'json_expected' => 'down'], false, 'JSON status = ok, expected down'],
    'missing path' => [['json_path' => 'nope'], false, 'JSON path nope not found'],
    'keyword absent ok' => [['keyword' => 'error', 'keyword_mode' => 'absent'], true, null],
    'keyword absent fails' => [['keyword' => 'ok', 'keyword_mode' => 'absent'], false, 'Unwanted keyword found'],
]);

it('stores credentials encrypted and never exposes them', function () {
    $check = httpCheck([], ['bearer_token' => 'tok-123']);

    expect(DB::table('checks')->where('id', $check->id)->value('credentials'))->not->toContain('tok-123')
        ->and($check->toArray())->not->toHaveKey('credentials');
});

it('keeps stored secrets on blank fields, clears config keys sent empty', function () {
    $check = httpCheck(['keyword' => 'ok', 'method' => 'POST'], ['username' => 'ops', 'password' => 's3cret']);

    $this->actingAs(User::factory()->admin()->create())
        ->patch(route('checks.update', $check), [
            'name' => $check->name,
            'type' => 'http',
            'target' => $check->target,
            'config' => ['keyword' => '', 'method' => 'PUT'],
            'credentials' => ['username' => 'ops2', 'password' => ''],
        ])
        ->assertSessionHasNoErrors();

    $check->refresh();

    expect($check->config)->toBe(['method' => 'PUT'])
        ->and($check->credentials)->toBe(['username' => 'ops2', 'password' => 's3cret']);

    $this->patch(route('checks.update', $check), [
        'name' => $check->name, 'type' => 'http', 'target' => $check->target,
        'credentials' => ['clear' => true],
    ]);

    expect($check->fresh()->credentials)->toBeNull();
});

it('rejects invalid header names and json paths', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('checks.store'), [
            'name' => 'x', 'type' => 'http', 'target' => 'https://a.test',
            'config' => ['headers' => ['Bad Header' => 'v'], 'json_path' => 'a..b'],
        ])
        ->assertSessionHasErrors(['config.headers', 'config.json_path']);
});

it('passes http options and secrets to probes', function () {
    $probe = Probe::create(['name' => 'eu', 'role' => 'external']);
    $probe->forceFill(['api_token_hash' => Probe::hashToken('prp_t'), 'enrolled_at' => now()])->save();
    $check = httpCheck(['method' => 'HEAD', 'follow_redirects' => true], ['bearer_token' => 'tok']);
    $check->update(['execution' => 'probe']);

    $work = $this->withToken('prp_t')->getJson(route('api.probe.work', ['capabilities' => 'http']))->json('checks');
    $payload = collect($work)->firstWhere('id', $check->id);

    expect($payload['config'])->toMatchArray(['method' => 'HEAD', 'follow_redirects' => true, 'bearer_token' => 'tok']);
});
