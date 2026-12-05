<?php

namespace Tests\Feature;

use Tests\TestCase;

final class RequestLocaleTest extends TestCase
{
    public function test_bengali_validation_messages_are_selected_for_bengali_requests(): void
    {
        $originalLocale = app()->getLocale();

        $this->withHeader('Accept-Language', 'bn')
            ->postJson('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['email', 'password']])
            ->assertJsonPath('errors.email.0', 'ইমেইল ঘরটি পূরণ করা আবশ্যক।');

        $this->assertSame($originalLocale, app()->getLocale());
    }

    public function test_unsupported_request_locales_fall_back_to_the_application_locale(): void
    {
        $this->withHeader('Accept-Language', 'fr')
            ->postJson('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['email', 'password']])
            ->assertJsonPath('errors.email.0', 'The email field is required.');
    }
}
