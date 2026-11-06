<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\EventFixture;
use Tests\TestCase;

class AdminPagesTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_sidebar_pages_have_direct_urls_and_survive_reload(): void
    {
        $this->actingAs($this->admin());
        foreach (config('admin.pages') as $section => $page) {
            if (in_array($section, ['reviews', 'institution_directory', 'logs'])) {
                $component = match ($section) {
                    'reviews' => 'ReviewSubmissions', 'institution_directory' => 'Institutions', 'logs' => 'SystemLogs',
                };
                $this->get($page['path'])->assertOk()->assertInertia(fn (Assert $view) => $view
                    ->component($component)->where('admin_navigation.'.$section.'.path', $page['path']));
                $this->get($page['path'])->assertOk()->assertInertia(fn (Assert $view) => $view->component($component));

                continue;
            }
            $this->get($page['path'])->assertOk()->assertInertia(fn (Assert $view) => $view
                ->component('Admin')->where('section', $section)->where('page_title', $page['label'])
                ->where('admin_navigation.'.$section.'.path', $page['path']));
            $this->get($page['path'])->assertOk()->assertInertia(fn (Assert $view) => $view->where('section', $section));
        }
        $this->get('/admin/menu-tidak-ada')->assertNotFound();
    }

    public function test_admin_pages_remain_restricted_to_active_administrators(): void
    {
        foreach (config('admin.pages') as $section => $page) {
            if ($section !== 'summary') {
                $this->get($page['path'])->assertRedirect('/masuk');
            }
        }
        foreach (['race_pack', 'booth'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => true]));
            foreach (config('admin.pages') as $section => $page) {
                if ($section !== 'summary') {
                    $this->get($page['path'])->assertForbidden();
                }
            }
        }
        $admin = $this->admin();
        $admin->update(['active' => false]);
        $this->actingAs($admin->fresh())->get('/admin/instansi')->assertForbidden();
    }
}
