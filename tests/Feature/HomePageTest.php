<?php

namespace Tests\Feature;

use App\Models\DemoRequest;
use App\Models\Plan;
use App\Models\School;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_shows_branding_and_public_plans(): void
    {
        Plan::factory()->create(['name' => 'Starter', 'tagline' => 'For small schools']);
        Plan::factory()->create(['name' => 'Hidden Plan', 'show_on_website' => false]);
        Plan::factory()->create(['name' => 'Retired Plan', 'is_active' => false]);

        $this->get('http://localhost/')
            ->assertOk()
            ->assertSee('AivraSol')
            ->assertSee('AivraSol')
            ->assertSee('Starter')
            ->assertSee('For small schools')
            ->assertDontSee('Hidden Plan')
            ->assertDontSee('Retired Plan');
    }

    public function test_home_page_only_sells_what_is_built(): void
    {
        Plan::factory()->create(['name' => 'Everything', 'modules' => ['students', 'fees', 'library', 'transport', 'hr_payroll']]);

        $html = $this->get('/')->assertOk()
            ->assertSee('Class 7-B attendance')          // the register in the hero
            ->assertSee('Not built yet')
            ->assertSee('name="r4" value="A"', false)    // a real form, works without JavaScript
            ->getContent();

        // Unbuilt modules appear once, in the "not built yet" line, never as plan features
        $this->assertSame(1, substr_count($html, 'Library'));
        $this->assertSame(1, substr_count($html, 'Transport'));
        $this->assertStringContainsString('Fees &amp; Invoices', $html);
        $this->assertStringNotContainsString('payroll, every school', $html);
    }

    public function test_visitor_can_request_a_demo(): void
    {
        $this->post('http://localhost/demo-request', [
            'name' => 'Ali Khan',
            'school_name' => 'City Model School',
            'phone' => '03001234567',
            'city' => 'Lahore',
            'students' => 450,
        ])->assertRedirect()->assertSessionHas('demo_success');

        $this->assertDatabaseHas('demo_requests', ['school_name' => 'City Model School', 'status' => 'new']);
    }

    public function test_demo_request_requires_name_school_and_phone(): void
    {
        $this->post('http://localhost/demo-request', [])->assertSessionHasErrors(['name', 'school_name', 'phone']);

        $this->assertSame(0, DemoRequest::count());
    }

    public function test_demo_seeder_creates_two_schools_that_can_sign_in(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertSame(2, School::count());
        $this->post('http://localhost/greenfield/login', ['email' => 'admin@greenfield.test', 'password' => 'password'])
            ->assertRedirect('http://localhost/greenfield/dashboard');
    }
}
