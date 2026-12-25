<?php

namespace Tests\Feature;

use App\Models\AntenatalRecord;
use App\Models\BabyRecord;
use App\Models\ClinicSetting;
use App\Models\Couple;
use App\Models\CryobankStorage;
use App\Models\CycleOutcome;
use App\Models\EmbryoTransfer;
use App\Models\FollicularScan;
use App\Models\IvfCycle;
use App\Models\Lead;
use App\Models\Patient;
use App\Models\User;
use App\Models\VaccinationSchedule;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClinicWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 'Super Admin / Medical Director';

    private function user(string $role = self::ADMIN, string $status = 'Active'): User
    {
        return User::create([
            'name' => 'Test Staff',
            'email' => uniqid().'@example.com',
            'password' => 'secret123',
            'role' => $role,
            'status' => $status,
        ]);
    }

    private function couple(string $code = 'CPL-1', bool $withHusband = true): Couple
    {
        $wife = Patient::create(['mrn' => 'F-'.$code, 'first_name' => 'Asha', 'last_name' => 'Rao', 'gender' => 'Female', 'phone' => '1']);
        $husband = $withHusband
            ? Patient::create(['mrn' => 'M-'.$code, 'first_name' => 'Ravi', 'last_name' => 'Rao', 'gender' => 'Male', 'phone' => '2'])
            : null;

        return Couple::create(['couple_code' => $code, 'wife_id' => $wife->id, 'husband_id' => $husband?->id]);
    }

    private function cycle(?Couple $couple = null, array $attributes = []): IvfCycle
    {
        return IvfCycle::create([
            'couple_id' => ($couple ?? $this->couple())->id,
            'start_date' => '2026-01-01',
            'cycle_number' => 1,
            ...$attributes,
        ]);
    }

    private function deliveryPayload(AntenatalRecord $anc, array $extra = []): array
    {
        return [
            'antenatal_record_id' => $anc->id,
            'delivery_datetime' => '2026-03-05 10:00',
            'mode_of_delivery' => 'Emergency LSCS',
            'delivering_surgeon' => 'Dr. X',
            'baby_name' => 'Baby Rao',
            'baby_gender' => 'Female',
            'birth_weight_grams' => 2900,
            'apgar_1min' => 8,
            'apgar_5min' => 9,
            ...$extra,
        ];
    }

    private function anc(): AntenatalRecord
    {
        $cycle = $this->cycle();

        return AntenatalRecord::create(['couple_id' => $cycle->couple_id, 'cycle_id' => $cycle->id, 'edd' => '2026-03-01']);
    }

    // --- Access & security ------------------------------------------------

    public function test_documented_demo_accounts_can_sign_in_after_seeding(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (['admin', 'embryo', 'obgyn', 'nurse'] as $account) {
            $this->post('/login', ['email' => "{$account}@aura-ivf.com", 'password' => 'admin123']);
            $this->assertAuthenticated();
            $this->post('/logout');
        }
    }

    public function test_csrf_protection_is_not_disabled(): void
    {
        $this->get('/login');
        $this->assertNotContains('*', $this->app->make(ValidateCsrfToken::class)->getExcludedPaths());
    }

    public function test_receptionist_cannot_create_an_admin_or_touch_clinical_records(): void
    {
        $this->actingAs($this->user('Clinic Receptionist / CRM'));
        $cycle = $this->cycle();

        $this->post('/settings/users', [
            'name' => 'Evil', 'email' => 'evil@example.com', 'role' => self::ADMIN, 'status' => 'Active',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertForbidden();
        $this->post("/cycles/{$cycle->id}/delete")->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'evil@example.com']);
        $this->assertModelExists($cycle);
    }

    public function test_receptionist_can_still_add_a_lead(): void
    {
        $this->actingAs($this->user('Clinic Receptionist / CRM'));
        $this->post('/leads', ['wife_name' => 'A', 'phone' => '1', 'infertility_years' => 1, 'infertility_type' => 'Primary', 'source' => 'Walk-in'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('leads', 1);
    }

    public function test_suspended_staff_cannot_sign_in_or_keep_a_session(): void
    {
        $user = $this->user(status: 'Suspended');
        $this->post('/login', ['email' => $user->email, 'password' => 'secret123']);
        $this->assertGuest();

        $this->actingAs($user)->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_repeated_failed_logins_are_throttled(): void
    {
        $user = $this->user();
        foreach (range(1, 5) as $i) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'secret123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_logout_cannot_be_triggered_by_a_link(): void
    {
        $this->actingAs($this->user())->get('/logout')->assertMethodNotAllowed();
    }

    public function test_admin_cannot_lock_themselves_out(): void
    {
        $admin = $this->user();
        $this->actingAs($admin)->post("/settings/users/{$admin->id}/update", [
            'name' => 'A', 'email' => $admin->email, 'role' => self::ADMIN, 'status' => 'Suspended',
        ])->assertSessionHasErrors();
        $this->assertSame('Active', $admin->fresh()->status);
    }

    public function test_password_hash_is_hidden_from_serialisation(): void
    {
        $this->assertArrayNotHasKey('password', $this->user()->toArray());
    }

    // --- Pages ------------------------------------------------------------

    public static function tabs(): array
    {
        return array_map(fn ($t) => [$t], ['overview', 'leads', 'couples', 'cycles', 'laboratory', 'transfers', 'failures', 'antenatal', 'deliveries', 'pediatrics', 'cryobank', 'settings']);
    }

    #[DataProvider('tabs')]
    public function test_every_module_renders_with_demo_data_and_when_empty(string $tab): void
    {
        $this->actingAs($this->user());
        $this->get('/?tab='.$tab)->assertOk();
        $this->seed(DatabaseSeeder::class);
        $this->get('/?tab='.$tab)->assertOk();
    }

    public function test_unknown_or_malformed_tab_falls_back_to_overview(): void
    {
        $this->actingAs($this->user());
        $this->get('/?tab=nope')->assertOk()->assertSee('Registered Couples');
        $this->get('/?tab[]=x')->assertOk()->assertSee('Registered Couples');
    }

    public function test_error_messages_are_displayed(): void
    {
        $this->actingAs($this->user('Clinic Receptionist / CRM'))
            ->followingRedirects()->get('/?tab=settings')->assertSee('Access restricted');
    }

    public function test_overview_rates_come_from_records_not_constants(): void
    {
        $this->actingAs($this->user())->get('/')->assertDontSee('66.7%')->assertDontSee('84.2%');
        $this->post('/lab', ['cycle_id' => $this->cycle()->id, 'opu_date' => '2026-01-10', 'oocytes_retrieved' => 10, 'mii_mature_count' => 8, 'fertilized_2pn_count' => 6, 'day5_blast_count' => 3]);
        $this->get('/')->assertSee('75.0%')->assertSee('50.0%');
    }

    public function test_failure_page_shows_the_real_patient_and_survives_a_missing_partner(): void
    {
        $cycle = $this->cycle($this->couple('CPL-9', false));
        CycleOutcome::create(['cycle_id' => $cycle->id, 'is_failure' => true, 'failure_stage' => 'X', 'result_status' => 'Negative']);

        $this->actingAs($this->user())->get('/?tab=failures')->assertOk()
            ->assertSee('Asha Rao')->assertDontSee('Patel')->assertDontSee('high DFI: 38%');
    }

    // --- Workflows --------------------------------------------------------

    public function test_clinic_settings_are_saved(): void
    {
        $this->actingAs($this->user())->post('/settings/clinic', [
            'clinic_name' => 'My Clinic', 'art_reg_no' => 'A1', 'director_name' => 'Dr. Me', 'incubator_temp' => '37', 'ln2_alarm' => '10 cm',
        ]);
        $this->assertSame('My Clinic', ClinicSetting::getMasterSettings()->clinic_name);
    }

    public function test_lead_codes_do_not_collide_after_a_deletion(): void
    {
        $this->actingAs($this->user());
        $payload = ['wife_name' => 'A', 'phone' => '1', 'infertility_years' => 1, 'infertility_type' => 'Primary', 'source' => 'Walk-in'];
        $this->post('/leads', $payload);
        $this->post('/leads', $payload);
        $this->post('/leads/'.Lead::min('id').'/delete');
        $this->post('/leads', $payload)->assertRedirect();
        $this->assertDatabaseCount('leads', 2);
    }

    public function test_blank_required_field_on_update_is_a_validation_error_not_a_crash(): void
    {
        $lead = Lead::create(['lead_code' => 'L1', 'wife_name' => 'A', 'phone' => '1']);
        $this->actingAs($this->user())->post("/leads/{$lead->id}/update", ['wife_name' => ''])->assertSessionHasErrors('wife_name');
        $this->assertSame('A', $lead->fresh()->wife_name);
    }

    public function test_couple_can_be_registered_with_only_the_required_fields(): void
    {
        $this->actingAs($this->user())->post('/couples', [
            'wife_first_name' => 'A', 'wife_last_name' => 'B', 'wife_phone' => '1', 'marriage_years' => 2,
            'primary_doctor' => 'Dr', 'consent_status' => 'Pending', 'clinical_diagnosis' => 'X',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('infertility_workups', 1);
    }

    public function test_replacing_a_signed_consent_keeps_only_the_new_file(): void
    {
        Storage::fake('local');
        $couple = $this->couple();
        $this->actingAs($this->user());

        $this->post("/couples/{$couple->id}/upload-consent", ['signed_consent_file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();
        $first = $couple->fresh()->consent_file_path;
        $this->post("/couples/{$couple->id}/upload-consent", ['signed_consent_file' => UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')]);

        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($couple->fresh()->consent_file_path);
        $this->get("/couples/{$couple->id}/consent-file")->assertOk();
    }

    public function test_new_cycle_links_to_the_most_recent_cycle(): void
    {
        $couple = $this->couple();
        $this->cycle($couple);
        $second = $this->cycle($couple, ['cycle_number' => 2]);
        $this->actingAs($this->user())->post('/cycles', ['couple_id' => $couple->id, 'protocol_name' => 'P', 'cycle_type' => 'Self-ICSI', 'start_date' => '2026-05-01', 'status' => 'Stimulation']);

        $new = IvfCycle::where('cycle_number', 3)->firstOrFail();
        $this->assertSame($second->id, $new->previous_cycle_id);
    }

    public function test_reattempt_rejects_another_couples_cycle(): void
    {
        $other = $this->cycle($this->couple('CPL-2'));
        $this->actingAs($this->user())->post('/reattempt', [
            'couple_id' => $this->couple()->id, 'previous_cycle_id' => $other->id, 'protocol_name' => 'P', 'cycle_type' => 'T', 'start_date' => '2026-05-01',
        ])->assertSessionHasErrors('previous_cycle_id');
    }

    public function test_invalid_scan_does_not_leave_an_orphan_cycle(): void
    {
        $this->actingAs($this->user())->post('/scans', ['cycle_id' => 'new_cpl_'.$this->couple()->id])->assertSessionHasErrors('scan_date');
        $this->assertDatabaseCount('ivf_cycles', 0);

        $this->post('/scans', ['cycle_id' => '999', 'scan_date' => '2026-01-01', 'cycle_day' => 3, 'right_ovary_follicles' => 'a', 'left_ovary_follicles' => 'b', 'endometrium_thickness_mm' => 5, 'endometrium_pattern' => 'Trilaminar'])
            ->assertSessionHasErrors('cycle_id');
        $this->assertSame(0, FollicularScan::count());
    }

    public function test_lab_rejects_more_mature_eggs_than_retrieved_and_accepts_blank_optionals(): void
    {
        $this->actingAs($this->user());
        $base = ['cycle_id' => $this->cycle()->id, 'opu_date' => '2026-01-10', 'oocytes_retrieved' => 5, 'mii_mature_count' => 5, 'fertilized_2pn_count' => 3];
        $this->post('/lab', [...$base, 'mii_mature_count' => 9])->assertSessionHasErrors('mii_mature_count');
        $this->post('/lab', [...$base, 'mi_count' => '', 'insemination_method' => ''])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('opu_and_lab_records', 1);
    }

    public function test_transfer_awaiting_blood_test_is_pending_not_negative(): void
    {
        $cycle = $this->cycle();
        $this->actingAs($this->user())->post('/transfers', [
            'cycle_id' => $cycle->id, 'transfer_type' => 'Fresh ET', 'transfer_date' => '2026-01-15', 'embryos_transferred_count' => 1, 'embryos_selected' => '4AA', 'result_status' => '',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Pending', CycleOutcome::sole()->result_status);
        $this->get('/?tab=transfers')->assertSee('Pending');
    }

    public function test_recording_a_result_later_updates_cycle_and_failure_flag(): void
    {
        $cycle = $this->cycle();
        EmbryoTransfer::create(['cycle_id' => $cycle->id, 'transfer_date' => '2026-01-15', 'embryos_selected' => '4AA']);
        $outcome = CycleOutcome::create(['cycle_id' => $cycle->id, 'result_status' => 'Pending']);
        $this->actingAs($this->user());

        $this->post("/outcomes/{$outcome->id}/update", ['result_status' => 'Negative', 'betahcg_day14' => 1.2]);
        $this->assertTrue((bool) $outcome->fresh()->is_failure);
        $this->assertSame('Outcome_Failed', $cycle->fresh()->status);

        $this->post("/outcomes/{$outcome->id}/update", ['result_status' => 'Positive', 'betahcg_day14' => 300]);
        $this->assertFalse((bool) $outcome->fresh()->is_failure);
        $this->assertSame('Outcome_Positive', $cycle->fresh()->status);
    }

    public function test_newborn_vaccines_are_scheduled_not_falsely_marked_given(): void
    {
        $this->actingAs($this->user())->post('/deliveries', $this->deliveryPayload($this->anc()))->assertSessionHasNoErrors();

        $this->assertSame(3, VaccinationSchedule::count());
        foreach (VaccinationSchedule::all() as $vaccine) {
            $this->assertSame('Scheduled', $vaccine->status);
            $this->assertSame('2026-03-05', substr($vaccine->due_date, 0, 10));
            $this->assertNull($vaccine->batch_number);
        }
    }

    public function test_birth_measurements_are_never_invented(): void
    {
        $this->actingAs($this->user())->post('/deliveries', $this->deliveryPayload($this->anc(), ['birth_weight_grams' => '', 'apgar_1min' => '']))
            ->assertSessionHasErrors(['birth_weight_grams', 'apgar_1min']);
        $this->assertDatabaseCount('delivery_records', 0);
    }

    public function test_twins_get_unique_baby_codes(): void
    {
        $anc = $this->anc();
        $this->actingAs($this->user());
        $this->post('/deliveries', $this->deliveryPayload($anc));
        $this->post('/deliveries', $this->deliveryPayload($anc, ['baby_name' => 'Twin B']));
        BabyRecord::orderBy('id')->first()->delete();
        $this->post('/deliveries', $this->deliveryPayload($anc, ['baby_name' => 'Third']))->assertRedirect();
        $this->assertSame(2, BabyRecord::distinct()->count('baby_code'));
    }

    public function test_giving_a_vaccine_requires_the_real_batch_number(): void
    {
        $this->actingAs($this->user())->post('/deliveries', $this->deliveryPayload($this->anc()));
        $vaccine = VaccinationSchedule::first();

        $this->post("/vaccines/{$vaccine->id}/status", ['status' => 'Administered'])->assertSessionHasErrors(['batch_number', 'administered_by']);
        $this->assertSame('Scheduled', $vaccine->fresh()->status);

        $this->post("/vaccines/{$vaccine->id}/status", ['status' => 'Administered', 'administered_date' => '2026-03-05', 'batch_number' => 'B1', 'administered_by' => 'RN'])->assertSessionHasNoErrors();
        $this->assertSame('Administered', $vaccine->fresh()->status);
    }

    #[DataProvider('cryoOptions')]
    public function test_cryobank_accepts_every_option_its_form_offers(string $type, string $status): void
    {
        $this->actingAs($this->user())->post('/cryo', [
            'couple_id' => $this->couple()->id, 'specimen_type' => $type, 'status' => $status, 'tank_id' => 'T', 'canister_id' => 'C', 'cane_id' => 'N',
            'straw_color_code' => 'S', 'quantity' => 1, 'freeze_date' => '2026-01-01', 'expiry_date' => '2027-01-01',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, CryobankStorage::count());
    }

    public static function cryoOptions(): array
    {
        return [['Testicular Biopsy (TESA / TESE)', 'Stored'], ['MII Oocytes', 'Quarantined']];
    }
}
