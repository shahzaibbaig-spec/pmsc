<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class CanonicalHostTest extends TestCase
{
    public function test_www_login_redirects_before_rendering_the_form(): void
    {
        config(['app.url' => 'https://kortedu.houroflight.com']);

        $this->get('https://www.kortedu.houroflight.com/login?source=bookmark')
            ->assertStatus(308)
            ->assertRedirect('https://kortedu.houroflight.com/login?source=bookmark');
    }

    public function test_old_login_posts_receive_a_method_preserving_redirect(): void
    {
        config(['app.url' => 'https://kortedu.houroflight.com']);

        $this->post('https://www.kortedu.houroflight.com/login')
            ->assertStatus(308)
            ->assertRedirect('https://kortedu.houroflight.com/login');
    }

    public function test_canonical_host_does_not_redirect_in_a_loop(): void
    {
        config(['app.url' => 'https://kortedu.houroflight.com']);
        Route::get('/_test/host', static fn () => response('ok'));

        $this->get('https://kortedu.houroflight.com/_test/host')->assertOk();
    }

    public function test_another_school_host_is_not_redirected_to_kort(): void
    {
        config(['app.url' => 'https://hss.houroflight.com']);
        Route::get('/_test/host', static fn () => response('ok'));

        $this->get('https://hss.houroflight.com/_test/host')->assertOk();
    }

    public function test_unrelated_hosts_are_not_rewritten(): void
    {
        config(['app.url' => 'https://kortedu.houroflight.com']);
        Route::get('/_test/host', static fn () => response('ok'));

        $this->get('http://localhost/_test/host')->assertOk();
    }

    public function test_subdirectory_paths_are_preserved(): void
    {
        config(['app.url' => 'https://school.example/portal']);

        $this->get('https://www.school.example/portal/login?source=phone')
            ->assertStatus(308)
            ->assertRedirect('https://school.example/portal/login?source=phone');
    }
}
