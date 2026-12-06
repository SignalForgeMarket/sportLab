<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;

it('asks for strong passwords in production only', function () {
    expect(Password::defaults()->toPasswordRulesString())->toBe('minlength: 8;');

    app()->detectEnvironment(fn () => 'production');
    try {
        $rule = Password::defaults();
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }

    expect($rule)->toBeInstanceOf(Password::class)
        ->and($rule->toPasswordRulesString())->toBe('minlength: 12; required: lower; required: upper; required: digit; required: special;');
});

function requestWithSession(array $input = [], array $session = []): Request
{
    $request = Request::create('/x', 'POST', $input, server: ['REMOTE_ADDR' => '10.0.0.1']);
    $store = app('session')->driver();
    $store->setId(str_repeat('a', 40));
    foreach ($session as $key => $value) {
        $store->put($key, $value);
    }
    $request->setLaravelSession($store);

    return $request;
}

it('limits two-factor challenges per login attempt', function () {
    $limit = RateLimiter::limiter('two-factor')(requestWithSession(session: ['login.id' => 42]));

    expect($limit->maxAttempts)->toBe(5)
        ->and($limit->key)->toBe(42);
});

it('limits passkey attempts per credential, or per session', function () {
    $limiter = RateLimiter::limiter('passkeys');

    $byCredential = $limiter(requestWithSession(['credential' => ['id' => 'cred-1']]));
    $bySession = $limiter(requestWithSession());

    expect($byCredential->maxAttempts)->toBe(10)
        ->and($byCredential->key)->toBe('cred-1|10.0.0.1')
        ->and($bySession->key)->toBe(str_repeat('a', 40).'|10.0.0.1');
});
