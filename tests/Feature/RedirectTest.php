<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\Support\EventFixture;
use Tests\TestCase;

class RedirectTest extends TestCase
{
    use DatabaseMigrations, EventFixture;

    public function test_logged_in_staff_reenter_their_panel_from_footer_login_link(): void
    {
        $this->get('/masuk')->assertOk();
        foreach (['admin'=>'/panel', 'race_pack'=>'/petugas/race-pack/dashboard', 'booth'=>'/petugas/booth'] as $role=>$destination) {
            $this->actingAs(User::factory()->create(['role'=>$role, 'active'=>true]));
            $this->get('/masuk')->assertRedirect('/panel');
            $this->get('/panel')->assertStatus($role==='admin' ? 200 : 302);
            if ($role!=='admin') $this->get('/panel')->assertRedirect($destination);
        }
    }

    public function test_institution_changes_return_to_institution_page_without_referer(): void
    {
        $this->actingAs($this->admin())->get('/')->assertOk();
        $this->withHeaders(['X-Inertia'=>'true','X-Requested-With'=>'XMLHttpRequest','X-Inertia-Version'=>app(\App\Http\Middleware\InertiaMiddleware::class)->version(\Illuminate\Http\Request::create('/panel'))]);
        $this->get('/panel')->assertOk();
        $this->post('/admin/data/institutions',['name'=>'Instansi Uji Redirect','prefix'=>'08','active'=>true])->assertRedirect('/admin/instansi');
        $institution=Institution::firstOrFail();
        $this->put('/admin/data/institutions/'.$institution->id,['name'=>'Instansi Uji Diperbarui','prefix'=>'08','active'=>true])->assertRedirect('/admin/instansi');
        $this->delete('/admin/data/institutions/'.$institution->id)->assertRedirect('/admin/instansi');
        $this->assertDatabaseMissing('institutions',['id'=>$institution->id]);
    }
    public function test_admin_validation_errors_return_to_institution_page_without_referer(): void
    {
        $this->actingAs($this->admin())->get('/')->assertOk();
        $this->withHeaders(['X-Inertia'=>'true','X-Requested-With'=>'XMLHttpRequest','X-Inertia-Version'=>app(\App\Http\Middleware\InertiaMiddleware::class)->version(\Illuminate\Http\Request::create('/panel'))]);
        $this->get('/panel')->assertOk();
        $this->post('/admin/data/institutions',['name'=>'','prefix'=>'08','active'=>true])
            ->assertRedirect('/admin/instansi')->assertSessionHasErrors('name');
        $this->assertDatabaseCount('institutions',0);
    }

}
