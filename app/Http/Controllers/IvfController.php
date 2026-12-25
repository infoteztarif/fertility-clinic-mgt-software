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
use App\Models\IvfCycle;
use App\Models\Lead;
use App\Models\OpuAndLabRecord;
use App\Models\Patient;
use App\Models\User;
use App\Models\VaccinationSchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class IvfController extends Controller
{
    private const TABS = [
        'overview', 'leads', 'couples', 'cycles', 'laboratory', 'transfers', 'failures',
        'antenatal', 'deliveries', 'pediatrics', 'cryobank', 'settings',
    ];

    public function index(Request $request)
    {
        $currentUser = Auth::user();
        $activeTab = $request->query('tab', 'overview');

        if (! in_array($activeTab, self::TABS, true)) {
            return redirect()->route('ivf.home');
        }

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

        // Datasets
        $leads = Lead::latest()->get();
        $couples = Couple::with(['wife', 'husband', 'workup', 'cycles.outcome'])->latest()->get();
        $cycles = IvfCycle::with(['couple.wife', 'couple.husband', 'scans', 'labRecord', 'transfers', 'outcome', 'previousCycle'])->latest()->get();
        $scans = FollicularScan::with('cycle.couple.wife')->latest()->take(20)->get();
        $labRecords = OpuAndLabRecord::with('cycle.couple.wife')->latest()->get();
        $transfers = EmbryoTransfer::with('cycle.couple.wife', 'cycle.outcome')->latest()->get();
        $failures = CycleOutcome::where('is_failure', true)->with('cycle.couple.wife', 'cycle.couple.husband', 'cycle.labRecord', 'cycle.reattempts.labRecord', 'cycle.reattempts.outcome')->latest()->get();
        $antenatals = AntenatalRecord::with(['couple.wife', 'cycle', 'delivery.babies.vaccinations'])->latest()->get();
        $deliveries = DeliveryRecord::with(['antenatalRecord.couple.wife', 'babies.vaccinations'])->latest()->get();
        $babies = BabyRecord::with(['deliveryRecord.antenatalRecord.couple.wife', 'vaccinations'])->latest()->get();
        $cryoStorages = CryobankStorage::with('couple.wife')->latest()->get();
        $upcomingVaccines = VaccinationSchedule::where('status', '!=', 'Administered')->with('baby')->orderBy('due_date')->take(4)->get();
        $benchmarks = $this->clinicalBenchmarks();
        $allUsers = User::latest()->get();
        $clinicSetting = ClinicSetting::getMasterSettings();

        return view('ivf.index', compact(
            'activeTab',
            'metrics',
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
            'upcomingVaccines',
            'benchmarks',
            'allUsers',
            'clinicSetting'
        ));
    }

    // -------------------------------------------------------------------------
    // 1. LEADS CRUD
    // -------------------------------------------------------------------------
    public function storeLead(Request $request)
    {
        $validated = $this->withoutNulls($request->validate($this->leadRules()));
        $validated['lead_code'] = $this->nextLeadCode();

        Lead::create($validated);

        return redirect()->route('ivf.home', ['tab' => 'leads'])->with('success', 'New lead registered successfully.');
    }

    public function updateLead(Request $request, $id)
    {
        $lead = Lead::findOrFail($id);
        $lead->update($request->validate($this->forUpdate($this->leadRules())));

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
        $validated = $request->validate($this->coupleRules() + $this->workupRules());

        $couple = DB::transaction(function () use ($validated) {
            $wife = Patient::create([
                'mrn' => $this->nextMrn('F'),
                'first_name' => $validated['wife_first_name'],
                'last_name' => $validated['wife_last_name'],
                'gender' => 'Female',
                'phone' => $validated['wife_phone'],
                'blood_group' => $validated['wife_blood_group'] ?? 'Unknown',
                'kyc_id_type' => 'Aadhaar / National ID',
            ]);

            $husband = null;
            if (! empty($validated['husband_first_name'])) {
                $husband = Patient::create([
                    'mrn' => $this->nextMrn('M'),
                    'first_name' => $validated['husband_first_name'],
                    'last_name' => $validated['husband_last_name'] ?? $validated['wife_last_name'],
                    'gender' => 'Male',
                    'phone' => $validated['husband_phone'] ?? $validated['wife_phone'],
                    'blood_group' => $validated['husband_blood_group'] ?? 'Unknown',
                    'kyc_id_type' => 'Aadhaar / National ID',
                ]);
            }

            $coupleNumber = 7000 + (Couple::max('id') ?? 0) + 1;
            while (Couple::where('couple_code', 'CPL-'.$coupleNumber)->exists()) {
                $coupleNumber++;
            }

            $couple = Couple::create([
                'couple_code' => 'CPL-'.$coupleNumber,
                'wife_id' => $wife->id,
                'husband_id' => $husband?->id,
                'marriage_years' => $validated['marriage_years'],
                'primary_doctor' => $validated['primary_doctor'],
                'consent_status' => $validated['consent_status'],
                'status' => 'Active',
            ]);

            $couple->workup()->create(Arr::only($validated, array_keys($this->workupRules())));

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

    public function updateCoupleWorkup(Request $request, $id)
    {
        $couple = Couple::with(['wife', 'husband', 'workup'])->findOrFail($id);

        $coupleRules = $this->forUpdate($this->coupleRules(), ['husband_first_name', 'husband_last_name', 'husband_phone']);
        $workupRules = $this->forUpdate($this->workupRules());
        $validated = $request->validate($coupleRules + $workupRules + [
            'counselor_name' => 'sometimes|nullable|string|max:255',
            'status' => 'sometimes|required|string|max:255',
        ]);

        DB::transaction(function () use ($couple, $validated, $workupRules) {
            $couple->update(Arr::only($validated, ['marriage_years', 'primary_doctor', 'counselor_name', 'consent_status', 'status']));

            foreach (['wife', 'husband'] as $partner) {
                $details = [];
                foreach (['first_name', 'last_name', 'blood_group', 'phone'] as $field) {
                    if (array_key_exists("{$partner}_{$field}", $validated)) {
                        $details[$field] = $validated["{$partner}_{$field}"];
                    }
                }
                $couple->{$partner}?->update($details);
            }

            $workup = Arr::only($validated, array_keys($workupRules));
            if ($workup) {
                $couple->workup()->updateOrCreate([], $workup);
            }
        });

        return redirect()->route('ivf.home', ['tab' => 'couples'])->with('success', "Couple {$couple->couple_code} profile & diagnostics updated.");
    }

    public function uploadConsentFile(Request $request, $id)
    {
        $couple = Couple::findOrFail($id);

        $request->validate([
            'signed_consent_file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:15360',
        ]);

        $file = $request->file('signed_consent_file');
        $filename = 'consent_'.$couple->couple_code.'_'.Str::random(16).'.'.$file->extension();
        $path = $file->storeAs('consents', $filename, 'local');

        if (! $path) {
            return redirect()->route('ivf.home', ['tab' => 'couples'])->with('error', 'The consent document could not be saved. Please try again.');
        }

        $previousPath = $couple->consent_file_path;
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

        return response()->file($fullPath, ['X-Content-Type-Options' => 'nosniff']);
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
    public function storeCycle(Request $request)
    {
        $validated = $request->validate(['couple_id' => 'required|exists:couples,id'] + $this->cycleRules());

        $couple = Couple::with('wife')->findOrFail($validated['couple_id']);
        $lastCycle = $this->latestCycle($couple);
        $validated['cycle_number'] = ($lastCycle?->cycle_number ?? 0) + 1;
        $validated['is_reattempt'] = $lastCycle !== null;
        $validated['previous_cycle_id'] = $lastCycle?->id;

        $cycle = IvfCycle::create($validated);

        return redirect()->route('ivf.home', ['tab' => 'cycles'])->with('success', "Treatment Cycle CYC-{$cycle->id} (Cycle #{$cycle->cycle_number}) started for {$couple->couple_code} ({$couple->wife->first_name} {$couple->wife->last_name}).");
    }

    public function deleteCycle($id)
    {
        $cycle = IvfCycle::findOrFail($id);
        $idStr = $cycle->id;
        $cycle->delete();

        return redirect()->route('ivf.home', ['tab' => 'cycles'])->with('success', "Cycle CYC-{$idStr} removed.");
    }

    public function updateCycle(Request $request, $id)
    {
        $cycle = IvfCycle::findOrFail($id);
        $cycle->update($request->validate($this->forUpdate($this->cycleRules())));

        return redirect()->route('ivf.home', ['tab' => 'cycles'])->with('success', "Cycle CYC-{$cycle->id} updated successfully.");
    }

    // -------------------------------------------------------------------------
    // 4. FOLLICULAR SCANS CRUD
    // -------------------------------------------------------------------------
    public function storeFollicularScan(Request $request)
    {
        $validated = $request->validate($this->scanRules());
        $cycleInput = (string) $request->input('cycle_id');

        // If user chose a couple without a cycle (prefixed with new_cpl_)
        $startsNewCycle = str_starts_with($cycleInput, 'new_cpl_');
        $selectedId = $startsNewCycle ? Str::after($cycleInput, 'new_cpl_') : $cycleInput;
        $selected = ctype_digit($selectedId) ? ($startsNewCycle ? Couple::find($selectedId) : IvfCycle::find($selectedId)) : null;

        if (! $selected) {
            throw ValidationException::withMessages(['cycle_id' => 'Select a valid treatment cycle or couple.']);
        }

        $scan = DB::transaction(function () use ($validated, $selected, $startsNewCycle) {
            if ($startsNewCycle) {
                $lastCycle = $this->latestCycle($selected);
                $selected = IvfCycle::create([
                    'couple_id' => $selected->id,
                    'cycle_number' => ($lastCycle?->cycle_number ?? 0) + 1,
                    'is_reattempt' => $lastCycle !== null,
                    'previous_cycle_id' => $lastCycle?->id,
                    'protocol_name' => 'Flexible GnRH Antagonist Protocol',
                    'cycle_type' => 'Self-ICSI',
                    'start_date' => $validated['scan_date'],
                    'status' => 'Stimulation',
                    'cycle_notes' => 'Auto-initiated during follicular scan entry',
                ]);
            }

            return $selected->scans()->create($validated);
        });

        return redirect()->route('ivf.home', ['tab' => 'cycles'])->with('success', "Follicular scan recorded for CYC-{$scan->cycle_id} (Day {$scan->cycle_day}).");
    }

    public function updateFollicularScan(Request $request, $id)
    {
        $scan = FollicularScan::findOrFail($id);
        $scan->update($request->validate($this->forUpdate($this->scanRules())));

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
    public function storeLabRecord(Request $request)
    {
        $validated = $this->withoutNulls($request->validate(['cycle_id' => 'required|exists:ivf_cycles,id'] + $this->labRules()));
        $this->ensureLabCountsAreConsistent($validated);

        $record = OpuAndLabRecord::create($validated);

        $cycle = IvfCycle::find($validated['cycle_id']);
        if ($cycle && in_array($cycle->status, ['Stimulation', 'OPU_Scheduled'])) {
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

    public function updateLabRecord(Request $request, $id)
    {
        $lab = OpuAndLabRecord::findOrFail($id);
        $validated = $request->validate($this->forUpdate($this->labRules(), [
            'mi_count', 'gv_count', 'day3_cleaved_count', 'day5_blast_count',
            'insemination_method', 'semen_prep_method', 'embryologist_name',
        ]));
        $this->ensureLabCountsAreConsistent($validated + $lab->only(array_keys($this->labRules())));
        $lab->update($validated);

        return redirect()->route('ivf.home', ['tab' => 'laboratory'])->with('success', "Lab record for CYC-{$lab->cycle_id} updated.");
    }

    // -------------------------------------------------------------------------
    // 6. TRANSFERS CRUD
    // -------------------------------------------------------------------------
    public function storeTransfer(Request $request)
    {
        $validated = $this->withoutNulls($request->validate(
            ['cycle_id' => 'required|exists:ivf_cycles,id'] + $this->transferRules() + $this->outcomeRules()
        ));

        $transfer = DB::transaction(function () use ($validated) {
            $transfer = EmbryoTransfer::create(Arr::only($validated, ['cycle_id', ...array_keys($this->transferRules())]) + ['ultrasound_guided' => true]);
            $transfer->cycle->update(['status' => 'Transfer_Completed']);

            $outcome = CycleOutcome::firstOrNew(['cycle_id' => $transfer->cycle_id]);
            $this->saveOutcome($outcome, Arr::only($validated, array_keys($this->outcomeRules())));

            return $transfer;
        });

        return redirect()->route('ivf.home', ['tab' => 'transfers'])->with('success', "Embryo Transfer record saved for CYC-{$transfer->cycle_id}.");
    }

    public function deleteTransfer($id)
    {
        $et = EmbryoTransfer::findOrFail($id);
        $cid = $et->cycle_id;
        $et->delete();

        return redirect()->route('ivf.home', ['tab' => 'transfers'])->with('success', "Transfer record for CYC-{$cid} deleted.");
    }

    public function updateTransfer(Request $request, $id)
    {
        $et = EmbryoTransfer::findOrFail($id);
        $et->update($request->validate($this->forUpdate($this->transferRules(), ['catheter_type', 'ease_of_transfer', 'doctor_name'])));

        return redirect()->route('ivf.home', ['tab' => 'transfers'])->with('success', "Transfer record for CYC-{$et->cycle_id} updated.");
    }

    // -------------------------------------------------------------------------
    // 7. CYCLE OUTCOMES & RE-ATTEMPTS CRUD
    // -------------------------------------------------------------------------
    public function storeFailureRca(Request $request)
    {
        $validated = $request->validate([
            'cycle_id' => 'required|exists:ivf_cycles,id',
            'failure_stage' => 'required|string|max:255',
            'root_cause_analysis' => 'required|string',
            'reattempt_strategy' => 'nullable|string',
        ]);

        $outcome = CycleOutcome::firstOrNew(['cycle_id' => $validated['cycle_id']]);
        $outcome->is_failure = true;
        $outcome->failure_stage = $validated['failure_stage'];
        $outcome->root_cause_analysis = $validated['root_cause_analysis'];
        $outcome->reattempt_strategy = $validated['reattempt_strategy'] ?? 'Protocol modification and targeted adjuvant therapy recommended.';
        if (! $outcome->result_status || $outcome->result_status === 'Positive') {
            $outcome->result_status = 'Negative';
        }
        $outcome->save();

        $cycle = IvfCycle::find($validated['cycle_id']);
        if ($cycle) {
            $cycle->update(['status' => 'Outcome_Failed']);
        }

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

    public function updateOutcome(Request $request, $id)
    {
        $outcome = CycleOutcome::with('cycle')->findOrFail($id);
        $validated = $request->validate($this->forUpdate($this->outcomeRules(), ['gestational_sacs', 'fetal_heartbeat']) + [
            'failure_stage' => 'sometimes|nullable|string|max:255',
            'root_cause_analysis' => 'sometimes|nullable|string',
            'reattempt_strategy' => 'sometimes|nullable|string',
        ]);

        DB::transaction(fn () => $this->saveOutcome($outcome, $validated));

        $tab = $request->has('result_status') && $request->user()->canAccessTab('transfers') ? 'transfers' : 'failures';

        return redirect()->route('ivf.home', ['tab' => $tab])->with('success', "Outcome record for CYC-{$outcome->cycle_id} updated.");
    }

    public function planReattempt(Request $request)
    {
        $validated = $request->validate([
            'couple_id' => 'required|exists:couples,id',
            'previous_cycle_id' => ['required', Rule::exists('ivf_cycles', 'id')->where('couple_id', $request->integer('couple_id'))],
            'protocol_name' => 'required|string|max:255',
            'cycle_type' => 'required|string|max:255',
            'start_date' => 'required|date',
            'cycle_notes' => 'nullable|string',
        ], ['previous_cycle_id.exists' => 'The reference cycle does not belong to the selected couple.']);

        $couple = Couple::findOrFail($validated['couple_id']);
        $newCycle = IvfCycle::create($validated + [
            'cycle_number' => $this->latestCycle($couple)->cycle_number + 1,
            'is_reattempt' => true,
            'status' => 'Stimulation',
        ]);

        return redirect()->route('ivf.home', ['tab' => 'failures'])->with('success', "Cycle #{$newCycle->cycle_number} re-attempt authorized & launched for couple.");
    }

    // -------------------------------------------------------------------------
    // 8. ANTENATAL CARE (ANC) CRUD
    // -------------------------------------------------------------------------
    public function storeAnc(Request $request)
    {
        $validated = $request->validate(['cycle_id' => 'required|exists:ivf_cycles,id'] + $this->ancRules());

        $cycle = IvfCycle::with('couple.wife')->findOrFail($validated['cycle_id']);
        $validated['couple_id'] = $cycle->couple_id;

        $anc = AntenatalRecord::create($validated);

        $wifeName = $cycle->couple->wife ? ($cycle->couple->wife->first_name.' '.$cycle->couple->wife->last_name) : 'Patient';

        return redirect()->route('ivf.home', ['tab' => 'antenatal'])->with('success', "New Antenatal Care record ANC-{$anc->id} registered for {$wifeName}.");
    }

    public function deleteAnc($id)
    {
        $anc = AntenatalRecord::findOrFail($id);
        $ancId = $anc->id;
        $anc->delete();

        return redirect()->route('ivf.home', ['tab' => 'antenatal'])->with('success', "Antenatal record ANC-{$ancId} removed.");
    }

    public function updateAnc(Request $request, $id)
    {
        $anc = AntenatalRecord::findOrFail($id);
        $anc->update($request->validate($this->forUpdate($this->ancRules())));

        return redirect()->route('ivf.home', ['tab' => 'antenatal'])->with('success', "ANC record ANC-{$anc->id} updated.");
    }

    // -------------------------------------------------------------------------
    // 9. DELIVERIES CRUD
    // -------------------------------------------------------------------------
    public function storeDelivery(Request $request)
    {
        $validated = $request->validate(['antenatal_record_id' => 'required|exists:antenatal_records,id'] + $this->deliveryRules() + [
            'baby_name' => 'nullable|string|max:255',
            'baby_gender' => 'nullable|required_with:baby_name|in:Female,Male,Undetermined',
            'birth_weight_grams' => 'nullable|required_with:baby_name|integer|min:300|max:8000',
            'apgar_1min' => 'nullable|required_with:baby_name|integer|min:0|max:10',
            'apgar_5min' => 'nullable|required_with:baby_name|integer|min:0|max:10',
            'pediatrician_name' => 'nullable|string|max:255',
            'discharge_notes' => 'nullable|string',
        ]);

        $delivery = DB::transaction(function () use ($validated) {
            $delivery = DeliveryRecord::create(Arr::only($validated, ['antenatal_record_id', ...array_keys($this->deliveryRules())]));
            $anc = AntenatalRecord::with('couple')->findOrFail($validated['antenatal_record_id']);
            $anc->update(['pregnancy_status' => 'Delivered']);

            if (! empty($validated['baby_name'])) {
                $this->registerNewborn($delivery, $anc->couple, $validated);
            }

            return $delivery;
        });

        return redirect()->route('ivf.home', ['tab' => 'deliveries'])->with('success', "New delivery record DEL-{$delivery->id} registered successfully.");
    }

    public function deleteDelivery($id)
    {
        $del = DeliveryRecord::findOrFail($id);
        $delId = $del->id;
        $del->delete();

        return redirect()->route('ivf.home', ['tab' => 'deliveries'])->with('success', "Delivery record DEL-{$delId} removed.");
    }

    public function updateDelivery(Request $request, $id)
    {
        $del = DeliveryRecord::findOrFail($id);
        $del->update($request->validate($this->forUpdate($this->deliveryRules())));

        return redirect()->route('ivf.home', ['tab' => 'deliveries'])->with('success', "Delivery DEL-{$del->id} record updated.");
    }

    // -------------------------------------------------------------------------
    // 10. BABIES & PEDIATRICS CRUD
    // -------------------------------------------------------------------------
    public function updateBaby(Request $request, $id)
    {
        $baby = BabyRecord::findOrFail($id);
        $baby->update($request->validate([
            'baby_name' => 'sometimes|required|string|max:255',
            'gender' => 'sometimes|required|in:Female,Male,Undetermined',
            'birth_weight_grams' => 'sometimes|required|integer|min:300|max:8000',
            'apgar_1min' => 'sometimes|required|integer|min:0|max:10',
            'apgar_5min' => 'sometimes|required|integer|min:0|max:10',
            'pediatrician_name' => 'sometimes|required|string|max:255',
            'discharge_notes' => 'sometimes|nullable|string',
        ]));

        return redirect()->route('ivf.home', ['tab' => 'pediatrics'])->with('success', "Baby record {$baby->baby_code} updated.");
    }

    public function storeVaccine(Request $request)
    {
        $validated = $request->validate([
            'baby_record_id' => 'required|exists:baby_records,id',
            'milestone_stage' => 'nullable|string|max:255',
            'due_date' => 'nullable|date',
            'vaccine_name' => 'nullable|string|max:255',
            'preset_vaccines' => 'nullable|array',
            'preset_vaccines.*' => 'required|string|max:255',
            'vaccine_items' => 'nullable|array',
            'vaccine_items.*.vaccine_name' => 'nullable|string|max:255',
            'vaccine_items.*.milestone_stage' => 'nullable|string|max:255',
            'vaccine_items.*.due_date' => 'nullable|required_with:vaccine_items.*.vaccine_name|date',
        ]);

        // Custom rows take priority over a preset bundle, then a single vaccine.
        $items = collect($validated['vaccine_items'] ?? [])->filter(fn (array $item): bool => ! empty($item['vaccine_name']));
        if ($items->isEmpty()) {
            $items = collect($validated['preset_vaccines'] ?? array_filter([$validated['vaccine_name'] ?? null]))
                ->map(fn (string $name): array => ['vaccine_name' => $name]);
        }

        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['vaccine_name' => 'Select or enter at least one vaccine.']);
        }

        $baby = BabyRecord::findOrFail($validated['baby_record_id']);
        DB::transaction(fn () => $items->each(fn (array $item) => $baby->vaccinations()->create([
            'vaccine_name' => trim($item['vaccine_name']),
            'milestone_stage' => $item['milestone_stage'] ?? $validated['milestone_stage'] ?? 'Routine Milestone',
            'due_date' => $item['due_date'] ?? $validated['due_date'] ?? now()->toDateString(),
            'status' => 'Scheduled',
        ])));

        return redirect()->route('ivf.home', ['tab' => 'pediatrics'])->with('success', "{$items->count()} vaccine(s) successfully scheduled for {$baby->baby_name}.");
    }

    public function updateVaccine(Request $request, $id)
    {
        $vaccine = VaccinationSchedule::findOrFail($id);
        $vaccine->update($request->validate([
            'vaccine_name' => 'sometimes|required|string|max:255',
            'milestone_stage' => 'sometimes|required|string|max:255',
            'due_date' => 'sometimes|required|date',
            'status' => 'required|in:Scheduled,Administered,Overdue',
        ] + $this->administrationRules('nullable|required_if:status,Administered')));

        return redirect()->route('ivf.home', ['tab' => 'pediatrics'])->with('success', 'Vaccination details & clinical records updated.');
    }

    public function updateVaccineStatus(Request $request, $id)
    {
        $vaccine = VaccinationSchedule::findOrFail($id);
        $status = $request->validate(['status' => 'required|in:Scheduled,Administered'])['status'];

        if ($status === 'Administered') {
            $vaccine->update($request->validate($this->administrationRules('required')) + ['status' => $status]);

            return redirect()->route('ivf.home', ['tab' => 'pediatrics'])->with('success', "Vaccine {$vaccine->vaccine_name} administered and clinical observations logged.");
        }

        $vaccine->update(array_fill_keys(array_keys($this->administrationRules('nullable')), null) + ['status' => $status]);

        return redirect()->route('ivf.home', ['tab' => 'pediatrics'])->with('success', "Vaccine {$vaccine->vaccine_name} moved back to Scheduled.");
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
    public function storeCryo(Request $request)
    {
        if (! $request->filled('couple_id') && $request->filled('cycle_id')) {
            $request->merge(['couple_id' => IvfCycle::find($request->integer('cycle_id'))?->couple_id]);
        }

        $validated = $request->validate([
            'couple_id' => 'required|exists:couples,id',
            'cycle_id' => ['nullable', Rule::exists('ivf_cycles', 'id')->where('couple_id', $request->integer('couple_id'))],
        ] + $this->cryoRules(), ['cycle_id.exists' => 'The selected cycle does not belong to the selected couple.']);
        $this->ensureExpiryFollowsFreeze($validated);

        $cryo = CryobankStorage::create($validated);

        return redirect()->route('ivf.home', ['tab' => 'cryobank'])->with('success', "Specimen CRYO-{$cryo->id} registered in Cryobank.");
    }

    public function updateCryo(Request $request, $id)
    {
        $cryo = CryobankStorage::findOrFail($id);
        $validated = $request->validate($this->forUpdate($this->cryoRules()));
        $this->ensureExpiryFollowsFreeze($validated + $cryo->only(['freeze_date', 'expiry_date']));
        $cryo->update($validated);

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
            'password' => 'required|string|min:6|confirmed',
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
            'password' => 'nullable|string|min:6',
        ]);

        if ($user->is($request->user()) && ($validated['role'] !== $user->role || $validated['status'] !== 'Active')) {
            return redirect()->route('ivf.home', ['tab' => 'settings'])->withErrors(['user' => 'You cannot change the role or suspend your own logged-in account.']);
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

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
        ]);

        $user = $request->user();
        $tab = $user->canAccessTab('settings') ? 'settings' : 'overview';

        if (! Hash::check($request->current_password, $user->password)) {
            return redirect()->route('ivf.home', ['tab' => $tab])->withErrors(['current_password' => 'Current password entered is incorrect.']);
        }

        $user->password = Hash::make($request->new_password);
        $user->save();

        return redirect()->route('ivf.home', ['tab' => $tab])->with('success', 'Your password has been changed successfully.');
    }

    public function updateClinicSettings(Request $request)
    {
        $validated = $request->validate([
            'clinic_name' => 'required|string|max:255',
            'art_reg_no' => 'required|string|max:255',
            'director_name' => 'required|string|max:255',
            'incubator_temp' => 'required|string|max:255',
            'ln2_alarm' => 'required|string|max:255',
            'contact_phone' => 'nullable|string|max:50',
            'contact_email' => 'nullable|email|max:255',
            'clinic_address' => 'nullable|string',
        ]);

        ClinicSetting::getMasterSettings()->update($validated);

        return redirect()->route('ivf.home', ['tab' => 'settings'])->with('success', 'Clinic master profile and lab environmental baselines updated and saved successfully.');
    }

    // -------------------------------------------------------------------------
    // SHARED VALIDATION RULES & HELPERS
    // -------------------------------------------------------------------------

    /**
     * Turn create rules into update rules: absent fields are left alone, and
     * fields whose column cannot hold null may not be blanked.
     *
     * @param  array<string, string>  $rules
     * @param  array<int, string>  $notNullable
     * @return array<string, string>
     */
    private function forUpdate(array $rules, array $notNullable = []): array
    {
        foreach ($rules as $field => $rule) {
            if (in_array($field, $notNullable, true)) {
                $rule = Str::replaceStart('nullable', 'required', $rule);
            }
            $rules[$field] = 'sometimes|'.$rule;
        }

        return $rules;
    }

    /**
     * Drop blank optional fields so that the column defaults apply.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function withoutNulls(array $validated): array
    {
        return array_filter($validated, fn (mixed $value): bool => $value !== null);
    }

    /**
     * @return array<string, string>
     */
    private function leadRules(): array
    {
        return [
            'wife_name' => 'required|string|max:255',
            'husband_name' => 'nullable|string|max:255',
            'phone' => 'required|string|max:50',
            'email' => 'nullable|email|max:255',
            'infertility_years' => 'required|integer|min:0|max:80',
            'infertility_type' => 'required|string|max:255',
            'source' => 'required|string|max:255',
            'status' => 'sometimes|required|in:New,Contacted,Consult Scheduled,Converted,Dropped',
            'notes' => 'nullable|string',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function coupleRules(): array
    {
        return [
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
        ];
    }

    /**
     * @return array<string, string>
     */
    private function workupRules(): array
    {
        return [
            'female_amh' => 'nullable|numeric|min:0|max:999.99',
            'female_afc' => 'nullable|integer|min:0|max:200',
            'female_fsh' => 'nullable|numeric|min:0|max:999.99',
            'female_tsh' => 'nullable|numeric|min:0|max:999.99',
            'tubal_patency' => 'nullable|string|max:255',
            'uterine_cavity_notes' => 'nullable|string',
            'sperm_count_million' => 'nullable|numeric|min:0|max:9999.99',
            'sperm_motility_percent' => 'nullable|integer|min:0|max:100',
            'sperm_morphology_percent' => 'nullable|integer|min:0|max:100',
            'sperm_dfi_percent' => 'nullable|integer|min:0|max:100',
            'clinical_diagnosis' => 'required|string|max:255',
            'doctor_recommendation' => 'nullable|string',
        ];
    }

    /**
     * @return array<string, string>
     */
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

    /**
     * @return array<string, string>
     */
    private function scanRules(): array
    {
        return [
            'scan_date' => 'required|date',
            'cycle_day' => 'required|integer|min:1|max:60',
            'right_ovary_follicles' => 'required|string|max:255',
            'left_ovary_follicles' => 'required|string|max:255',
            'endometrium_thickness_mm' => 'required|numeric|min:0|max:50',
            'endometrium_pattern' => 'required|string|max:255',
            'estradiol_e2_pg_ml' => 'nullable|numeric|min:0|max:999999.99',
            'progesterone_p4_ng_ml' => 'nullable|numeric|min:0|max:9999.99',
            'gonadotropin_dose_given' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function labRules(): array
    {
        return [
            'opu_date' => 'required|date',
            'oocytes_retrieved' => 'required|integer|min:0|max:200',
            'mii_mature_count' => 'required|integer|min:0',
            'mi_count' => 'nullable|integer|min:0',
            'gv_count' => 'nullable|integer|min:0',
            'fertilized_2pn_count' => 'required|integer|min:0',
            'day3_cleaved_count' => 'nullable|integer|min:0',
            'day5_blast_count' => 'nullable|integer|min:0',
            'blastocyst_grades' => 'nullable|string|max:255',
            'insemination_method' => 'nullable|string|max:255',
            'semen_prep_method' => 'nullable|string|max:255',
            'embryologist_name' => 'nullable|string|max:255',
        ];
    }

    /**
     * Each lab stage can only contain oocytes or embryos from the stage before it.
     *
     * @param  array<string, mixed>  $record
     */
    private function ensureLabCountsAreConsistent(array $record): void
    {
        $count = fn (string $field): int => (int) ($record[$field] ?? 0);
        $errors = [];

        if ($count('mii_mature_count') + $count('mi_count') + $count('gv_count') > $count('oocytes_retrieved')) {
            $errors['mii_mature_count'] = 'MII, MI and GV oocytes together cannot exceed the oocytes retrieved.';
        }
        if ($count('fertilized_2pn_count') > $count('mii_mature_count') + $count('mi_count')) {
            $errors['fertilized_2pn_count'] = 'Fertilized (2PN) oocytes cannot exceed the MII and MI oocytes.';
        }
        if (max($count('day3_cleaved_count'), $count('day5_blast_count')) > $count('fertilized_2pn_count')) {
            $errors['day3_cleaved_count'] = 'Day 3 embryos and Day 5 blastocysts cannot exceed the fertilized (2PN) oocytes.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @return array<string, string>
     */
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

    /**
     * @return array<string, string>
     */
    private function outcomeRules(): array
    {
        return [
            'betahcg_day14' => 'nullable|numeric|min:0|max:999999.99',
            'betahcg_day16' => 'nullable|numeric|min:0|max:999999.99',
            'result_status' => 'nullable|in:Positive,Negative,Biochemical Pregnancy,Clinical Miscarriage',
            'gestational_sacs' => 'nullable|integer|min:0|max:10',
            'fetal_heartbeat' => 'nullable|boolean',
        ];
    }

    /**
     * Save an outcome and keep the cycle status and failure flag in step with its result.
     *
     * @param  array<string, mixed>  $values
     */
    private function saveOutcome(CycleOutcome $outcome, array $values): void
    {
        $outcome->fill($values);

        if ($outcome->isDirty('result_status')) {
            $outcome->is_failure = in_array($outcome->result_status, ['Negative', 'Clinical Miscarriage'], true);
            $outcome->failure_stage = $outcome->is_failure ? 'Implantation Failure' : null;
        }

        if (array_key_exists('result_status', $values)) {
            $outcome->cycle->update(['status' => match ($outcome->result_status) {
                'Positive' => 'Outcome_Positive',
                'Negative', 'Clinical Miscarriage' => 'Outcome_Failed',
                default => 'Transfer_Completed',
            }]);
        }

        $outcome->save();
    }

    /**
     * @return array<string, string>
     */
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

    /**
     * @return array<string, string>
     */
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

    /**
     * Register the baby and schedule the birth vaccines. Staff mark a vaccine as
     * administered only after giving it, with the real batch number.
     *
     * @param  array<string, mixed>  $details
     */
    private function registerNewborn(DeliveryRecord $delivery, Couple $couple, array $details): void
    {
        $codePrefix = 'BBY-'.Str::after($couple->couple_code, 'CPL-').'-';
        $suffix = 'A';
        while (BabyRecord::where('baby_code', $codePrefix.$suffix)->exists()) {
            $suffix++;
        }

        $baby = $delivery->babies()->create($this->withoutNulls([
            'baby_code' => $codePrefix.$suffix,
            'baby_name' => $details['baby_name'],
            'gender' => $details['baby_gender'],
            'birth_weight_grams' => $details['birth_weight_grams'],
            'apgar_1min' => $details['apgar_1min'],
            'apgar_5min' => $details['apgar_5min'],
            'pediatrician_name' => $details['pediatrician_name'] ?? null,
            'discharge_notes' => $details['discharge_notes'] ?? null,
        ]));

        foreach (['BCG (Tuberculosis)', 'OPV-0 (Oral Polio)', 'Hepatitis B (Birth Dose)'] as $vaccineName) {
            $baby->vaccinations()->create([
                'vaccine_name' => $vaccineName,
                'milestone_stage' => 'At Birth',
                'due_date' => Carbon::parse($details['delivery_datetime'])->toDateString(),
                'status' => 'Scheduled',
            ]);
        }
    }

    /**
     * @return array<string, string>
     */
    private function administrationRules(string $presence): array
    {
        return [
            'administered_date' => $presence.'|date',
            'batch_number' => $presence.'|string|max:255',
            'administered_by' => $presence.'|string|max:255',
            'site_and_route' => 'nullable|string|max:255',
            'manufacturer' => 'nullable|string|max:255',
            'vaccine_expiry_date' => 'nullable|date',
            'baby_weight_at_vac' => 'nullable|string|max:255',
            'temperature_f' => 'nullable|string|max:255',
            'clinical_remarks' => 'nullable|string',
        ];
    }

    /**
     * @return array<string, string>
     */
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
            'expiry_date' => 'required|date',
            'status' => 'required|in:Stored,Thawed,Disposed,Transferred,Quarantined',
        ];
    }

    /**
     * @param  array<string, mixed>  $specimen
     */
    private function ensureExpiryFollowsFreeze(array $specimen): void
    {
        if (Carbon::parse($specimen['expiry_date'])->lte(Carbon::parse($specimen['freeze_date']))) {
            throw ValidationException::withMessages(['expiry_date' => 'The expiry date must be after the freeze date.']);
        }
    }

    private function latestCycle(Couple $couple): ?IvfCycle
    {
        return $couple->cycles()->reorder()->orderByDesc('cycle_number')->orderByDesc('id')->first();
    }

    private function nextLeadCode(): string
    {
        $prefix = 'LED-'.date('Y').'-';
        $lastNumber = Lead::where('lead_code', 'like', $prefix.'%')->pluck('lead_code')
            ->max(fn (string $code): int => (int) Str::after($code, $prefix)) ?? 0;

        return $prefix.str_pad((string) ($lastNumber + 1), 3, '0', STR_PAD_LEFT);
    }

    private function nextMrn(string $genderCode): string
    {
        $number = 1000 + (Patient::max('id') ?? 0) + 1;
        while (Patient::where('mrn', "MRN-{$genderCode}-{$number}")->exists()) {
            $number++;
        }

        return "MRN-{$genderCode}-{$number}";
    }

    /**
     * Success rates calculated from recorded data. A rate is null until there is data for it.
     *
     * @return array<string, float|null>
     */
    private function clinicalBenchmarks(): array
    {
        $rate = fn (int|float $part, int|float $whole): ?float => $whole > 0 ? round($part / $whole * 100, 1) : null;

        $lab = OpuAndLabRecord::selectRaw('SUM(mii_mature_count) as mature, SUM(fertilized_2pn_count) as fertilized, SUM(day5_blast_count) as blastocysts')->first();
        $resolvedCycles = IvfCycle::has('transfers')->whereHas('outcome', fn ($query) => $query->whereNotNull('result_status'));
        $resolvedCount = (clone $resolvedCycles)->count();
        $pregnantCount = (clone $resolvedCycles)->whereHas('outcome', fn ($query) => $query->whereIn('result_status', ['Positive', 'Clinical Miscarriage']))->count();
        $liveBirthCount = (clone $resolvedCycles)->whereHas('antenatalRecords.delivery.babies')->count();

        return [
            'pregnancy' => $rate($pregnantCount, $resolvedCount),
            'fertilization' => $rate((int) $lab->fertilized, (int) $lab->mature),
            'blastulation' => $rate((int) $lab->blastocysts, (int) $lab->fertilized),
            'single_transfer' => $rate(EmbryoTransfer::where('embryos_transferred_count', 1)->count(), EmbryoTransfer::count()),
            'live_birth' => $rate($liveBirthCount, $resolvedCount),
        ];
    }
}
