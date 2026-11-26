<?php

use App\Filament\Auth\Login;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = User::factory()->create();
    $this->actingAs($this->me);
});

test('users are listed', function () {
    $other = User::factory()->create();

    Livewire::test(ListUsers::class)->loadTable()->assertCanSeeTableRecords([$this->me, $other]);
});

test('a user can be created with a hashed password', function () {
    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Sam Tester',
            'email' => 'sam@example.com',
            'password' => 'correct-horse',
            'password_confirmation' => 'correct-horse',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $user = User::query()->where('email', 'sam@example.com')->sole();

    expect(Hash::check('correct-horse', $user->password))->toBeTrue();
});

test('creating a user validates email and password', function () {
    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Dup',
            'email' => $this->me->email,
            'password' => 'short',
            'password_confirmation' => 'different',
        ])
        ->call('create')
        ->assertHasFormErrors(['email' => 'unique', 'password']);
});

test('editing without a password keeps the current one', function () {
    $user = User::factory()->create();
    $hash = $user->password;

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['name' => 'Renamed', 'password' => '', 'password_confirmation' => ''])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->fresh()->name)->toBe('Renamed')
        ->and($user->fresh()->password)->toBe($hash);
});

test('editing can change the password', function () {
    $user = User::factory()->create();

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['password' => 'a-new-password', 'password_confirmation' => 'a-new-password'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Hash::check('a-new-password', $user->fresh()->password))->toBeTrue();
});

test('other users can be deleted', function () {
    $user = User::factory()->create();

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->callAction(DeleteAction::class);

    expect(User::query()->whereKey($user->id)->exists())->toBeFalse();
});

test('you cannot delete your own account', function () {
    Livewire::test(EditUser::class, ['record' => $this->me->getRouteKey()])
        ->assertActionHidden(DeleteAction::class);

    Livewire::test(ListUsers::class)
        ->selectTableRecords([$this->me])
        ->callAction(TestAction::make('delete')->table()->bulk());

    expect(User::query()->whereKey($this->me->id)->exists())->toBeTrue();
});

test('email alerts can be switched off for a user', function () {
    $user = User::factory()->create();

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['receives_alerts' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->fresh()->receives_alerts)->toBeFalse();
});

test('changing your own password keeps you signed in', function () {
    Livewire::test(EditUser::class, ['record' => $this->me->getRouteKey()])
        ->fillForm(['password' => 'my-new-password', 'password_confirmation' => 'my-new-password'])
        ->call('save')
        ->assertHasNoFormErrors();

    $newHash = $this->me->fresh()->password;

    expect(session('password_hash_web'))->toBe($newHash)
        ->and(auth()->user()->getAuthPassword())->toBe($newHash);
});

test('changing another user\'s password leaves your session alone', function () {
    $other = User::factory()->create();

    Livewire::test(EditUser::class, ['record' => $other->getRouteKey()])
        ->fillForm(['password' => 'their-new-password', 'password_confirmation' => 'their-new-password'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(session()->has('password_hash_web'))->toBeFalse();
});

test('logging in always remembers you and shows no remember me checkbox', function () {
    auth()->logout();
    $user = User::factory()->create(['password' => 'correct-horse']);

    $this->get('/login')->assertOk()->assertDontSee('Remember me');

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'correct-horse'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->remember_token)->not->toBeNull()
        ->and(auth()->guard()->viaRemember() || filled(auth()->guard()->getCookieJar()->queued(auth()->guard()->getRecallerName())))->toBeTrue();
});
