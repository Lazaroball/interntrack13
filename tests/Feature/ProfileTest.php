<?php

use App\Models\User;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get('/profile');

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $user->refresh();

    $this->assertSame('Test User', $user->name);
    $this->assertSame('test@example.com', $user->email);
    $this->assertNull($user->email_verified_at);
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $this->assertNotNull($user->refresh()->email_verified_at);
});

test('there is no way to delete the account from the profile page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/profile')->assertOk()->assertDontSee('Delete Account');
    $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertStatus(405);
    $this->assertModelExists($user);
});

test('coordinator and supervisor see the InternTrack profile page', function (string $role) {
    $user = User::factory()->create(['role' => $role]);

    $this->withoutVite();

    $this->actingAs($user)->get('/profile')
        ->assertOk()
        ->assertSee('Profile Settings')
        ->assertSee('Update Password')
        ->assertDontSee('Laravel');
})->with(['coordinator', 'supervisor']);

test('password can be changed from the profile page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->from('/profile')->put('/password', [
        'current_password'      => 'password',
        'password'              => 'new-Password-123',
        'password_confirmation' => 'new-Password-123',
    ])->assertSessionHasNoErrors()->assertRedirect('/profile');

    expect(\Illuminate\Support\Facades\Hash::check('new-Password-123', $user->fresh()->password))->toBeTrue();
});
