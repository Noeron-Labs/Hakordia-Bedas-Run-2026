<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LettersTest extends TestCase
{
    public function test_participants_can_open_letters_without_logging_in(): void
    {
        $this->get('/persuratan')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Letters')->missing('options')->missing('result'));
    }
}
