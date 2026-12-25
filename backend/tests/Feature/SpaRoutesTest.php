<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

/** The catch-all that serves the Vue app for every page address. */
class SpaRoutesTest extends TestCase
{
    public function test_page_addresses_serve_the_app(): void
    {
        $this->get('/')->assertOk();
        $this->get('/dashboard/orders')->assertOk();
        // Only the folder itself is reserved, not names that start like it.
        $this->get('/assets-of-ours')->assertOk();
    }

    public function test_a_missing_page_file_is_not_found(): void
    {
        $this->get('/assets/MenuDesign-old123.js')->assertNotFound();
    }
}
