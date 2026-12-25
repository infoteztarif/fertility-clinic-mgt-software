<?php

namespace Tests\Feature;

use App\Models\Couple;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('tabs')]
    public function test_tab_renders_with_demo_data(string $tab): void
    {
        $this->seed();

        $this->actingAs(User::factory()->create())->get("/?tab={$tab}")->assertOk();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function tabs(): array
    {
        $tabs = ['overview', 'leads', 'couples', 'cycles', 'laboratory', 'transfers', 'failures', 'antenatal', 'deliveries', 'pediatrics', 'cryobank', 'settings'];

        return array_combine($tabs, array_map(fn (string $tab): array => [$tab], $tabs));
    }

    public function test_benchmarks_are_blank_without_data(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/')->assertOk();

        $this->assertSame([null], array_values(array_unique($response->viewData('benchmarks'))));
    }

    public function test_benchmarks_are_calculated_from_recorded_cycles(): void
    {
        $this->seed();

        $response = $this->actingAs(User::factory()->create())->get('/');

        // Demo lab totals: 21 mature, 17 fertilized, 8 blastocysts.
        $this->assertSame(81.0, $response->viewData('benchmarks')['fertilization']);
        $this->assertSame(47.1, $response->viewData('benchmarks')['blastulation']);
        $response->assertSee('81.0%');
    }

    public function test_failure_analysis_shows_recorded_lab_data_for_a_couple_without_a_partner(): void
    {
        $this->seed();
        Couple::query()->update(['husband_id' => null]);

        $this->actingAs(User::factory()->create())->get('/?tab=failures')
            ->assertOk()
            ->assertSee('No Partner')
            ->assertSee('4 (2 MII mature)')
            ->assertSee('8 (7 MII mature)')
            ->assertDontSee('Standard Swim-up (Untreated high DFI: 38%)');
    }
}
