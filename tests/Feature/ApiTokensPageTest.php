<?php

use App\Filament\Pages\ApiTokens;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

test('the page lists only your own tokens', function () {
    $this->user->createToken('mine', ['read']);
    User::factory()->create()->createToken('theirs', ['read']);

    $this->get(ApiTokens::getUrl())->assertOk();

    Livewire::test(ApiTokens::class)->loadTable()->assertSee('mine')->assertDontSee('theirs');
});

test('a read only token can be created and is shown once', function () {
    Livewire::test(ApiTokens::class)
        ->callAction(TestAction::make('createToken')->table(), [
            'name' => 'Claude',
            'access' => 'read',
            'expires_in_days' => '30',
        ])
        ->assertHasNoActionErrors()
        ->assertActionMounted('showToken');

    $token = PersonalAccessToken::query()->sole();

    expect($token->name)->toBe('Claude')
        ->and($token->abilities)->toBe(['read'])
        ->and($token->expires_at->isSameDay(now()->addDays(30)))->toBeTrue();
});

test('a read and write token that never expires can be created', function () {
    Livewire::test(ApiTokens::class)
        ->callAction(TestAction::make('createToken')->table(), [
            'name' => 'Fixer',
            'access' => 'write',
            'expires_in_days' => 'never',
        ]);

    $token = PersonalAccessToken::query()->sole();

    expect($token->abilities)->toBe(['read', 'write'])
        ->and($token->expires_at)->toBeNull();
});

test('a token can be revoked', function () {
    $this->user->createToken('old', ['read']);
    $token = PersonalAccessToken::query()->sole();

    Livewire::test(ApiTokens::class)->callAction(TestAction::make('revoke')->table($token));

    expect(PersonalAccessToken::query()->count())->toBe(0);
});
