<?php

namespace App\Http\Controllers;

use App\Models\AntenatalRecord;
use App\Models\BabyRecord;
use App\Models\ClinicSetting;
use App\Models\Couple;
use App\Models\CryobankStorage;
use App\Models\CycleOutcome;
use App\Models\DeliveryRecord;
use App\Models\EmbryoTransfer;
use App\Models\FollicularScan;
use App\Models\InfertilityWorkup;
use App\Models\IvfCycle;
use App\Models\Lead;
use App\Models\OpuAndLabRecord;
use App\Models\Patient;
use App\Models\User;
use App\Models\VaccinationSchedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class IvfController extends Controller
{
    public function index(Request $request)
    {
        $currentUser = Auth::user();
        $activeTab = in_array($request->query('tab'), User::TABS, true) ? $request->query('tab') : 'overview';

        // RBAC: Check module access authorization
        if (! $currentUser->canAccessTab($activeTab)) {
            return redirect()->route('ivf.home', ['tab' => 'overview'])
                ->with('error', "Access restricted: Your clinical role ({$currentUser->role}) does not have permission to access the '{$activeTab}' module.");
        }

        // Analytics & KPI metrics
        $metrics = [
            'total_leads' => Lead::count(),
            'active_couples' => Couple::count(),
            'cycles_underway' => IvfCycle::whereIn('status', ['Stimulation', 'OPU_Scheduled', 'OPU_Completed', 'Embryo_Culture'])->count(),
            'live_births' => BabyRecord::count(),
            'cryo_specimens' => CryobankStorage::where('status', 'Stored')->sum('quantity'),
            'vaccines_due' => VaccinationSchedule::where('status', '!=', 'Administered')->count(),
            'reattempt_cycles' => IvfCycle::where('is_reattempt', true)->count(),
        ];

        $benchmarks = $activeTab === 'overview' ? $this->benchmarks() : [];
        $upcomingVaccines = VaccinationSchedule::with('baby')->where('status', '!=', 'Administered')->orderBy('due_date')->limit(5)->get();

        // Datasets
        $leads = Lead::latest()->get();
        $couples = Couple::with(['wife', 'husband', 'workup', 'cycles.outcome'])->latest()->get();
        $cycles = IvfCycle::with(['couple.wife', 'couple.husband', 'scans', 'labRecord', 'transfers', 'outcome', 'previousCycle'])->latest()->get();
        $scans = FollicularScan::with('cycle.couple.wife')->latest()->take(20)->get();
        $labRecords = OpuAndLabRecord::with('cycle.couple.wife')->latest()->get();
        $transfers = EmbryoTransfer::with('cycle.couple.wife', 'cycle.outcome')->latest()->get();
        $failures = CycleOutcome::where('is_failure', true)->with('cycle.couple.wife', 'cycle.couple.husband', 'cycle.labRecord', 'cycle.reattempts.labRecord')->latest()->get();
        $antenatals = AntenatalRecord::with(['couple.wife', 'cycle', 'delivery.babies.vaccinations'])->latest()->get();
        $deliveries = DeliveryRecord::with(['antenatalRecord.couple.wife', 'babies.vaccinations'])->latest()->get();
        $babies = BabyRecord::with(['deliveryRecord.antenatalRecord.couple.wife', 'vaccinations'])->latest()->get();
        $cryoStorages = CryobankStorage::with('couple.wife')->latest()->get();
        $allUsers = User::latest()->get();
        $clinicSetting = ClinicSetting::getMasterSettings();

        return view('ivf.index', compact(
            'activeTab',
            'metrics',
            'benchmarks',
            'upcomingVaccines',
            'leads',
            'couples',
            'cycles',
            'scans',
            'labRecords',
            'transfers',
            'failures',
            'antenatals',
            'deliveries',
            'babies',
            'cryoStorages',
            'allUsers',
            'clinicSetting'
        ));
    }

    // -------------------------------------------------------------------------
    // 1. LEADS CRUD
    // -------------------------------------------------------------------------
    public function storeLead(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            ...$this->leadRules(),
            'status' => 'nullable|in:New,Contacted,Consult Scheduled,Converted,Dropped',
        ]);

        Lead::create([
            ...$validated,
            'status' => $validated['status'] ?? 'New',
            'lead_code' => $this->nextCode(Lead::class, 'lead_code', 'LED-'.date('Y').'-', Lead::count() + 1, 3),
        ]);

        return redirect()->route('ivf.home', ['tab' => 'leads'])->with('success', 'New lead registered successfully.');
    }

    public function updateLead(Request $request, $id): RedirectResponse
    {
        $lead = Lead::findOrFail($id);
        $lead->update($this->validateUpdate($request, [
            ...$this->leadRules(),
            'status' => 'required|in:New,Contacted,Consult Scheduled,Converted,Dropped',
        ]));

        return redirect()->route('ivf.home', ['tab' => 'leads'])->with('success', "Lead {$lead->lead_code} updated successfully.");
    }

    public function deleteLead($id)
    {
        $lead = Lead::findOrFail($id);
        $code = $lead->lead_code;
        $lead->delete();

        return redirect()->route('ivf.home', ['tab' => 'leads'])->with('success', "Lead {$code} removed successfully.");
    }

    // -------------------------------------------------------------------------
    // 2. COUPLES & WORKUP CRUD
    // -------------------------------------------------------------------------
    public function storeCouple(Request $request)
    {
        $validated = $request->validate([
            'wife_first_name' => 'required|string|max:255',
            'wife_last_name' => 'required|string|max:255',
            'wife_blood_group' => 'nullable|string|max:50',
            'wife_phone' => 'required|string|max:50',
            'husband_first_name' => 'nullable|string|max:255',
            'husband_last_name' => 'nullable|string|max:255',
            'husband_blood_group' => 'nullable|string|max:50',
            'husband_phone' => 'nullable|string|max:50',
            'marriage_years' => 'required|integer|min:0|max:80',
            'primary_doctor' => 'required|string|max:255',
            'consent_status' => 'required|in:Pending,Signed,Verified',
            ...$this->workupRules(),
        ]);

        $couple = DB::transaction(function () use ($validated): Couple {
            $baseMrnNum = 1000 + (Patient::max('id') ?? 0) + 1;
            $wifeMrn = 'MRN-F-'.$baseMrnNum;
            while (Patient::where('mrn', $wifeMrn)->exists()) {
                $baseMrnNum++;
                $wifeMrn = 'MRN-F-'.$baseMrnNum;
            }

            $wifePatient = Patient::create([
                'mrn' => $wifeMrn,
                'first_name' => $validated['wife_first_name'],
                'last_name' => $validated['wife_last_name'],
                'gender' => 'Female',
                'phone' => $validated['wife_phone'],
                'blood_group' => $validated['wife_blood_group'] ?? 'Unknown',
                'kyc_id_type' => 'Aadhaar / National ID',
            ]);

            $husbandPatient = null;
            if (! empty($validated['husband_first_name'])) {
                $baseMrnNum++;
                $husbandMrn = 'MRN-M-'.$baseMrnNum;
                while (Patient::where('mrn', $husbandMrn)->exists()) {
                    $baseMrnNum++;
                    $husbandMrn = 'MRN-M-'.$baseMrnNum;
                }

                $husbandPatient = Patient::create([
                    'mrn' => $husbandMrn,
                    'first_name' => $validated['husband_first_name'],
                    'last_name' => $validated['husband_last_name'] ?? $validated['wife_last_name'],
                    'gender' => 'Male',
                    'phone' => $validated['husband_phone'] ?? $validated['wife_phone'],
                    'blood_group' => $validated['husband_blood_group'] ?? 'Unknown',
                    'kyc_id_type' => 'Aadhaar / National ID',
                ]);
            }

            $coupleNum = 7000 + (Couple::max('id') ?? 0) + 1;
            $coupleCode = 'CPL-'.$coupleNum;
            while (Couple::where('couple_code', $coupleCode)->exists()) {
                $coupleNum++;
                $coupleCode = 'CPL-'.$coupleNum;
            }

            $couple = Couple::create([
                'couple_code' => $coupleCode,
                'wife_id' => $wifePatient->id,
                'husband_id' => $husbandPatient ? $husbandPatient->id : null,
                'marriage_years' => $validated['marriage_years'],
                'primary_doctor' => $validated['primary_doctor'],
                'consent_status' => $validated['consent_status'],
                'status' => 'Active',
            ]);

            InfertilityWorkup::create([
                'couple_id' => $couple->id,
                'female_amh' => $validated['female_amh'] ?? null,
                'female_afc' => $validated['female_afc'] ?? null,
                'female_fsh' => $validated['female_fsh'] ?? null,
                'tubal_patency' => $validated['tubal_patency'] ?? null,
                'sperm_count_million' => $validated['sperm_count_million'] ?? null,
                'sperm_motility_percent' => $validated['sperm_motility_percent'] ?? null,
                'sperm_morphology_percent' => $validated['sperm_morphology_percent'] ?? null,
                'sperm_dfi_percent' => $validated['sperm_dfi_percent'] ?? null,
                'clinical_diagnosis' => $validated['clinical_diagnosis'],
            ]);

            return $couple;
        });

        return redirect()->route('ivf.home', ['tab' => 'couples'])->with('success', "Couple {$couple->couple_code} registered with initial workup.");
    }

    public function deleteCouple($id)
    {
        $couple = Couple::findOrFail($id);
        $code = $couple->couple_code;
        $couple->delete();

        return redirect()->route('ivf.home', ['tab' => 'couples'])->with('success', "Couple {$code} removed.");
    }

    public function updateCoupleWorkup(Request $request, $id): RedirectResponse
    {
        $couple = Couple::findOrFail($id);

        $coupleRules = [
            'marriage_years' => 'required|integer|min:0|max:80',
            'primary_doctor' => 'required|string|max:255',
            'counselor_name' => 'nullable|string|max:255',
            'consent_status' => 'required|in:Pending,Signed,Verified',
            'status' => 'required|string|max:255',
        ];
        $partnerRules = [];
        foreach (['wife', 'husband'] as $partner) {
            $partnerRules["{$partner}_first_name"] = 'required|string|max:255';
            $partnerRules["{$partner}_last_name"] = 'required|string|max:255';
            $partnerRules["{$partner}_phone"] = 'required|string|max:50';
            $partnerRules["{$partner}_blood_group"] = 'nullable|string|max:50';
        }
        $validated = $this->validateUpdate($request, [...$coupleRules, ...$partnerRules, ...$this->workupRules()]);

        DB::transaction(function () use ($couple, $validated, $coupleRules): void {
            $couple->update(array_intersect_key($validated, $coupleRules));

            foreach (['wife', 'husband'] as $partner) {
                $changes = [];
                foreach (['first_name', 'last_name', 'phone', 'blood_group'] as $field) {
                    if (array_key_exists("{$partner}_{$field}", $validated)) {
                        $changes[$field] = $validated["{$partner}_{$field}"];
                    }
                }
                $couple->{$partner}?->update($changes);
            }

            $workup = array_intersect_key($validated, $this->workupRules());
            if ($workup !== []) {
                $couple->workup()->updateOrCreate([], $workup);
            }
        });

        return redirect()->route('ivf.home', ['tab' => 'couples'])->with('success', "Couple {$couple->couple_code} profile & diagnostics updated.");
    }

    public function uploadConsentFile(Request $request, $id): RedirectResponse
    {
        $couple = Couple::findOrFail($id);

        $request->validate([
            'signed_consent_file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:15360',
        ]);

        $file = $request->file('signed_consent_file');
        $previousPath = $couple->consent_file_path;
        $path = $file->storeAs('consents', 'consent_'.$couple->couple_code.'_'.Str::ulid().'.'.$file->extension(), 'local');

        if (! $path) {
            return redirect()->route('ivf.home', ['tab' => 'couples'])->with('error', 'The document could not be saved. The previous document is unchanged.');
        }

        $couple->update([
            'consent_file_path' => $path,
            'consent_signed_at' => now(),
            'consent_status' => 'Verified',
        ]);

        if ($previousPath) {
            Storage::disk('local')->delete($previousPath);
        }

        return redirect()->route('ivf.home', ['tab' => 'couples'])->with('success', "Signed legal consent document uploaded and verified for couple {$couple->couple_code}.");
    }

    public function viewConsentFile($id)
    {
        $couple = Couple::findOrFail($id);

        if (! $couple->consent_file_path || ! Storage::disk('local')->exists($couple->consent_file_path)) {
            return redirect()->route('ivf.home', ['tab' => 'couples'])->with('error', 'No signed consent document found for this couple.');
        }

        $fullPath = Storage::disk('local')->path($couple->consent_file_path);

        return response()->file($fullPath);
    }

    public function removeConsentFile($id)
    {
        $couple = Couple::findOrFail($id);

        if ($couple->consent_file_path && Storage::disk('local')->exists($couple->consent_file_path)) {
            Storage::disk('local')->delete($couple->consent_file_path);
        }

        $couple->update([
            'consent_file_path' => null,
            'consent_signed_at' => null,
            'consent_status' => 'Pending',
        ]);

        return redirect()->route('ivf.home', ['tab' => 'couples'])->with('success', "Signed consent document removed for couple {$couple->couple_code}. Status reset to Pending.");
    }

    // -------------------------------------------------------------------------
    // 3. TREATMENT CYCLES CRUD
    // -------------------------------------------------------------------------
    public function storeCycle(Request $request): RedirectResponse
    {
        $validated = $request->validate(['couple_id' => 'required|integer|exists:couples,id', ...$this->cycleRules()]);

        $couple = Couple::with('wife')->findOrFail($validated['couple_id']);
        $cycle = $this->createNextCycle($couple, $validated);

        return redirect()->route('ivf.home', ['tab' => 'cycles'])->with('success', "Treatment Cycle CYC-{$cycle->id} (Cycle #{$cycle->cycle_number}) started for {$couple->couple_code} ({$couple->wife->first_name} {$couple->wife->last_name}).");
    }

    public function deleteCycle($id)
    {
        $cycle = IvfCycle::findOrFail($id);
        $idStr = $cycle->id;
        $cycle->delete();

        return redirect()->route('ivf.home', ['tab' => 'cycles'])->with('success', "Cycle CYC-{$idStr} removed.");
    }

    public function updateCycle(Request $request, $id): RedirectResponse
    {
        $cycle = IvfCycle::findOrFail($id);
        $cycle->update($this->validateUpdate($request, $this->cycleRules()));

        return redirect()->route('ivf.home', ['tab' => 'cycles'])->with('success', "Cycle CYC-{$cycle->id} updated successfully.");
    }

    // -------------------------------------------------------------------------
    // 4. FOLLICULAR SCANS CRUD
    // -------------------------------------------------------------------------
    public function storeFollicularScan(Request $request): RedirectResponse
    {
        // The form offers couples without a cycle as "new_cpl_{id}"; picking one also starts their first cycle.
        $selection = (string) $request->string('cycle_id');
        $newCoupleId = str_starts_with($selection, 'new_cpl_') ? (int) Str::after($selection, 'new_cpl_') : null;

        $validated = $request->validate([
            'cycle_id' => $newCoupleId ? 'required|string' : 'required|integer|exists:ivf_cycles,id',
            ...$this->scanRules(),
        ]);

        $scan = DB::transaction(function () use ($validated, $newCoupleId): FollicularScan {
            if ($newCoupleId) {
                $validated['cycle_id'] = $this->createNextCycle(Couple::findOrFail($newCoupleId), [
                    'protocol_name' => 'Flexible GnRH Antagonist Protocol',
                    'cycle_type' => 'Self-ICSI',
                    'start_date' => $validated['scan_date'],
                    'status' => 'Stimulation',
                    'cycle_notes' => 'Auto-initiated during follicular scan entry',
                ])->id;
            }

            return FollicularScan::create($validated);
        });

        return redirect()->route('ivf.home', ['tab' => 'cycles'])->with('success', "Follicular scan recorded for CYC-{$scan->cycle_id} (Day {$scan->cycle_day}).");
    }

    public function updateFollicularScan(Request $request, $id): RedirectResponse
    {
        $scan = FollicularScan::findOrFail($id);
        $scan->update($this->validateUpdate($request, $this->scanRules()));

        return redirect()->route('ivf.home', ['tab' => 'cycles'])->with('success', "Scan on Day {$scan->cycle_day} updated successfully.");
    }

    public function deleteFollicularScan($id)
    {
        $scan = FollicularScan::findOrFail($id);
        $scan->delete();

        return redirect()->route('ivf.home', ['tab' => 'cycles'])->with('success', 'Scan record deleted.');
    }

    // -------------------------------------------------------------------------
    // 5. OPU & EMBRYOLOGY LAB CRUD
    // -------------------------------------------------------------------------
    public function storeLabRecord(Request $request): RedirectResponse
    {
        $validated = $request->validate(['cycle_id' => 'required|integer|exists:ivf_cycles,id', ...$this->labRules()]);

        $record = OpuAndLabRecord::create($this->withoutBlanks($validated));

        $cycle = IvfCycle::find($validated['cycle_id']);
        if (in_array($cycle->status, ['Stimulation', 'OPU_Scheduled'])) {
            $cycle->update(['status' => 'OPU_Completed']);
        }

        return redirect()->route('ivf.home', ['tab' => 'laboratory'])->with('success', "Embryology Lab & OPU record logged for CYC-{$record->cycle_id}.");
    }

    public function deleteLabRecord($id)
    {
        $lab = OpuAndLabRecord::findOrFail($id);
        $cid = $lab->cycle_id;
        $lab->delete();

        return redirect()->route('ivf.home', ['tab' => 'laboratory'])->with('success', "Lab record for CYC-{$cid} deleted.");
    }

    public function updateLabRecord(Request $request, $id): RedirectResponse
    {
        $lab = OpuAndLabRecord::findOrFail($id);
        $lab->update($this->withoutBlanks($this->validateUpdate($request, $this->labRules())));

        return redirect()->route('ivf.home', ['tab' => 'laboratory'])->with('success', "Lab record for CYC-{$lab->cycle_id} updated.");
    }

    // -------------------------------------------------------------------------
    // 6. TRANSFERS CRUD
    // -------------------------------------------------------------------------
    public function storeTransfer(Request $request): RedirectResponse
    {
        $transfer = $request->validate(['cycle_id' => 'required|integer|exists:ivf_cycles,id', ...$this->transferRules()]);
        $result = $this->withoutBlanks($request->validate($this->resultRules()));

        DB::transaction(function () use ($transfer, $result): void {
            EmbryoTransfer::create($this->withoutBlanks($transfer));

            $outcome = CycleOutcome::firstOrNew(['cycle_id' => $transfer['cycle_id']], ['result_status' => 'Pending']);
            $outcome->fill($result);
            $this->syncOutcome($outcome);
        });

        return redirect()->route('ivf.home', ['tab' => 'transfers'])->with('success', "Embryo Transfer record saved for CYC-{$transfer['cycle_id']}.");
    }

    public function deleteTransfer($id)
    {
        $et = EmbryoTransfer::findOrFail($id);
        $cid = $et->cycle_id;
        $et->delete();

        return redirect()->route('ivf.home', ['tab' => 'transfers'])->with('success', "Transfer record for CYC-{$cid} deleted.");
    }

    public function updateTransfer(Request $request, $id): RedirectResponse
    {
        $et = EmbryoTransfer::findOrFail($id);
        $et->update($this->withoutBlanks($this->validateUpdate($request, $this->transferRules())));

        return redirect()->route('ivf.home', ['tab' => 'transfers'])->with('success', "Transfer record for CYC-{$et->cycle_id} updated.");
    }

    // -------------------------------------------------------------------------
    // 7. CYCLE OUTCOMES & RE-ATTEMPTS CRUD
    // -------------------------------------------------------------------------
    public function storeFailureRca(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'cycle_id' => 'required|integer|exists:ivf_cycles,id',
            'failure_stage' => 'required|string|max:255',
            'root_cause_analysis' => 'required|string',
            'reattempt_strategy' => 'nullable|string',
        ]);

        $outcome = CycleOutcome::firstOrNew(['cycle_id' => $validated['cycle_id']]);
        $outcome->fill([...$validated, 'is_failure' => true]);
        if (in_array($outcome->result_status, [null, 'Pending', 'Positive'], true)) {
            $outcome->result_status = 'Negative';
        }
        $outcome->save();
        $outcome->cycle->update(['status' => 'Outcome_Failed']);

        return redirect()->route('ivf.home', ['tab' => 'failures'])->with('success', "Failure RCA documented for CYC-{$validated['cycle_id']}.");
    }

    public function deleteFailureRca($id)
    {
        $outcome = CycleOutcome::findOrFail($id);
        $outcome->update([
            'is_failure' => false,
            'failure_stage' => null,
            'root_cause_analysis' => null,
            'reattempt_strategy' => null,
        ]);

        return redirect()->route('ivf.home', ['tab' => 'failures'])->with('success', 'Failure RCA record removed.');
    }

    public function updateOutcome(Request $request, $id): RedirectResponse
    {
        $outcome = CycleOutcome::findOrFail($id);
        $outcome->fill($this->validateUpdate($request, [
            ...$this->resultRules(),
            'result_status' => 'required|in:Pending,Positive,Negative,Biochemical Pregnancy,Clinical Miscarriage',
            'gestational_sacs' => 'required|integer|min:0|max:10',
            'fetal_heartbeat' => 'required|boolean',
            'failure_stage' => 'nullable|string|max:255',
            'root_cause_analysis' => 'nullable|string',
            'reattempt_strategy' => 'nullable|string',
        ]));

        $isResultEntry = $request->has('result_status');
        $isResultEntry ? $this->syncOutcome($outcome) : $outcome->save();

        return redirect()->route('ivf.home', ['tab' => $isResultEntry ? 'transfers' : 'failures'])->with('success', "Outcome record for CYC-{$outcome->cycle_id} updated.");
    }

    public function planReattempt(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'couple_id' => 'required|integer|exists:couples,id',
            'previous_cycle_id' => ['required', 'integer', Rule::exists('ivf_cycles', 'id')->where('couple_id', $request->integer('couple_id'))],
            'protocol_name' => 'required|string|max:255',
            'cycle_type' => 'required|string|max:255',
            'start_date' => 'required|date',
            'cycle_notes' => 'nullable|string',
        ], ['previous_cycle_id.exists' => 'The selected failed cycle does not belong to the selected couple.']);

        $cycle = $this->createNextCycle(Couple::findOrFail($validated['couple_id']), [...$validated, 'is_reattempt' => true, 'status' => 'Stimulation']);

        return redirect()->route('ivf.home', ['tab' => 'failures'])->with('success', "Cycle #{$cycle->cycle_number} re-attempt authorized & launched for couple.");
    }

    // -------------------------------------------------------------------------
    // 8. ANTENATAL CARE (ANC) CRUD
    // -------------------------------------------------------------------------
    public function storeAnc(Request $request): RedirectResponse
    {
        $validated = $request->validate(['cycle_id' => 'required|integer|exists:ivf_cycles,id', ...$this->ancRules()]);

        $cycle = IvfCycle::with('couple.wife')->findOrFail($validated['cycle_id']);
        $anc = AntenatalRecord::create([...$validated, 'couple_id' => $cycle->couple_id]);
        $wife = $cycle->couple->wife;

        return redirect()->route('ivf.home', ['tab' => 'antenatal'])->with('success', "New Antenatal Care record ANC-{$anc->id} registered for {$wife->first_name} {$wife->last_name}.");
    }

    public function deleteAnc($id)
    {
        $anc = AntenatalRecord::findOrFail($id);
        $ancId = $anc->id;
        $anc->delete();

        return redirect()->route('ivf.home', ['tab' => 'antenatal'])->with('success', "Antenatal record ANC-{$ancId} removed.");
    }

    public function updateAnc(Request $request, $id): RedirectResponse
    {
        $anc = AntenatalRecord::findOrFail($id);
        $anc->update($this->validateUpdate($request, $this->ancRules()));

        return redirect()->route('ivf.home', ['tab' => 'antenatal'])->with('success', "ANC record ANC-{$anc->id} updated.");
    }

    // -------------------------------------------------------------------------
    // 9. DELIVERIES CRUD
    // -------------------------------------------------------------------------
    public function storeDelivery(Request $request): RedirectResponse
    {
        $delivery = $request->validate(['antenatal_record_id' => 'required|integer|exists:antenatal_records,id', ...$this->deliveryRules()]);
        $baby = $request->validate([
            'baby_name' => 'nullable|string|max:255',
            'baby_gender' => 'nullable|required_with:baby_name|in:Female,Male,Undetermined',
            'birth_weight_grams' => 'nullable|required_with:baby_name|integer|min:300|max:8000',
            'apgar_1min' => 'nullable|required_with:baby_name|integer|min:0|max:10',
            'apgar_5min' => 'nullable|required_with:baby_name|integer|min:0|max:10',
            'pediatrician_name' => 'nullable|string|max:255',
            'discharge_notes' => 'nullable|string',
        ]);

        $record = DB::transaction(function () use ($delivery, $baby): DeliveryRecord {
            $record = DeliveryRecord::create($delivery);
            $anc = AntenatalRecord::with('couple')->findOrFail($delivery['antenatal_record_id']);
            $anc->update(['pregnancy_status' => 'Delivered']);

            if (! empty($baby['baby_name'])) {
                $this->registerNewborn($record, $anc->couple, $baby);
            }

            return $record;
        });

        return redirect()->route('ivf.home', ['tab' => 'deliveries'])->with('success', "New delivery record DEL-{$record->id} registered successfully.");
    }

    /**
     * Create the baby record and schedule (not mark as given) the birth-dose vaccines.
     *
     * @param  array<string, mixed>  $baby
     */
    private function registerNewborn(DeliveryRecord $delivery, Couple $couple, array $baby): void
    {
        $prefix = 'BBY-'.Str::after($couple->couple_code, 'CPL-').'-';
        $suffix = 'A';
        while (BabyRecord::where('baby_code', $prefix.$suffix)->exists()) {
            $suffix++;
        }

        $record = BabyRecord::create($this->withoutBlanks([
            'delivery_record_id' => $delivery->id,
            'baby_code' => $prefix.$suffix,
            'baby_name' => $baby['baby_name'],
            'gender' => $baby['baby_gender'],
            'birth_weight_grams' => $baby['birth_weight_grams'],
            'apgar_1min' => $baby['apgar_1min'],
            'apgar_5min' => $baby['apgar_5min'],
            'pediatrician_name' => $baby['pediatrician_name'] ?? null,
            'discharge_notes' => $baby['discharge_notes'] ?? null,
        ]));

        foreach (['BCG (Tuberculosis)', 'OPV-0 (Oral Polio)', 'Hepatitis B (Birth Dose)'] as $vaccine) {
            VaccinationSchedule::create([
                'baby_record_id' => $record->id,
                'vaccine_name' => $vaccine,
                'milestone_stage' => 'At Birth',
                'due_date' => Carbon::parse($delivery->delivery_datetime)->toDateString(),
                'status' => 'Scheduled',
            ]);
        }
    }

    public function deleteDelivery($id)
    {
        $del = DeliveryRecord::findOrFail($id);
        $delId = $del->id;
        $del->delete();

        return redirect()->route('ivf.home', ['tab' => 'deliveries'])->with('success', "Delivery record DEL-{$delId} removed.");
    }

    public function updateDelivery(Request $request, $id): RedirectResponse
    {
        $del = DeliveryRecord::findOrFail($id);
        $del->update($this->validateUpdate($request, $this->deliveryRules()));

        return redirect()->route('ivf.home', ['tab' => 'deliveries'])->with('success', "Delivery DEL-{$del->id} record updated.");
    }

    // -------------------------------------------------------------------------
    // 10. BABIES & PEDIATRICS CRUD
    // -------------------------------------------------------------------------
    public function updateBaby(Request $request, $id): RedirectResponse
    {
        $baby = BabyRecord::findOrFail($id);
        $baby->update($this->validateUpdate($request, [
            'baby_name' => 'required|string|max:255',
            'gender' => 'required|in:Female,Male,Undetermined',
            'birth_weight_grams' => 'required|integer|min:300|max:8000',
            'apgar_1min' => 'required|integer|min:0|max:10',
            'apgar_5min' => 'required|integer|min:0|max:10',
            'pediatrician_name' => 'required|string|max:255',
            'discharge_notes' => 'nullable|string',
        ]));

        return redirect()->route('ivf.home', ['tab' => 'pediatrics'])->with('success', "Baby record {$baby->baby_code} updated.");
    }

    public function storeVaccine(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'baby_record_id' => 'required|integer|exists:baby_records,id',
            'milestone_stage' => 'nullable|string|max:255',
            'due_date' => 'nullable|date',
            'vaccine_name' => 'nullable|string|max:255',
            'preset_vaccines' => 'nullable|array',
            'preset_vaccines.*' => 'nullable|string|max:255',
            'vaccine_items' => 'nullable|array',
            'vaccine_items.*.vaccine_name' => 'nullable|string|max:255',
            'vaccine_items.*.milestone_stage' => 'nullable|string|max:255',
            'vaccine_items.*.due_date' => 'nullable|date',
        ]);

        // Three forms post here: custom rows, a milestone checklist, or a single vaccine.
        $items = $validated['vaccine_items'] ?? array_map(
            fn (?string $name): array => ['vaccine_name' => $name],
            $validated['preset_vaccines'] ?? [$validated['vaccine_name'] ?? null],
        );

        $createdCount = 0;
        foreach ($items as $item) {
            if (empty($item['vaccine_name'])) {
                continue;
            }
            VaccinationSchedule::create([
                'baby_record_id' => $validated['baby_record_id'],
                'vaccine_name' => $item['vaccine_name'],
                'milestone_stage' => $item['milestone_stage'] ?? $validated['milestone_stage'] ?? 'Routine Milestone',
                'due_date' => $item['due_date'] ?? $validated['due_date'] ?? now()->toDateString(),
                'status' => 'Scheduled',
            ]);
            $createdCount++;
        }

        if ($createdCount === 0) {
            return redirect()->route('ivf.home', ['tab' => 'pediatrics'])->with('error', 'Select or enter at least one vaccine to schedule.');
        }

        $babyName = BabyRecord::find($validated['baby_record_id'])->baby_name;

        return redirect()->route('ivf.home', ['tab' => 'pediatrics'])->with('success', "{$createdCount} vaccine(s) successfully scheduled for {$babyName}.");
    }

    public function updateVaccine(Request $request, $id): RedirectResponse
    {
        $vaccine = VaccinationSchedule::findOrFail($id);
        $vaccine->update($this->validateUpdate($request, $this->vaccineRules()));

        return redirect()->route('ivf.home', ['tab' => 'pediatrics'])->with('success', 'Vaccination details & clinical records updated.');
    }

    public function updateVaccineStatus(Request $request, $id): RedirectResponse
    {
        $vaccine = VaccinationSchedule::findOrFail($id);
        $validated = $request->validate(['status' => 'required|in:Scheduled,Administered', ...$this->administrationRules()]);

        if ($validated['status'] === 'Administered') {
            $vaccine->update($validated);
            $message = "Vaccine {$vaccine->vaccine_name} administered and clinical observations logged.";
        } else {
            $vaccine->update(['status' => 'Scheduled', ...array_fill_keys(array_keys($this->administrationRules()), null)]);
            $message = "Vaccine {$vaccine->vaccine_name} moved back to Scheduled.";
        }

        return redirect()->route('ivf.home', ['tab' => 'pediatrics'])->with('success', $message);
    }

    public function deleteVaccine($id)
    {
        $vaccine = VaccinationSchedule::findOrFail($id);
        $vaccine->delete();

        return redirect()->route('ivf.home', ['tab' => 'pediatrics'])->with('success', 'Vaccine schedule removed.');
    }

    // -------------------------------------------------------------------------
    // 11. CRYOBANK CRUD
    // -------------------------------------------------------------------------
    public function storeCryo(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'couple_id' => 'required|integer|exists:couples,id',
            'cycle_id' => ['nullable', 'integer', Rule::exists('ivf_cycles', 'id')->where('couple_id', $request->integer('couple_id'))],
            ...$this->cryoRules(),
        ], ['cycle_id.exists' => 'The selected cycle does not belong to the selected couple.']);

        $cryo = CryobankStorage::create($validated);

        return redirect()->route('ivf.home', ['tab' => 'cryobank'])->with('success', "Specimen CRYO-{$cryo->id} registered in Cryobank.");
    }

    public function updateCryo(Request $request, $id): RedirectResponse
    {
        $cryo = CryobankStorage::findOrFail($id);
        $cryo->update($this->validateUpdate($request, $this->cryoRules()));

        return redirect()->route('ivf.home', ['tab' => 'cryobank'])->with('success', "Cryobank record CRYO-{$cryo->id} updated.");
    }

    public function deleteCryo($id)
    {
        $cryo = CryobankStorage::findOrFail($id);
        $cryo->delete();

        return redirect()->route('ivf.home', ['tab' => 'cryobank'])->with('success', 'Specimen record removed from Cryobank.');
    }

    // -------------------------------------------------------------------------
    // 12. SETTINGS & USER MANAGEMENT CRUD
    // -------------------------------------------------------------------------
    public function storeUser(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'role' => ['required', Rule::in(User::ROLES)],
            'password' => 'required|string|min:8|confirmed',
            'status' => 'required|in:Active,Suspended',
        ]);

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'password' => Hash::make($validated['password']),
            'status' => $validated['status'],
        ]);

        return redirect()->route('ivf.home', ['tab' => 'settings'])->with('success', "Staff user {$validated['name']} registered successfully.");
    }

    public function updateUser(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$id,
            'role' => ['required', Rule::in(User::ROLES)],
            'status' => 'required|in:Active,Suspended',
            'password' => 'nullable|string|min:8',
        ]);

        if ($user->is($request->user()) && ($validated['role'] !== $user->role || $validated['status'] !== 'Active')) {
            return redirect()->route('ivf.home', ['tab' => 'settings'])->withErrors(['user' => 'You cannot suspend your own account or change your own role.']);
        }

        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->role = $validated['role'];
        $user->status = $validated['status'];

        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }
        $user->save();

        return redirect()->route('ivf.home', ['tab' => 'settings'])->with('success', "Staff account {$user->name} updated successfully.");
    }

    public function deleteUser($id)
    {
        if (Auth::id() == $id) {
            return redirect()->route('ivf.home', ['tab' => 'settings'])->withErrors(['user' => 'You cannot delete your own logged-in user account.']);
        }

        $user = User::findOrFail($id);
        $name = $user->name;
        $user->delete();

        return redirect()->route('ivf.home', ['tab' => 'settings'])->with('success', "User account {$name} has been removed.");
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => 'required|current_password',
            'new_password' => 'required|string|min:8|confirmed',
        ]);

        $request->user()->update(['password' => $validated['new_password']]);

        return back()->with('success', 'Your password has been changed successfully.');
    }

    public function updateClinicSettings(Request $request): RedirectResponse
    {
        ClinicSetting::getMasterSettings()->update($request->validate([
            'clinic_name' => 'required|string|max:255',
            'art_reg_no' => 'required|string|max:255',
            'director_name' => 'required|string|max:255',
            'incubator_temp' => 'required|string|max:255',
            'ln2_alarm' => 'required|string|max:255',
            'contact_phone' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:255',
            'clinic_address' => 'nullable|string',
        ]));

        return redirect()->route('ivf.home', ['tab' => 'settings'])->with('success', 'Clinic profile and lab baselines saved.');
    }

    // -------------------------------------------------------------------------
    // VALIDATION RULES & SHARED HELPERS
    // -------------------------------------------------------------------------

    /**
     * Validate an edit form: fields that were not submitted are left alone, submitted ones follow the same rules as on create.
     *
     * @param  array<string, array<int, mixed>|string>  $rules
     * @return array<string, mixed>
     */
    private function validateUpdate(Request $request, array $rules): array
    {
        return $request->validate(array_map(
            fn (array|string $rule): array => ['sometimes', ...(is_array($rule) ? $rule : explode('|', $rule))],
            $rules,
        ));
    }

    /**
     * Drop blank optional fields so the database defaults apply instead of a NULL constraint error.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withoutBlanks(array $data): array
    {
        return array_filter($data, fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function nextCode(string $model, string $column, string $prefix, int $start, int $pad = 0): string
    {
        do {
            $code = $prefix.str_pad((string) $start++, $pad, '0', STR_PAD_LEFT);
        } while ($model::where($column, $code)->exists());

        return $code;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createNextCycle(Couple $couple, array $attributes): IvfCycle
    {
        $previous = $couple->cycles()->reorder('cycle_number', 'desc')->orderByDesc('id')->first();

        return IvfCycle::create([
            'is_reattempt' => $previous !== null,
            'previous_cycle_id' => $previous?->id,
            ...$attributes,
            'couple_id' => $couple->id,
            'cycle_number' => ($previous->cycle_number ?? 0) + 1,
        ]);
    }

    /**
     * Keep the failure flag and the cycle status consistent with the recorded pregnancy result.
     */
    private function syncOutcome(CycleOutcome $outcome): void
    {
        $failureStage = [
            'Negative' => 'Implantation Failure',
            'Biochemical Pregnancy' => 'Biochemical Pregnancy Loss',
            'Clinical Miscarriage' => 'Early Clinical Miscarriage',
        ][$outcome->result_status] ?? null;

        $outcome->is_failure = $failureStage !== null;
        $outcome->failure_stage = $failureStage === null || $outcome->isDirty('result_status')
            ? $failureStage
            : ($outcome->failure_stage ?? $failureStage);
        $outcome->save();

        $outcome->cycle?->update(['status' => match (true) {
            $outcome->result_status === 'Positive' => 'Outcome_Positive',
            $outcome->is_failure => 'Outcome_Failed',
            default => 'Transfer_Completed',
        }]);
    }

    /**
     * Clinic benchmarks calculated from recorded data. A rate is null until there is something to divide by.
     *
     * @return array<int, array{label: string, rate: float|null, sub: string}>
     */
    private function benchmarks(): array
    {
        $rate = fn (int|float $part, int|float $whole): ?float => $whole > 0 ? round($part / $whole * 100, 1) : null;

        $lab = OpuAndLabRecord::selectRaw('coalesce(sum(mii_mature_count), 0) as mature, coalesce(sum(fertilized_2pn_count), 0) as fertilized, coalesce(sum(day5_blast_count), 0) as blasts')->first();
        $transferredCycles = IvfCycle::has('transfers');
        $transferCycles = (clone $transferredCycles)->count();
        $resulted = (clone $transferredCycles)->whereHas('outcome', fn ($query) => $query->where('result_status', '!=', 'Pending'))->count();
        $pregnant = (clone $transferredCycles)->whereHas('outcome', fn ($query) => $query->where('result_status', 'Positive'))->count();
        $transfers = EmbryoTransfer::count();
        $singleTransfers = EmbryoTransfer::where('embryos_transferred_count', 1)->count();
        $birthCycles = AntenatalRecord::whereHas('delivery.babies')->distinct()->count('cycle_id');

        return [
            ['label' => 'Clinical Pregnancy Rate', 'rate' => $rate($pregnant, $resulted), 'sub' => "{$pregnant} of {$resulted} cycles with a result"],
            ['label' => '2PN Fertilization Rate', 'rate' => $rate($lab->fertilized, $lab->mature), 'sub' => "{$lab->fertilized} of {$lab->mature} mature eggs"],
            ['label' => 'Day 5 Blastulation Rate', 'rate' => $rate($lab->blasts, $lab->fertilized), 'sub' => "{$lab->blasts} of {$lab->fertilized} fertilized"],
            ['label' => 'Single Embryo Transfer', 'rate' => $rate($singleTransfers, $transfers), 'sub' => "{$singleTransfers} of {$transfers} transfers"],
            ['label' => 'Live Birth Rate', 'rate' => $rate($birthCycles, $transferCycles), 'sub' => "{$birthCycles} of {$transferCycles} transfer cycles"],
        ];
    }

    /** @return array<string, string> */
    private function leadRules(): array
    {
        return [
            'wife_name' => 'required|string|max:255',
            'husband_name' => 'nullable|string|max:255',
            'phone' => 'required|string|max:50',
            'email' => 'nullable|email|max:255',
            'infertility_years' => 'required|integer|min:0|max:60',
            'infertility_type' => 'required|string|max:255',
            'source' => 'required|string|max:255',
            'notes' => 'nullable|string',
        ];
    }

    /** @return array<string, string> */
    private function workupRules(): array
    {
        return [
            'female_amh' => 'nullable|numeric|min:0|max:999',
            'female_afc' => 'nullable|integer|min:0|max:200',
            'female_fsh' => 'nullable|numeric|min:0|max:999',
            'female_tsh' => 'nullable|numeric|min:0|max:999',
            'tubal_patency' => 'nullable|string|max:255',
            'uterine_cavity_notes' => 'nullable|string',
            'sperm_count_million' => 'nullable|numeric|min:0|max:9999',
            'sperm_motility_percent' => 'nullable|integer|min:0|max:100',
            'sperm_morphology_percent' => 'nullable|integer|min:0|max:100',
            'sperm_dfi_percent' => 'nullable|integer|min:0|max:100',
            'clinical_diagnosis' => 'required|string|max:255',
            'doctor_recommendation' => 'nullable|string',
        ];
    }

    /** @return array<string, string> */
    private function cycleRules(): array
    {
        return [
            'protocol_name' => 'required|string|max:255',
            'cycle_type' => 'required|string|max:255',
            'start_date' => 'required|date',
            'status' => 'required|in:Stimulation,OPU_Scheduled,OPU_Completed,Embryo_Culture,Transfer_Completed,Outcome_Positive,Outcome_Failed,Cancelled',
            'trigger_datetime' => 'nullable|date',
            'trigger_drug' => 'nullable|string|max:255',
            'cycle_notes' => 'nullable|string',
        ];
    }

    /** @return array<string, string> */
    private function scanRules(): array
    {
        return [
            'scan_date' => 'required|date',
            'cycle_day' => 'required|integer|min:1|max:60',
            'right_ovary_follicles' => 'required|string|max:255',
            'left_ovary_follicles' => 'required|string|max:255',
            'endometrium_thickness_mm' => 'required|numeric|min:0|max:50',
            'endometrium_pattern' => 'required|string|max:255',
            'estradiol_e2_pg_ml' => 'nullable|numeric|min:0|max:999999',
            'progesterone_p4_ng_ml' => 'nullable|numeric|min:0|max:9999',
            'gonadotropin_dose_given' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ];
    }

    /** @return array<string, string> */
    private function labRules(): array
    {
        return [
            'opu_date' => 'required|date',
            'oocytes_retrieved' => 'required|integer|min:0|max:200',
            'mii_mature_count' => 'required|integer|min:0|lte:oocytes_retrieved',
            'mi_count' => 'nullable|integer|min:0|lte:oocytes_retrieved',
            'gv_count' => 'nullable|integer|min:0|lte:oocytes_retrieved',
            'fertilized_2pn_count' => 'required|integer|min:0|lte:oocytes_retrieved',
            'day3_cleaved_count' => 'nullable|integer|min:0|lte:oocytes_retrieved',
            'day5_blast_count' => 'nullable|integer|min:0|lte:oocytes_retrieved',
            'blastocyst_grades' => 'nullable|string|max:255',
            'insemination_method' => 'nullable|string|max:255',
            'semen_prep_method' => 'nullable|string|max:255',
            'embryologist_name' => 'nullable|string|max:255',
        ];
    }

    /** @return array<string, string> */
    private function transferRules(): array
    {
        return [
            'transfer_type' => 'required|in:Fresh ET,Frozen Embryo Transfer (FET)',
            'transfer_date' => 'required|date',
            'embryos_transferred_count' => 'required|integer|min:1|max:4',
            'embryos_selected' => 'required|string|max:255',
            'catheter_type' => 'nullable|string|max:255',
            'ease_of_transfer' => 'nullable|string|max:255',
            'doctor_name' => 'nullable|string|max:255',
        ];
    }

    /** @return array<string, string> */
    private function resultRules(): array
    {
        return [
            'betahcg_day14' => 'nullable|numeric|min:0|max:999999',
            'betahcg_day16' => 'nullable|numeric|min:0|max:999999',
            'result_status' => 'nullable|in:Pending,Positive,Negative,Biochemical Pregnancy,Clinical Miscarriage',
            'gestational_sacs' => 'nullable|integer|min:0|max:10',
            'fetal_heartbeat' => 'nullable|boolean',
        ];
    }

    /** @return array<string, string> */
    private function ancRules(): array
    {
        return [
            'edd' => 'required|date',
            'gravida' => 'required|integer|min:1|max:30',
            'para' => 'required|integer|min:0|max:30',
            'risk_classification' => 'required|string|max:255',
            'nt_scan_result' => 'nullable|string|max:255',
            'anomaly_scan_result' => 'nullable|string|max:255',
            'pregnancy_status' => 'required|in:Ongoing,Delivered,Complication',
            'obstetrician_name' => 'required|string|max:255',
        ];
    }

    /** @return array<string, string> */
    private function deliveryRules(): array
    {
        return [
            'delivery_datetime' => 'required|date',
            'mode_of_delivery' => 'required|in:Elective LSCS (Cesarean),Emergency LSCS,Normal Vaginal Delivery,Assisted Instrumental',
            'indication_notes' => 'nullable|string|max:255',
            'maternal_complications' => 'nullable|string|max:255',
            'delivering_surgeon' => 'required|string|max:255',
        ];
    }

    /** @return array<string, string> */
    private function vaccineRules(): array
    {
        return [
            'vaccine_name' => 'required|string|max:255',
            'milestone_stage' => 'required|string|max:255',
            'due_date' => 'required|date',
            'status' => 'required|in:Scheduled,Administered,Overdue',
            ...$this->administrationRules(),
        ];
    }

    /** @return array<string, string> */
    private function administrationRules(): array
    {
        return [
            'administered_date' => 'nullable|required_if:status,Administered|date',
            'batch_number' => 'nullable|required_if:status,Administered|string|max:255',
            'administered_by' => 'nullable|required_if:status,Administered|string|max:255',
            'site_and_route' => 'nullable|string|max:255',
            'manufacturer' => 'nullable|string|max:255',
            'vaccine_expiry_date' => 'nullable|date',
            'baby_weight_at_vac' => 'nullable|string|max:255',
            'temperature_f' => 'nullable|string|max:255',
            'clinical_remarks' => 'nullable|string',
        ];
    }

    /** @return array<string, string> */
    private function cryoRules(): array
    {
        return [
            'specimen_type' => 'required|in:Blastocyst Embryos,Cleavage Embryos,MII Oocytes,Semen Vials,Testicular Biopsy (TESA / TESE)',
            'tank_id' => 'required|string|max:255',
            'canister_id' => 'required|string|max:255',
            'cane_id' => 'required|string|max:255',
            'straw_color_code' => 'required|string|max:255',
            'quantity' => 'required|integer|min:1|max:1000',
            'freeze_date' => 'required|date',
            'expiry_date' => 'required|date|after:freeze_date',
            'status' => 'required|in:Stored,Quarantined,Thawed,Disposed,Transferred',
        ];
    }
}
