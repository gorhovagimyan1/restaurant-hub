<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FriendlyErrorsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('api')->get('api/test-crash', fn () => throw new \ErrorException('Attempt to read property "value" on null'));
    }

    public function test_a_crash_shows_a_friendly_message_not_the_php_error(): void
    {
        config(['app.debug' => false]);

        $this->getJson('/api/test-crash')
            ->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Something went wrong on our side. Please try again in a moment.')
            ->assertDontSee('property');
    }

    public function test_the_friendly_message_is_translated(): void
    {
        config(['app.debug' => false]);

        $this->getJson('/api/test-crash', ['Accept-Language' => 'ru'])
            ->assertStatus(500)
            ->assertJsonPath('message', 'Что-то пошло не так на нашей стороне. Попробуйте ещё раз через минуту.');
    }
}
