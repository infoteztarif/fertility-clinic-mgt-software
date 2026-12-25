<?php

namespace Tests\Feature;

use App\Models\AntenatalRecord;
use App\Models\BabyRecord;
use App\Models\ClinicSetting;
use App\Models\Couple;
use App\Models\CryobankStorage;
use App\Models\CycleOutcome;
use App\Models\IvfCycle;
use App\Models\Lead;
use App\Models\OpuAndLabRecord;
use App\Models\Patient;
use App\Models\User;
use App\Models\VaccinationSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClinicalRecordsTest extends TestCase
{
    use RefreshDatabase;

    public function test_lead_can_be_added_after_an_earlier_lead_is_deleted(): void
    {
        $this->signInWithDemoData();
        Lead::firstOrFail()->delete();

        $this->post('/leads', $this->leadInput())->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('leads', ['wife_name' => 'Asha', 'lead_code' => 'LED-'.date('Y').'-005', 'status' => 'New']);
    }

    public function test_lead_update_rejects_a_blank_name(): void
    {
        $this->signInWithDemoData();

        $this->post('/leads/'.Lead::firstOrFail()->id.'/update', ['wife_name' => ''])->assertSessionHasErrors('wife_name');
    }

    public function test_couple_is_registered_without_optional_fields(): void
    {
        $this->signInWithDemoData();

        $this->post('/couples', $this->coupleInput())->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('infertility_workups', ['clinical_diagnosis' => 'PCOS', 'female_amh' => null]);
    }

    public function test_invalid_couple_leaves_no_patient_behind(): void
    {
        $this->signInWithDemoData();
        $patientCount = Patient::count();

        $this->post('/couples', ['consent_status' => 'bogus'] + $this->coupleInput())->assertSessionHasErrors('consent_status');

        $this->assertSame($patientCount, Patient::count());
    }

    public function test_couple_edit_keeps_husband_blood_group_that_the_form_does_not_send(): void
    {
        $this->signInWithDemoData();
        $couple = Couple::whereNotNull('husband_id')->firstOrFail();
        $bloodGroup = $couple->husband->blood_group;

        $this->post("/couples/{$couple->id}/update", ['husband_first_name' => 'Ravi'])->assertSessionHasNoErrors();

        $this->assertSame(['Ravi', $bloodGroup], [$couple->husband->fresh()->first_name, $couple->husband->fresh()->blood_group]);
        $this->assertNotNull($bloodGroup);
    }

    public function test_new_cycle_follows_the_latest_cycle_after_an_earlier_one_is_deleted(): void
    {
        $this->signInWithDemoData();
        $couple = Couple::has('cycles', '>=', 2)->firstOrFail();
        $latest = $couple->cycles->last();
        $couple->cycles->first()->delete();

        $this->post('/cycles', ['couple_id' => $couple->id, 'protocol_name' => 'Antagonist', 'cycle_type' => 'Self-ICSI', 'start_date' => '2026-05-01', 'status' => 'Stimulation'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('ivf_cycles', ['couple_id' => $couple->id, 'cycle_number' => $latest->cycle_number + 1, 'previous_cycle_id' => $latest->id, 'is_reattempt' => true]);
    }

    public function test_reattempt_rejects_a_cycle_from_another_couple(): void
    {
        $this->signInWithDemoData();
        $cycle = IvfCycle::firstOrFail();
        $otherCouple = Couple::whereKeyNot($cycle->couple_id)->firstOrFail();

        $this->post('/reattempt', ['couple_id' => $otherCouple->id, 'previous_cycle_id' => $cycle->id, 'protocol_name' => 'X', 'cycle_type' => 'FET', 'start_date' => '2026-05-01'])
            ->assertSessionHasErrors('previous_cycle_id');
    }

    public function test_scan_for_a_couple_without_a_cycle_starts_cycle_one(): void
    {
        $this->signInWithDemoData();
        $this->post('/couples', $this->coupleInput());
        $couple = Couple::latest('id')->firstOrFail();

        $this->post('/scans', $this->scanInput(['cycle_id' => "new_cpl_{$couple->id}"]))->assertSessionHasNoErrors();

        $this->assertSame(1, $couple->cycles()->firstOrFail()->scans()->count());
    }

    public function test_invalid_scan_does_not_create_a_cycle(): void
    {
        $this->signInWithDemoData();
        $cycleCount = IvfCycle::count();

        $this->post('/scans', ['cycle_id' => 'new_cpl_'.Couple::firstOrFail()->id])->assertSessionHasErrors('scan_date');

        $this->assertSame($cycleCount, IvfCycle::count());
    }

    public function test_scan_rejects_an_unknown_cycle(): void
    {
        $this->signInWithDemoData();

        $this->post('/scans', $this->scanInput(['cycle_id' => 99999]))->assertSessionHasErrors('cycle_id');
    }

    /**
     * @param  array<string, int>  $counts
     */
    #[DataProvider('impossibleLabCounts')]
    public function test_lab_update_rejects_impossible_counts(array $counts, string $errorField): void
    {
        $this->signInWithDemoData();
        $record = OpuAndLabRecord::firstOrFail();
        $original = $record->only(array_keys($counts));

        $this->post("/lab/{$record->id}/update", $counts)->assertSessionHasErrors($errorField);

        $this->assertSame($original, $record->fresh()->only(array_keys($counts)));
    }

    /**
     * @return array<string, array{array<string, int>, string}>
     */
    public static function impossibleLabCounts(): array
    {
        return [
            'more mature than retrieved' => [['oocytes_retrieved' => 5], 'mii_mature_count'],
            'more fertilized than mature' => [['fertilized_2pn_count' => 14], 'fertilized_2pn_count'],
            'more blastocysts than fertilized' => [['day5_blast_count' => 11], 'day3_cleaved_count'],
        ];
    }

    public function test_lab_record_is_saved_with_blank_optional_counts(): void
    {
        $this->signInWithDemoData();
        $cycle = IvfCycle::doesntHave('labRecord')->first() ?? IvfCycle::firstOrFail();

        $this->post('/lab', ['cycle_id' => $cycle->id, 'opu_date' => '2026-05-01', 'oocytes_retrieved' => 9, 'mii_mature_count' => 7, 'fertilized_2pn_count' => 5, 'mi_count' => ''])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('opu_and_lab_records', ['cycle_id' => $cycle->id, 'oocytes_retrieved' => 9, 'mi_count' => 0]);
    }

    public function test_transfer_without_a_test_result_is_pending_until_the_result_is_entered(): void
    {
        $this->signInWithDemoData();
        $cycle = IvfCycle::doesntHave('outcome')->firstOrFail();

        $this->post('/transfers', ['cycle_id' => $cycle->id, 'transfer_type' => 'Fresh ET', 'transfer_date' => '2026-05-01', 'embryos_transferred_count' => 1, 'embryos_selected' => '4AA', 'result_status' => ''])
            ->assertSessionHasNoErrors();
        $outcome = CycleOutcome::firstWhere('cycle_id', $cycle->id);
        $this->assertNull($outcome->result_status);
        $this->assertSame('Transfer_Completed', $cycle->fresh()->status);

        $this->post("/outcomes/{$outcome->id}/update", ['result_status' => 'Negative'])->assertSessionHasNoErrors();
        $this->assertTrue((bool) $outcome->fresh()->is_failure);
        $this->assertSame('Outcome_Failed', $cycle->fresh()->status);
    }

    public function test_delivery_schedules_birth_vaccines_instead_of_marking_them_given(): void
    {
        $this->signInWithDemoData();

        $this->post('/deliveries', $this->deliveryInput() + ['baby_name' => 'Aria', 'baby_gender' => 'Female', 'birth_weight_grams' => 2900, 'apgar_1min' => 8, 'apgar_5min' => 9])
            ->assertSessionHasNoErrors();

        $vaccines = BabyRecord::firstWhere('baby_name', 'Aria')->vaccinations;
        $this->assertCount(3, $vaccines);
        foreach ($vaccines as $vaccine) {
            $this->assertSame(['Scheduled', '2025-01-05', null, null], [$vaccine->status, $vaccine->due_date, $vaccine->batch_number, $vaccine->administered_date]);
        }
    }

    public function test_newborn_requires_measured_birth_data(): void
    {
        $this->signInWithDemoData();
        $babyCount = BabyRecord::count();

        $this->post('/deliveries', $this->deliveryInput() + ['baby_name' => 'Aria'])
            ->assertSessionHasErrors(['baby_gender', 'birth_weight_grams', 'apgar_1min', 'apgar_5min']);

        $this->assertSame($babyCount, BabyRecord::count());
    }

    public function test_vaccine_is_not_administered_without_a_batch_number(): void
    {
        $this->signInWithDemoData();
        $vaccine = VaccinationSchedule::firstWhere('status', 'Scheduled');

        $this->post("/vaccines/{$vaccine->id}/status", ['status' => 'Administered', 'administered_date' => '2026-05-01', 'administered_by' => 'Nurse'])
            ->assertSessionHasErrors('batch_number');

        $this->assertSame('Scheduled', $vaccine->fresh()->status);
    }

    public function test_vaccine_reset_clears_the_administration_details(): void
    {
        $this->signInWithDemoData();
        $vaccine = VaccinationSchedule::firstWhere('status', 'Administered');

        $this->post("/vaccines/{$vaccine->id}/status", ['status' => 'Scheduled'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('vaccination_schedules', ['id' => $vaccine->id, 'status' => 'Scheduled', 'batch_number' => null, 'administered_date' => null, 'administered_by' => null]);
    }

    public function test_vaccine_past_its_due_date_is_shown_as_overdue(): void
    {
        $vaccine = new VaccinationSchedule(['status' => 'Scheduled', 'due_date' => now()->subDay()->toDateString()]);
        $this->assertSame('Overdue', $vaccine->display_status);

        $vaccine->due_date = now()->toDateString();
        $this->assertSame('Scheduled', $vaccine->display_status);
    }

    public function test_preset_vaccines_are_scheduled_together(): void
    {
        $this->signInWithDemoData();

        $this->post('/vaccines', ['baby_record_id' => BabyRecord::firstOrFail()->id, 'milestone_stage' => '6 Weeks', 'due_date' => '2027-01-01', 'preset_vaccines' => ['PCV-X', 'Rota-X']])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, VaccinationSchedule::where(['due_date' => '2027-01-01', 'milestone_stage' => '6 Weeks'])->whereIn('vaccine_name', ['PCV-X', 'Rota-X'])->count());
    }

    public function test_cryobank_accepts_every_option_the_form_offers(): void
    {
        $this->signInWithDemoData();

        $this->post('/cryo', $this->cryoInput(['specimen_type' => 'Testicular Biopsy (TESA / TESE)', 'status' => 'Quarantined']))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('cryobank_storages', ['specimen_type' => 'Testicular Biopsy (TESA / TESE)', 'status' => 'Quarantined']);
    }

    public function test_cryobank_does_not_invent_a_storage_location(): void
    {
        $this->signInWithDemoData();

        $this->post('/cryo', $this->cryoInput(['canister_id' => '']))->assertSessionHasErrors('canister_id');
    }

    public function test_cryobank_update_rejects_expiry_before_freezing(): void
    {
        $this->signInWithDemoData();
        $specimen = CryobankStorage::firstOrFail();

        $this->post("/cryo/{$specimen->id}/update", ['expiry_date' => '2000-01-01'])->assertSessionHasErrors('expiry_date');
    }

    public function test_antenatal_record_is_linked_to_the_couple_of_its_cycle(): void
    {
        $this->signInWithDemoData();
        $cycle = IvfCycle::doesntHave('antenatalRecords')->firstOrFail();

        $this->post('/anc', ['cycle_id' => $cycle->id, 'edd' => '2027-01-01', 'gravida' => 1, 'para' => 0, 'risk_classification' => 'Low', 'pregnancy_status' => 'Ongoing', 'obstetrician_name' => 'Dr A'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('antenatal_records', ['cycle_id' => $cycle->id, 'couple_id' => $cycle->couple_id]);
    }

    public function test_failure_analysis_marks_the_cycle_as_failed(): void
    {
        $this->signInWithDemoData();
        $cycle = IvfCycle::doesntHave('outcome')->firstOrFail();

        $this->post('/failures/rca', ['cycle_id' => $cycle->id, 'failure_stage' => 'Fertilization Arrest', 'root_cause_analysis' => 'Low yield'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('cycle_outcomes', ['cycle_id' => $cycle->id, 'is_failure' => true, 'result_status' => 'Negative']);
        $this->assertSame('Outcome_Failed', $cycle->fresh()->status);
    }

    public function test_clinic_settings_are_saved(): void
    {
        $this->signInWithDemoData();

        $this->post('/settings/clinic', ['clinic_name' => 'Asha IVF', 'art_reg_no' => 'A1', 'director_name' => 'Dr A', 'incubator_temp' => '37', 'ln2_alarm' => '15'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Asha IVF', ClinicSetting::getMasterSettings()->clinic_name);
    }

    private function signInWithDemoData(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->create());
    }

    /**
     * @return array<string, mixed>
     */
    private function leadInput(): array
    {
        return ['wife_name' => 'Asha', 'phone' => '98200', 'infertility_years' => 2, 'infertility_type' => 'Primary', 'source' => 'Walk-in'];
    }

    /**
     * @return array<string, mixed>
     */
    private function coupleInput(): array
    {
        return ['wife_first_name' => 'Asha', 'wife_last_name' => 'Rao', 'wife_phone' => '98200', 'marriage_years' => 2, 'primary_doctor' => 'Dr A', 'consent_status' => 'Pending', 'clinical_diagnosis' => 'PCOS'];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function scanInput(array $overrides): array
    {
        return $overrides + ['scan_date' => '2026-05-01', 'cycle_day' => 5, 'right_ovary_follicles' => '12mm', 'left_ovary_follicles' => '14mm', 'endometrium_thickness_mm' => 8, 'endometrium_pattern' => 'Trilaminar'];
    }

    /**
     * @return array<string, mixed>
     */
    private function deliveryInput(): array
    {
        return ['antenatal_record_id' => AntenatalRecord::firstOrFail()->id, 'delivery_datetime' => '2025-01-05 10:00', 'mode_of_delivery' => 'Normal Vaginal Delivery', 'delivering_surgeon' => 'Dr A'];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function cryoInput(array $overrides): array
    {
        return $overrides + ['couple_id' => Couple::firstOrFail()->id, 'specimen_type' => 'MII Oocytes', 'tank_id' => 'T1', 'canister_id' => 'C1', 'cane_id' => 'N1', 'straw_color_code' => 'S1', 'quantity' => 2, 'freeze_date' => '2026-05-01', 'expiry_date' => '2027-05-01', 'status' => 'Stored'];
    }
}
