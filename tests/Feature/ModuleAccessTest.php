<?php

namespace Tests\Feature;

use App\Models\Couple;
use App\Models\CryobankStorage;
use App\Models\CycleOutcome;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RouteInstance;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ModuleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_receptionist_cannot_promote_own_account(): void
    {
        $user = User::factory()->role('Clinic Receptionist / CRM')->create();

        $this->actingAs($user)->post("/settings/users/{$user->id}/update", [
            'name' => $user->name, 'email' => $user->email, 'role' => User::ADMIN_ROLE, 'status' => 'Active',
        ])->assertForbidden();

        $this->assertSame('Clinic Receptionist / CRM', $user->fresh()->role);
    }

    public function test_receptionist_cannot_delete_a_cryobank_specimen(): void
    {
        $this->seed();
        $specimen = CryobankStorage::firstOrFail();

        $this->actingAs(User::factory()->role('Clinic Receptionist / CRM')->create())
            ->post("/cryo/{$specimen->id}/delete")->assertForbidden();

        $this->assertModelExists($specimen);
    }

    public function test_consent_file_is_limited_to_roles_with_the_couples_module(): void
    {
        $this->seed();
        Storage::fake('local');
        $couple = Couple::firstOrFail();

        $this->actingAs(User::factory()->role('Clinic Receptionist / CRM')->create())
            ->post("/couples/{$couple->id}/upload-consent", ['signed_consent_file' => UploadedFile::fake()->create('scan.pdf', 10, 'application/pdf')]);
        $this->get("/couples/{$couple->id}/consent-file")->assertOk();

        $this->actingAs(User::factory()->role('Consultant Pediatrician')->create())
            ->get("/couples/{$couple->id}/consent-file")->assertForbidden();
    }

    public function test_every_clinical_action_declares_a_module(): void
    {
        $unguarded = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteInstance $route): bool => str_starts_with((string) $route->getName(), 'ivf.'))
            ->reject(fn (RouteInstance $route): bool => collect($route->gatherMiddleware())->contains(fn (string $name): bool => str_starts_with($name, 'module:')))
            ->map->getName()->values()->all();

        $this->assertSame(['ivf.home', 'ivf.users.password'], $unguarded);
    }

    public function test_embryologist_can_update_an_outcome(): void
    {
        $this->seed();
        $outcome = CycleOutcome::firstOrFail();

        $this->actingAs(User::factory()->role('Chief Embryologist')->create())
            ->post("/outcomes/{$outcome->id}/update", ['betahcg_day14' => 120])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('cycle_outcomes', ['id' => $outcome->id, 'betahcg_day14' => 120]);
    }

    public function test_admin_cannot_suspend_own_account(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->post("/settings/users/{$admin->id}/update", [
            'name' => $admin->name, 'email' => $admin->email, 'role' => $admin->role, 'status' => 'Suspended',
        ])->assertSessionHasErrors('user');

        $this->assertTrue($admin->fresh()->isActive());
    }

    public function test_denied_module_message_is_shown(): void
    {
        $this->actingAs(User::factory()->role('Senior Clinical Nurse')->create())
            ->followingRedirects()->get('/?tab=settings')->assertSee('Access restricted');
    }
}
