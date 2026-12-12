<?php

namespace App\Http\Controllers;

use App\Enums\ActionType;
use App\Models\Beneficiary;
use App\Models\Child;
use App\Models\ClinicalConsultation;
use App\Models\ClinicalDiagnosis;
use App\Models\Encounter;
use App\Models\EncounterAction;
use App\Models\Facility;
use App\Models\IcdCode;
use App\Models\Patient;
use App\Models\Program;
use App\Models\ServiceCategory;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\Spouse;
use App\Models\VitalSign;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QuickReferralController extends Controller
{
    public function index()
    {
        $icdCodes = IcdCode::orderByRaw('code COLLATE utf8mb4_bin')->get();

        $rawServices = DB::table('service_items')
            ->join('service_types', 'service_items.service_type_id', '=', 'service_types.id')
            ->join('service_categories', 'service_types.service_category_id', '=', 'service_categories.id')
            ->select(
                'service_categories.id as cat_id',
                'service_categories.name as cat_name',
                'service_types.name as type_name',
                'service_items.id as id',
                'service_items.name as item_name'
            )
            ->orderBy('service_categories.name')
            ->orderBy('service_types.name')
            ->orderBy('service_items.name')
            ->get()
            ->groupBy('cat_name');

        $labCats = [];
        $radCats = [];
        $otherCats = [];
        foreach ($rawServices as $catName => $items) {
            $lower = strtolower($catName);
            if (str_contains($lower, 'laboratory') || str_contains($lower, 'haematolog') || str_contains($lower, 'hematolog')) {
                $labCats[$catName] = $items;
            } elseif (str_contains($lower, 'radiolog')) {
                $radCats[$catName] = $items;
            } else {
                $otherCats[$catName] = $items;
            }
        }
        ksort($otherCats);
        $serviceCategories = collect($labCats + $radCats + $otherCats);

        $currentFacilityId = Auth::user()->facility_id;
        $facilities = Facility::orderBy('name')->get(['id', 'name', 'lga', 'ward', 'type']);
        $isSuperAdmin = Auth::user()->hasSpecificRole('Super Admins');

        return view('doctor.quick-referral.index', compact(
            'icdCodes',
            'serviceCategories',
            'facilities',
            'currentFacilityId',
            'isSuperAdmin'
        ));
    }

    public function searchBeneficiary(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $user = Auth::user();
        $isSuperAdmin = $user->hasSpecificRole('Super Admins');
        $searchAll = ($isSuperAdmin && $request->boolean('all_facilities')) || empty($user->facility_id);
        $facilityId = $user->facility_id;

        $formatPhoto = function (?string $photo) {
            if (!$photo) {
                return null;
            }
            if (str_starts_with($photo, 'http')) {
                return $photo;
            }
            return 'http://eboschma.bornostate.gov.ng/storage/' . ltrim($photo, '/');
        };

        $formatAge = function ($dob) {
            if (!$dob) {
                return null;
            }
            try {
                return Carbon::parse($dob)->age;
            } catch (\Throwable $e) {
                return null;
            }
        };

        $beneficiariesQuery = Beneficiary::with(['patient', 'program', 'facility'])
            ->where(function ($sub) use ($q) {
                $sub->where('fullname', 'like', "%{$q}%")
                    ->orWhere('boschma_no', 'like', "%{$q}%")
                    ->orWhere('nin', 'like', "%{$q}%")
                    ->orWhere('phone_no', 'like', "%{$q}%");
            });
        if (!$searchAll && $facilityId) {
            $beneficiariesQuery->where('facility_id', $facilityId);
        }
        $beneficiaries = $beneficiariesQuery->take(10)->get()->map(function ($b) use ($formatPhoto, $formatAge) {
            return [
                'id'            => $b->id,
                'type'          => 'beneficiary',
                'name'          => $b->fullname,
                'boschma_no'    => $b->boschma_no,
                'gender'        => $b->gender,
                'dob'           => $b->date_of_birth,
                'age'           => $formatAge($b->date_of_birth),
                'phone'         => $b->phone_no,
                'nin'           => $b->nin,
                'photo_url'     => $formatPhoto($b->photo),
                'program_name'  => $b->program?->name ?? 'N/A',
                'facility_name' => $b->facility?->name ?? 'N/A',
                'file_number'   => $b->patient?->file_number,
                'has_patient'   => (bool) $b->patient,
            ];
        });

        $spousesQuery = Spouse::with(['beneficiary.program', 'beneficiary.facility', 'facility', 'patient'])
            ->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('boschma_no', 'like', "%{$q}%")
                    ->orWhere('nin', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%");
            });
        if (!$searchAll && $facilityId) {
            $spousesQuery->where('facility_id', $facilityId);
        }
        $spouses = $spousesQuery->take(10)->get()->map(function ($s) use ($formatPhoto, $formatAge) {
            return [
                'id'            => $s->id,
                'type'          => 'spouse',
                'name'          => $s->name,
                'boschma_no'    => $s->boschma_no,
                'gender'        => $s->gender,
                'dob'           => $s->dob,
                'age'           => $formatAge($s->dob),
                'phone'         => $s->phone,
                'nin'           => $s->nin,
                'photo_url'     => $formatPhoto($s->photo),
                'program_name'  => $s->beneficiary?->program?->name ?? 'N/A',
                'facility_name' => $s->facility?->name ?? $s->beneficiary?->facility?->name ?? 'N/A',
                'file_number'   => $s->patient?->file_number,
                'has_patient'   => (bool) $s->patient,
            ];
        });

        $childrenQuery = Child::with(['beneficiary.program', 'beneficiary.facility', 'facility', 'patient'])
            ->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('boschma_no', 'like', "%{$q}%")
                    ->orWhere('nin', 'like', "%{$q}%");
            });
        if (!$searchAll && $facilityId) {
            $childrenQuery->where('facility_id', $facilityId);
        }
        $children = $childrenQuery->take(10)->get()->map(function ($c) use ($formatPhoto, $formatAge) {
            return [
                'id'            => $c->id,
                'type'          => 'child',
                'name'          => $c->name,
                'boschma_no'    => $c->boschma_no,
                'gender'        => $c->gender,
                'dob'           => $c->dob,
                'age'           => $formatAge($c->dob),
                'phone'         => null,
                'nin'           => $c->nin,
                'photo_url'     => $formatPhoto($c->photo),
                'program_name'  => $c->beneficiary?->program?->name ?? 'N/A',
                'facility_name' => $c->facility?->name ?? $c->beneficiary?->facility?->name ?? 'N/A',
                'file_number'   => $c->patient?->file_number,
                'has_patient'   => (bool) $c->patient,
            ];
        });

        $results = $beneficiaries->concat($spouses)->concat($children)->take(20)->values();

        return response()->json($results);
    }

    public function store(Request $request)
    {
        $request->validate([
            'enrollee_type'            => 'required|in:beneficiary,spouse,child',
            'enrollee_id'              => 'required|integer',
            'nature_of_visit'          => 'required|string|max:100',
            'visit_date'               => 'required|date',
            'chief_complaint'          => 'nullable|string|max:500',

            'temperature'              => 'nullable|numeric|min:30|max:45',
            'blood_pressure_systolic'  => 'nullable|integer|min:50|max:250',
            'blood_pressure_diastolic' => 'nullable|integer|min:30|max:150',
            'pulse_rate'               => 'nullable|integer|min:30|max:200',
            'respiration_rate'         => 'nullable|integer|min:5|max:60',
            'spo2'                     => 'nullable|integer|min:50|max:100',
            'weight'                   => 'nullable|numeric|min:1|max:500',
            'height'                   => 'nullable|numeric|min:30|max:250',
            'overall_priority'         => 'nullable|in:Red,Yellow,Green',
            'triage_notes'             => 'nullable|string|max:1000',

            'past_medical_history'     => 'required|string',
            'presenting_complaints'    => 'required|string',
            'physical_examination'     => 'required|string',
            'provisional_diagnosis'    => 'required|array|min:1',
            'provisional_diagnosis.*'  => 'required|exists:icd_codes,id',
            'confirmed_diagnosis'      => 'required|array|min:1',
            'confirmed_diagnosis.*'    => 'required|exists:icd_codes,id',

            'investigation_required'   => 'nullable|in:Yes,No',
            'services'                 => 'nullable|array',
            'services.*'               => 'string',
            'investigation_note'       => 'nullable|string|max:2000',

            'to_facility_id'           => 'required|exists:facilities,id',
            'reason'                   => 'required|string|max:2000',
            'clinical_findings'        => 'nullable|string|max:2000',
        ], [
            'past_medical_history.required'  => 'Past medical history is required.',
            'presenting_complaints.required' => 'History taking / presenting complaints are required.',
            'physical_examination.required'  => 'Physical examination findings are required.',
            'provisional_diagnosis.required' => 'Please select at least one provisional diagnosis.',
            'provisional_diagnosis.min'      => 'Please select at least one provisional diagnosis.',
            'confirmed_diagnosis.required'   => 'Please select at least one confirmed diagnosis.',
            'confirmed_diagnosis.min'        => 'Please select at least one confirmed diagnosis.',
        ]);

        $user = Auth::user();
        $isSuperAdmin = $user->hasSpecificRole('Super Admins');
        $type = $request->input('enrollee_type');
        $enrolleeId = (int) $request->input('enrollee_id');

        switch ($type) {
            case 'spouse':
                $enrollee = Spouse::with(['beneficiary.program', 'patient'])->findOrFail($enrolleeId);
                $fullname = $enrollee->name;
                $boschmaNo = $enrollee->boschma_no;
                $enrolleeFacilityId = $enrollee->facility_id ?? $enrollee->beneficiary?->facility_id;
                $programId = $enrollee->beneficiary?->program_id;
                break;
            case 'child':
                $enrollee = Child::with(['beneficiary.program', 'patient'])->findOrFail($enrolleeId);
                $fullname = $enrollee->name;
                $boschmaNo = $enrollee->boschma_no;
                $enrolleeFacilityId = $enrollee->facility_id ?? $enrollee->beneficiary?->facility_id;
                $programId = $enrollee->beneficiary?->program_id;
                break;
            default:
                $enrollee = Beneficiary::with(['patient', 'program'])->findOrFail($enrolleeId);
                $fullname = $enrollee->fullname;
                $boschmaNo = $enrollee->boschma_no;
                $enrolleeFacilityId = $enrollee->facility_id;
                $programId = $enrollee->program_id;
                break;
        }

        if (!$isSuperAdmin && $user->facility_id && (int) $enrolleeFacilityId !== (int) $user->facility_id) {
            return response()->json(['error' => 'This beneficiary does not belong to your facility.'], 403);
        }

        $facilityId = $user->facility_id ?? $enrolleeFacilityId;
        if (!$facilityId) {
            return response()->json(['error' => 'No originating facility could be resolved for this referral.'], 422);
        }

        $programId = $programId ?? Program::query()->value('id');
        if (!$programId) {
            return response()->json(['error' => 'No program is configured for this patient.'], 422);
        }

        DB::beginTransaction();
        try {
            // 1. Register / resolve Patient record
            $patient = $enrollee->patient;
            if (!$patient && $boschmaNo) {
                $patient = Patient::where('enrollee_number', $boschmaNo)->first();
            }

            if (!$patient) {
                do {
                    $fileNumber = 'PAT-' . date('Y') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
                } while (Patient::where('file_number', $fileNumber)->exists());

                $patient = Patient::create([
                    'file_number'     => $fileNumber,
                    'enrollee_number' => $boschmaNo,
                    'enrollee_type'   => $type,
                ]);

                if ($type === 'beneficiary') {
                    $enrollee->update(['patient_id' => $patient->id]);
                }
            }

            // 2. Create Encounter marked Referred
            $encounter = Encounter::create([
                'patient_id'           => $patient->id,
                'facility_id'          => $facilityId,
                'program_id'           => $programId,
                'nature_of_visit'      => $request->nature_of_visit,
                'mode_of_entry'        => 'Walk-in',
                'reason_for_visit'     => $request->chief_complaint ?: Str::limit($request->presenting_complaints, 250),
                'status'               => Encounter::STATUS_REFERRED,
                'outcome'              => 'Referred',
                'officer_in_charge_id' => $user->id,
                'visit_date'           => $request->visit_date,
            ]);

            EncounterAction::create([
                'encounter_id' => $encounter->id,
                'user_id'      => $user->id,
                'action_type'  => ActionType::REGISTRATION,
                'description'  => 'Patient registered via Quick Referral by ' . $user->name,
                'action_time'  => now(),
            ]);

            // 3. Record Triage Vital Signs if any vital sign or note was supplied
            $hasVitals = $request->filled('temperature')
                || $request->filled('blood_pressure_systolic')
                || $request->filled('blood_pressure_diastolic')
                || $request->filled('pulse_rate')
                || $request->filled('respiration_rate')
                || $request->filled('spo2')
                || $request->filled('weight')
                || $request->filled('height')
                || $request->filled('triage_notes');

            if ($hasVitals) {
                $priority = $request->input('overall_priority') ?: 'Green';
                VitalSign::create([
                    'encounter_id'             => $encounter->id,
                    'taken_by'                 => $user->id,
                    'temperature'              => $request->temperature,
                    'blood_pressure_systolic'  => $request->blood_pressure_systolic,
                    'blood_pressure_diastolic' => $request->blood_pressure_diastolic,
                    'pulse_rate'               => $request->pulse_rate,
                    'respiration_rate'         => $request->respiration_rate,
                    'spo2'                     => $request->spo2,
                    'weight'                   => $request->weight,
                    'height'                   => $request->height,
                    'overall_priority'         => $priority,
                    'notes'                    => $request->triage_notes,
                ]);

                EncounterAction::create([
                    'encounter_id' => $encounter->id,
                    'user_id'      => $user->id,
                    'action_type'  => ActionType::TRIAGE,
                    'description'  => 'Patient triaged with ' . $priority . ' priority via Quick Referral by ' . $user->name,
                    'action_time'  => now(),
                ]);
            }

            // 4. Create Clinical Consultation (completed)
            $invRequired = $request->input('investigation_required', 'No') === 'Yes';
            $consultation = ClinicalConsultation::create([
                'encounter_id'           => $encounter->id,
                'doctor_id'              => $user->id,
                'presenting_complaints'  => $request->presenting_complaints,
                'past_medical_history'   => $request->past_medical_history,
                'physical_examination'   => $request->physical_examination,
                'investigation_required' => $invRequired,
                'investigation_note'     => $request->investigation_note,
                'status'                 => ClinicalConsultation::STATUS_COMPLETED,
            ]);

            // 5. Provisional & Confirmed Diagnoses
            foreach (array_filter(array_unique((array) $request->provisional_diagnosis)) as $diagId) {
                ClinicalDiagnosis::create([
                    'clinical_consultation_id' => $consultation->id,
                    'icd_code_id'              => $diagId,
                    'diagnosis_type'           => 'Provisional',
                ]);
            }

            foreach (array_filter(array_unique((array) $request->confirmed_diagnosis)) as $diagId) {
                ClinicalDiagnosis::create([
                    'clinical_consultation_id' => $consultation->id,
                    'icd_code_id'              => $diagId,
                    'diagnosis_type'           => 'Confirmed',
                ]);
            }

            // 6. Optional Investigations (ServiceOrder + ServiceOrderItems)
            if ($invRequired && !empty($request->services)) {
                $itemIds = [];
                foreach ((array) $request->services as $svcVal) {
                    if (str_contains((string) $svcVal, '::')) {
                        [, $uuid] = explode('::', (string) $svcVal, 2);
                        $uuid = trim($uuid);
                        if ($uuid !== '') {
                            $itemIds[] = $uuid;
                        }
                    }
                }
                $itemIds = array_values(array_unique($itemIds));
                $validIds = !empty($itemIds)
                    ? DB::table('service_items')->whereIn('id', $itemIds)->pluck('id')->all()
                    : [];

                if (!empty($validIds)) {
                    do {
                        $orderNo = 'ORD-' . date('Ymd') . '-' . strtoupper(Str::random(6));
                    } while (ServiceOrder::where('order_number', $orderNo)->exists());

                    $serviceOrder = ServiceOrder::create([
                        'encounter_id' => $encounter->id,
                        'patient_id'   => $patient->id,
                        'facility_id'  => $facilityId,
                        'ordered_by'   => $user->id,
                        'order_number' => $orderNo,
                        'status'       => 'pending',
                    ]);

                    foreach ($validIds as $svcId) {
                        ServiceOrderItem::create([
                            'service_order_id' => $serviceOrder->id,
                            'service_item_id'  => $svcId,
                            'status'           => 'pending',
                        ]);
                    }
                }
            }

            // 7. Create Patient Referral in service_referrals
            $toFacility = Facility::findOrFail($request->to_facility_id);
            $referralReason = trim($request->reason);
            if ($request->filled('clinical_findings')) {
                $referralReason .= "\n\nClinical Findings: " . trim($request->clinical_findings);
            }

            $referralId = DB::table('service_referrals')->insertGetId([
                'encounter_id'     => $encounter->id,
                'from_facility_id' => $facilityId,
                'to_facility_id'   => $toFacility->id,
                'referral_type'    => 'patient',
                'service_item_id'  => null,
                'reason'           => $referralReason,
                'status'           => 'pending',
                'approval_status'  => 'pending',
                'created_at'       => now(),
                'updated_at'       => now(),
            ]);

            // 8. Generate Authorization Code
            $authCode = 'AUTH' . date('Ymd') . str_pad($referralId % 10000, 4, '0', STR_PAD_LEFT);
            while (DB::table('authorizations')->where('authorization_code', $authCode)->exists()) {
                $authCode = 'AUTH' . date('Ymd') . rand(1000, 9999);
            }

            DB::table('authorizations')->insert([
                'authorization_code'  => $authCode,
                'patient_id'          => $patient->id,
                'encounter_id'        => $encounter->id,
                'service_referral_id' => $referralId,
                'approved_by'         => $user->id,
                'expires_at'          => now()->addDays(30),
                'created_at'          => now(),
                'updated_at'          => now(),
            ]);

            EncounterAction::create([
                'encounter_id' => $encounter->id,
                'user_id'      => $user->id,
                'action_type'  => ActionType::CONSULTATION,
                'description'  => 'Patient referred to ' . $toFacility->name . ' via Quick Referral. Reason: ' . Str::limit($request->reason, 100),
                'action_time'  => now(),
            ]);

            DB::commit();

            return response()->json([
                'success'          => true,
                'message'          => 'Patient registered, assessed, and referred to ' . $toFacility->name . ' successfully.',
                'referral_id'      => $referralId,
                'auth_code'        => $authCode,
                'patient_name'     => $fullname,
                'boschma_no'       => $boschmaNo,
                'file_number'      => $patient->file_number,
                'to_facility_name' => $toFacility->name,
                'pdf_url'          => route('doctor.consultation.referral-pdf', $referralId),
                'print_url'        => route('doctor.consultation.referral-pdf', ['referral' => $referralId, 'print' => 1]),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error' => 'Failed to complete quick referral: ' . $e->getMessage(),
            ], 500);
        }
    }
}

